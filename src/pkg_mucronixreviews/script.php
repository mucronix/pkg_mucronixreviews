<?php

/**
 * @package     Mucronix Reviews
 * @subpackage  pkg_mucronixreviews
 *
 * @copyright   (C) 2026 Mucronix
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Installer\Installer;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Installer\InstallerScriptInterface;
use Joomla\CMS\Installer\InstallerScriptTrait;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;

/**
 * The installer script service provider of the package.
 *
 * The package comes in two editions under one name, lite and pro, so one may be installed over the other. The
 * edition is the mark <edition> in the manifest of the package; a manifest without it is one of a version from
 * before the editions, all of which are lite.
 *
 * @since  0.1.0
 */
return new class () implements ServiceProviderInterface {
    /**
     * Registers the service provider with a DI container.
     *
     * @param   Container  $container  The DI container.
     *
     * @return  void
     *
     * @since   0.1.0
     */
    public function register(Container $container): void
    {
        $container->set(
            InstallerScriptInterface::class,
            function (Container $container) {
                return new class ($container->get(DatabaseInterface::class)) implements InstallerScriptInterface {
                    use InstallerScriptTrait {
                        preflight as private checkRequirements;
                        postflight as private removeOutdatedFiles;
                    }

                    /**
                     * The element of the package, the same in every edition
                     *
                     * @var    string
                     * @since  1.2.0
                     */
                    public const PACKAGE = 'pkg_mucronixreviews';

                    /**
                     * The list the smaller edition carries in the root of its package: the extensions of the larger
                     * edition it does not have, one "type/folder/element" a line. Written by the build, never by hand.
                     *
                     * @var    string
                     * @since  1.2.0
                     */
                    public const SURPLUS_LIST = 'pro-files.txt';

                    /**
                     * The file of the larger edition that creates its own tables, in the root of its package. Every
                     * statement in it must be CREATE TABLE IF NOT EXISTS, so that running it again is harmless.
                     *
                     * @var    string
                     * @since  1.2.0
                     */
                    public const TABLES_FILE = 'sql/tables.mysql.utf8.sql';

                    /**
                     * The group of the plugins that add to Mucronix Reviews. The core removes the folder of each plugin it
                     * uninstalls, never the folder of its group.
                     *
                     * @var    string
                     * @since  1.2.0
                     */
                    public const GROUP = 'mucronixreviews';

                    /**
                     * The edition being installed: lite or pro
                     *
                     * @var    string
                     * @since  1.2.0
                     */
                    private string $edition = 'lite';

                    /**
                     * The edition on the site before this installation, null when there is none
                     *
                     * @var    string|null
                     * @since  1.2.0
                     */
                    private ?string $previous = null;

                    /**
                     * The plugins of the package that were there before, as "group/element"
                     *
                     * @var    string[]
                     * @since  0.3.0
                     */
                    private array $present = [];

                    /**
                     * Constructor
                     *
                     * @param   DatabaseInterface  $db  The database driver
                     *
                     * @since   0.1.0
                     */
                    public function __construct(private DatabaseInterface $db)
                    {
                        $this->minimumPhp    = '8.3.0';
                        $this->minimumJoomla = '6.0.0';
                    }

                    /**
                     * Reads the editions, refuses an older version over the one installed of the same edition, looks
                     * which of the plugins are there already.
                     *
                     * Now and not later: the manifest of the installed package is still the one of the edition on the
                     * site. PackageAdapter copies the new one in finaliseInstall(), after preflight and before postflight
                     * (InstallerAdapter::install() and update(), Joomla 6.2.2).
                     *
                     * @param   string            $type     The type of change
                     * @param   InstallerAdapter  $adapter  The adapter calling this method
                     *
                     * @return  boolean
                     *
                     * @since   0.3.0
                     */
                    public function preflight(string $type, InstallerAdapter $adapter): bool
                    {
                        // What is discovered has its record before it is installed
                        if ($type === 'install' || $type === 'update') {
                            $manifest       = $adapter->getManifest();
                            $this->edition  = $this->readEdition($manifest);
                            $this->previous = $this->installedEdition();

                            $refusal = $this->refusal($this->previous, $this->installedVersion(), $this->edition, (string) $manifest->version);

                            if ($refusal) {
                                // The core has loaded the strings of this archive (Installer::install)
                                Factory::getApplication()->enqueueMessage(Text::sprintf(...$refusal), 'error');

                                return false;
                            }

                            $plugins = $this->pluginsOf($manifest);

                            if ($plugins) {
                                $query = $this->db->createQuery()
                                    ->select('CONCAT(' . $this->db->quoteName('folder') . ', ' . $this->db->quote('/') . ', ' . $this->db->quoteName('element') . ')')
                                    ->from($this->db->quoteName('#__extensions'))
                                    ->where($this->db->quoteName('type') . ' = ' . $this->db->quote('plugin'))
                                    ->whereIn('CONCAT(' . $this->db->quoteName('folder') . ', ' . $this->db->quote('/') . ', ' . $this->db->quoteName('element') . ')', $plugins, ParameterType::STRING);

                                $this->present = $this->db->setQuery($query)->loadColumn();
                            }
                        }

                        return $this->checkRequirements($type, $adapter);
                    }

                    /**
                     * Enables the plugins that were not there before, about the others a site owner has decided: without
                     * them, the deletion of a user or of an article goes unnoticed. Then tidies up after a change of
                     * edition and creates the tables of the larger edition.
                     *
                     * @param   string            $type     The type of change
                     * @param   InstallerAdapter  $adapter  The adapter calling this method
                     *
                     * @return  boolean  True on success
                     *
                     * @since   0.1.0
                     */
                    public function postflight(string $type, InstallerAdapter $adapter): bool
                    {
                        if ($type === 'install' || $type === 'update' || $type === 'discover_install') {
                            $new = array_values(array_diff($this->pluginsOf($adapter->getManifest()), $this->present));

                            if ($new) {
                                $query = $this->db->createQuery()
                                    ->update($this->db->quoteName('#__extensions'))
                                    ->set($this->db->quoteName('enabled') . ' = 1')
                                    ->where($this->db->quoteName('type') . ' = ' . $this->db->quote('plugin'))
                                    ->whereIn('CONCAT(' . $this->db->quoteName('folder') . ', ' . $this->db->quote('/') . ', ' . $this->db->quoteName('element') . ')', $new, ParameterType::STRING);

                                $this->db->setQuery($query)->execute();
                            }

                            /*
                             * Nothing below may fail the installation. By now everything is copied and stored; a false or
                             * an exception would roll back an edition that works, over something that only needed tidying.
                             */
                            $source = (string) $adapter->getParent()->getPath('source');

                            try {
                                $server = $adapter->getManifest()->updateservers->server;

                                $this->dropForeignUpdateSites(trim((string) $server), trim((string) ($server['name'] ?? '')));

                                // The smaller edition over the larger one: the larger leaves its plugins and settings behind
                                if ($this->edition === 'lite' && $this->previous === 'pro') {
                                    $this->removeSurplus($source . '/' . self::SURPLUS_LIST);
                                    $this->removeEmptyGroup();
                                    $this->warnAboutSettings();
                                }

                                if (is_file($source . '/' . self::TABLES_FILE)) {
                                    $this->createTables((string) file_get_contents($source . '/' . self::TABLES_FILE));
                                }
                            } catch (\Throwable $e) {
                                Log::add(self::PACKAGE . ': tidying up after the installation failed: ' . $e->getMessage(), Log::WARNING, 'jerror');
                            }
                        }

                        // The plugins of the package are gone by now
                        if ($type === 'uninstall') {
                            $this->removeEmptyGroup();
                        }

                        return $this->removeOutdatedFiles($type, $adapter);
                    }

                    /**
                     * Removes the folder of the group of the plugins that add to Mucronix Reviews when nothing is left in it.
                     *
                     * @return  void
                     *
                     * @since   1.2.0
                     */
                    private function removeEmptyGroup(): void
                    {
                        $group = JPATH_PLUGINS . '/' . self::GROUP;

                        if (is_dir($group) && !(new \FilesystemIterator($group))->valid()) {
                            rmdir($group);
                        }
                    }

                    /**
                     * The edition a manifest is of: pro when it says so, lite otherwise. A manifest without the mark
                     * is one of a version from before the editions, which had what lite has.
                     *
                     * @param   \SimpleXMLElement|null  $manifest  The manifest of the package
                     *
                     * @return  string  lite or pro
                     *
                     * @since   1.2.0
                     */
                    public function readEdition(?\SimpleXMLElement $manifest): string
                    {
                        return $manifest && strtolower(trim((string) $manifest->edition)) === 'pro' ? 'pro' : 'lite';
                    }

                    /**
                     * Why this installation is refused, or null when it is not: an older version over a newer one of the
                     * same edition. Every edition has numbers of its own, so a change of edition is never a downgrade.
                     *
                     * @param   string|null  $previous   The edition installed, null when there is none
                     * @param   string       $installed  The version installed, empty when it is not known
                     * @param   string       $edition    The edition being installed
                     * @param   string       $version    The version being installed
                     *
                     * @return  array|null  The key of the message and its values, for Text::sprintf
                     *
                     * @since   1.2.0
                     */
                    public function refusal(?string $previous, string $installed, string $edition, string $version): ?array
                    {
                        if ($previous !== $edition || $installed === '' || $version === '' || version_compare($version, $installed, '>=')) {
                            return null;
                        }

                        return ['PKG_MUCRONIXREVIEWS_ERROR_DOWNGRADE', $installed, $version];
                    }

                    /**
                     * The extensions a list of the smaller edition names: [type, folder, element] for every line that is
                     * a plugin given by plain names. Anything else in the list is passed over.
                     *
                     * @param   string  $text  The list
                     *
                     * @return  array[]
                     *
                     * @since   1.2.0
                     */
                    public function readSurplus(string $text): array
                    {
                        $found = [];

                        foreach (preg_split('/\R/', $text) as $line) {
                            if (preg_match('#^plugin/([a-z0-9_]+)/([a-z0-9_]+)$#', trim($line), $match)) {
                                $found[] = ['plugin', $match[1], $match[2]];
                            }
                        }

                        return $found;
                    }

                    /**
                     * The statements of the file of tables that may run: CREATE TABLE IF NOT EXISTS of a table of
                     * Mucronix Reviews, and nothing else.
                     *
                     * @param   string  $sql  The content of the file
                     *
                     * @return  string[]
                     *
                     * @since   1.2.0
                     */
                    public function tableStatements(string $sql): array
                    {
                        $statements = [];

                        foreach (DatabaseDriver::splitSql($sql) as $statement) {
                            $statement = trim($statement);

                            if ($statement === '') {
                                continue;
                            }

                            if (!preg_match('/^CREATE\s+TABLE\s+IF\s+NOT\s+EXISTS\s+`?#__mucronixreviews_[a-z0-9_]+`?\s*\(/i', $statement)) {
                                throw new \UnexpectedValueException('a statement in ' . self::TABLES_FILE . ' that is not CREATE TABLE IF NOT EXISTS of a table of the package');
                            }

                            $statements[] = $statement;
                        }

                        return $statements;
                    }

                    /**
                     * The plugins a manifest of the package installs, as "group/element"
                     *
                     * @param   \SimpleXMLElement|null  $manifest  The manifest
                     *
                     * @return  string[]
                     *
                     * @since   1.2.0
                     */
                    private function pluginsOf(?\SimpleXMLElement $manifest): array
                    {
                        $plugins = [];

                        foreach ($manifest?->files->file ?? [] as $file) {
                            if ((string) $file['type'] === 'plugin' && (string) $file['group'] !== '' && (string) $file['id'] !== '') {
                                $plugins[] = $file['group'] . '/' . $file['id'];
                            }
                        }

                        return $plugins;
                    }

                    /**
                     * The edition on the site, from the manifest of the installed package; null when there is none.
                     *
                     * @return  string|null
                     *
                     * @since   1.2.0
                     */
                    private function installedEdition(): ?string
                    {
                        $file = JPATH_MANIFESTS . '/packages/' . self::PACKAGE . '.xml';

                        if (!is_file($file)) {
                            return null;
                        }

                        $errors   = libxml_use_internal_errors(true);
                        $manifest = simplexml_load_file($file);

                        libxml_clear_errors();
                        libxml_use_internal_errors($errors);

                        return $this->readEdition($manifest ?: null);
                    }

                    /**
                     * The version installed. The check of the core (InstallerScriptTrait::checkDowngrade) never finds
                     * the manifest of an installed package, so it comes from the record of the package, as
                     * InstallerScript reads it.
                     *
                     * @return  string
                     *
                     * @since   1.1.0
                     */
                    private function installedVersion(): string
                    {
                        $cache = json_decode((string) $this->db->setQuery($this->queryPackage('manifest_cache'))->loadResult(), true);

                        return \is_array($cache) && \is_string($cache['version'] ?? null) ? $cache['version'] : '';
                    }

                    /**
                     * The query of one column of the record of the package
                     *
                     * @param   string  $column  The column
                     *
                     * @return  \Joomla\Database\QueryInterface
                     *
                     * @since   1.2.0
                     */
                    private function queryPackage(string $column)
                    {
                        return $this->db->createQuery()
                            ->select($this->db->quoteName($column))
                            ->from($this->db->quoteName('#__extensions'))
                            ->where($this->db->quoteName('type') . ' = ' . $this->db->quote('package'))
                            ->where($this->db->quoteName('element') . ' = ' . $this->db->quote(self::PACKAGE));
                    }

                    /**
                     * Leaves the package with the update source of the edition just installed, and no other.
                     *
                     * The editions are updated from different addresses, and the wrong one is not harmless: a site with
                     * pro would be offered the next lite as an update, and go back to lite with it. Joomla does not see
                     * to it: plg_extension_joomla (addUpdateSite) rewrites the address of the source the extension has
                     * and keeps its name and its download key; when a source with the new address exists already, it
                     * links that one beside the old one. So every source of the package with another address goes here,
                     * with the updates it offered. The plugin runs after this method, finds no source and adds a fresh
                     * one; a source with the right address is left alone, so an update within an edition keeps its key.
                     * Its name is set to the one of the manifest, though: the plugin keeps the name of a source with the
                     * same address, and Free 1.1.0 named it "Mucronix Reviews". The key is not touched.
                     *
                     * @param   string  $location  The address of the update server of the manifest just installed
                     * @param   string  $name      Its name in that manifest
                     *
                     * @return  void
                     *
                     * @since   1.2.0
                     */
                    private function dropForeignUpdateSites(string $location, string $name): void
                    {
                        $packageId = (int) $this->db->setQuery($this->queryPackage('extension_id'))->loadResult();

                        if ($location === '' || $packageId === 0) {
                            return;
                        }

                        $query = $this->db->createQuery()
                            ->select($this->db->quoteName(['s.update_site_id', 's.location', 's.name']))
                            ->from($this->db->quoteName('#__update_sites_extensions', 'e'))
                            ->join('INNER', $this->db->quoteName('#__update_sites', 's'), $this->db->quoteName('s.update_site_id') . ' = ' . $this->db->quoteName('e.update_site_id'))
                            ->where($this->db->quoteName('e.extension_id') . ' = :package')
                            ->bind(':package', $packageId, ParameterType::INTEGER);

                        foreach ($this->db->setQuery($query)->loadObjectList() as $site) {
                            if (trim((string) $site->location) === $location) {
                                if ($name !== '' && (string) $site->name !== $name) {
                                    $query = $this->db->createQuery()
                                        ->update($this->db->quoteName('#__update_sites'))
                                        ->set($this->db->quoteName('name') . ' = :name')
                                        ->where($this->db->quoteName('update_site_id') . ' = :site')
                                        ->bind(':name', $name)
                                        ->bind(':site', $site->update_site_id, ParameterType::INTEGER);

                                    $this->db->setQuery($query)->execute();
                                }

                                continue;
                            }

                            $siteId = (int) $site->update_site_id;

                            foreach (['#__update_sites_extensions', '#__updates'] as $table) {
                                $query = $this->db->createQuery()
                                    ->delete($this->db->quoteName($table))
                                    ->where($this->db->quoteName('update_site_id') . ' = :site')
                                    ->where($this->db->quoteName('extension_id') . ' = :package')
                                    ->bind(':site', $siteId, ParameterType::INTEGER)
                                    ->bind(':package', $packageId, ParameterType::INTEGER);

                                $this->db->setQuery($query)->execute();
                            }

                            // A source may serve other extensions as well; it goes only when nobody is left on it
                            $query = $this->db->createQuery()
                                ->select('COUNT(*)')
                                ->from($this->db->quoteName('#__update_sites_extensions'))
                                ->where($this->db->quoteName('update_site_id') . ' = :site')
                                ->bind(':site', $siteId, ParameterType::INTEGER);

                            if ((int) $this->db->setQuery($query)->loadResult() > 0) {
                                continue;
                            }

                            foreach (['#__updates', '#__update_sites'] as $table) {
                                $query = $this->db->createQuery()
                                    ->delete($this->db->quoteName($table))
                                    ->where($this->db->quoteName('update_site_id') . ' = :site')
                                    ->bind(':site', $siteId, ParameterType::INTEGER);

                                $this->db->setQuery($query)->execute();
                            }
                        }
                    }

                    /**
                     * Uninstalls the extensions of the larger edition, by the list in the package. An update of a package
                     * does not remove the extensions missing from its new manifest (PackageAdapter, Joomla 6.2.2), so they
                     * would stay, enabled. Their tables belong to the component and stay with it.
                     *
                     * @param   string  $list  The file holding the list
                     *
                     * @return  void
                     *
                     * @since   1.2.0
                     */
                    private function removeSurplus(string $list): void
                    {
                        if (!is_file($list)) {
                            Log::add(self::PACKAGE . ': the list of the extensions to remove is missing from the package', Log::WARNING, 'jerror');

                            return;
                        }

                        foreach ($this->readSurplus((string) file_get_contents($list)) as [$type, $folder, $element]) {
                            $query = $this->db->createQuery()
                                ->select($this->db->quoteName('extension_id'))
                                ->from($this->db->quoteName('#__extensions'))
                                ->where($this->db->quoteName('type') . ' = :type')
                                ->where($this->db->quoteName('folder') . ' = :folder')
                                ->where($this->db->quoteName('element') . ' = :element')
                                ->bind(':type', $type)
                                ->bind(':folder', $folder)
                                ->bind(':element', $element);

                            $id = (int) $this->db->setQuery($query)->loadResult();

                            if ($id === 0) {
                                continue;
                            }

                            // As PackageAdapter removes its own children: past the block on a child of a package
                            $installer = new Installer();
                            $installer->setDatabase($this->db);
                            $installer->setPackageUninstall(true);

                            if (!$installer->uninstall($type, $id)) {
                                Log::add(self::PACKAGE . ": the extension $type/$folder/$element could not be removed", Log::WARNING, 'jerror');
                            }
                        }
                    }

                    /**
                     * Tells the site owner what the smaller edition does with the settings of the larger one: they stay
                     * in the options of the component until those are saved next time, and the form drops them then.
                     *
                     * @return  void
                     *
                     * @since   1.2.0
                     */
                    private function warnAboutSettings(): void
                    {
                        $key     = 'PKG_MUCRONIXREVIEWS_INSTALL_OVER_LARGER';
                        $message = Text::_($key);

                        // The language file of the package was not loaded: said in English rather than as a raw key
                        if ($message === $key) {
                            $message = 'The smaller edition of Mucronix Reviews was installed over the larger one. Its plugins were'
                                . ' removed and its data kept; its settings are dropped the next time the options of the component are saved.';
                        }

                        Factory::getApplication()->enqueueMessage($message, 'warning');
                    }

                    /**
                     * Creates the tables of the larger edition that are not there yet. Run at every installation of that
                     * edition, so that its tables come back after the smaller edition was installed over it and dropped
                     * nothing; changes to a table are made by a later version with a check of what is there.
                     *
                     * @param   string  $sql  The content of the file of tables
                     *
                     * @return  void
                     *
                     * @since   1.2.0
                     */
                    private function createTables(string $sql): void
                    {
                        foreach ($this->tableStatements($sql) as $statement) {
                            $this->db->setQuery($statement)->execute();
                        }
                    }
                };
            }
        );
    }
};
