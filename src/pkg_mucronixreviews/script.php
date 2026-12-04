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
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Installer\InstallerScriptInterface;
use Joomla\CMS\Installer\InstallerScriptTrait;
use Joomla\CMS\Language\Text;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;

/**
 * The installer script service provider of the package.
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
                     * The groups of the plugins of the package
                     *
                     * @var    string[]
                     * @since  0.3.0
                     */
                    private const GROUPS = ['system', 'content'];

                    /**
                     * The groups of the plugins that were there before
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
                     * Refuses an older version over the one installed, looks which of the plugins are there already.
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
                            if (!$this->isNotOlder($adapter)) {
                                return false;
                            }

                            $query = $this->db->createQuery()
                                ->select($this->db->quoteName('folder'))
                                ->from($this->db->quoteName('#__extensions'))
                                ->where($this->wherePlugins());

                            $this->present = $this->db->setQuery($query)->loadColumn();
                        }

                        return $this->checkRequirements($type, $adapter);
                    }

                    /**
                     * Enables the plugins that were not there before, about the others a site owner has decided. Without
                     * them, the deletion of a user or of an article goes unnoticed.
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
                        $new = array_diff(self::GROUPS, $this->present);

                        if ($type !== 'uninstall' && $new) {
                            $query = $this->db->createQuery()
                                ->update($this->db->quoteName('#__extensions'))
                                ->set($this->db->quoteName('enabled') . ' = 1')
                                ->where($this->wherePlugins())
                                ->whereIn($this->db->quoteName('folder'), array_values($new), ParameterType::STRING);

                            $this->db->setQuery($query)->execute();
                        }

                        return $this->removeOutdatedFiles($type, $adapter);
                    }

                    /**
                     * Whether the version being installed is not older than the one installed. The check of the core
                     * (InstallerScriptTrait::checkDowngrade) never finds the manifest of an installed package, so the
                     * installed version comes from the record of the package, as InstallerScript reads it.
                     *
                     * @param   InstallerAdapter  $adapter  The adapter calling this method
                     *
                     * @return  boolean
                     *
                     * @since   1.1.0
                     */
                    private function isNotOlder(InstallerAdapter $adapter): bool
                    {
                        $query = $this->db->createQuery()
                            ->select($this->db->quoteName('manifest_cache'))
                            ->from($this->db->quoteName('#__extensions'))
                            ->where($this->db->quoteName('type') . ' = ' . $this->db->quote('package'))
                            ->where($this->db->quoteName('element') . ' = ' . $this->db->quote('pkg_mucronixreviews'));

                        $cache     = json_decode((string) $this->db->setQuery($query)->loadResult(), true);
                        $installed = \is_array($cache) && \is_string($cache['version'] ?? null) ? $cache['version'] : '';
                        $new       = (string) $adapter->getManifest()->version;

                        if ($installed === '' || $new === '' || version_compare($new, $installed, '>=')) {
                            return true;
                        }

                        // The core has loaded the strings of this archive (Installer::install)
                        Factory::getApplication()->enqueueMessage(Text::sprintf('PKG_MUCRONIXREVIEWS_ERROR_DOWNGRADE', $installed, $new), 'error');

                        return false;
                    }

                    /**
                     * The conditions that find the plugins.
                     *
                     * @return  string[]
                     *
                     * @since   0.3.0
                     */
                    private function wherePlugins(): array
                    {
                        return [
                            $this->db->quoteName('type') . ' = ' . $this->db->quote('plugin'),
                            $this->db->quoteName('element') . ' = ' . $this->db->quote('mucronixreviews'),
                        ];
                    }
                };
            }
        );
    }
};
