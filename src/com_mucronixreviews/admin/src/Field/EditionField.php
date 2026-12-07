<?php

/**
 * @package     Mucronix Reviews
 * @subpackage  com_mucronixreviews
 *
 * @copyright   (C) 2026 Mucronix
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Mucronix\Component\MucronixReviews\Administrator\Field;

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Form\FormField;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomla\Database\DatabaseInterface;

/**
 * The line at the top of every tab of the options: the edition and the version installed, and the version Joomla has
 * found as an update of the package, when it has found one. Only what Joomla has stored is read: the manifest of the
 * installed package and #__updates, filled by "Find Updates" of Joomla. Nothing is fetched. No value is sent with the
 * form, so nothing of it is saved with the options.
 *
 * @since  1.2.0
 */
class EditionField extends FormField
{
    /**
     * The form field type.
     *
     * @var    string
     * @since  1.2.0
     */
    protected $type = 'Edition';

    /**
     * The element of the package.
     *
     * @var    string
     * @since  1.2.0
     */
    private const PACKAGE = 'pkg_mucronixreviews';

    /**
     * No label: the line is the whole field.
     *
     * @return  string
     *
     * @since   1.2.0
     */
    protected function getLabel()
    {
        return '';
    }

    /**
     * The line.
     *
     * @return  string
     *
     * @since   1.2.0
     */
    protected function getInput()
    {
        $version = $this->installedVersion();

        // The name of the component is the name of the edition: each edition has its own string
        $html = '<strong>' . htmlspecialchars(trim(Text::_('COM_MUCRONIXREVIEWS') . ' ' . $version), ENT_QUOTES, 'UTF-8') . '</strong>';

        $update = $version === '' ? '' : $this->offeredVersion($version);

        if ($update !== '') {
            $html .= '<br>' . htmlspecialchars(Text::sprintf('COM_MUCRONIXREVIEWS_EDITION_UPDATE', $update), ENT_QUOTES, 'UTF-8')
                . ' — <a href="' . Route::_('index.php?option=com_installer&view=update') . '">'
                . htmlspecialchars(Text::_('COM_MUCRONIXREVIEWS_EDITION_UPDATE_LINK'), ENT_QUOTES, 'UTF-8') . '</a>';
        }

        return '<div class="alert alert-info w-100 mb-0">' . $html . '</div>';
    }

    /**
     * The version in the manifest of the installed package, empty when there is none.
     *
     * @return  string
     *
     * @since   1.2.0
     */
    public function installedVersion(): string
    {
        $file = JPATH_MANIFESTS . '/packages/' . self::PACKAGE . '.xml';

        if (!is_file($file)) {
            return '';
        }

        $errors   = libxml_use_internal_errors(true);
        $manifest = simplexml_load_file($file);

        libxml_clear_errors();
        libxml_use_internal_errors($errors);

        return $manifest ? trim((string) $manifest->version) : '';
    }

    /**
     * The highest version Joomla has found for the package that is newer than the one installed, empty when none.
     *
     * @param   string  $installed  The version installed
     *
     * @return  string
     *
     * @since   1.2.0
     */
    public function offeredVersion(string $installed): string
    {
        $db    = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->createQuery()
            ->select($db->quoteName('u.version'))
            ->from($db->quoteName('#__updates', 'u'))
            ->join('INNER', $db->quoteName('#__extensions', 'e'), $db->quoteName('e.extension_id') . ' = ' . $db->quoteName('u.extension_id'))
            ->where($db->quoteName('e.type') . ' = ' . $db->quote('package'))
            ->where($db->quoteName('e.element') . ' = ' . $db->quote(self::PACKAGE));

        $best = '';

        foreach ($db->setQuery($query)->loadColumn() as $version) {
            $version = trim((string) $version);

            if ($version !== '' && version_compare($version, $installed, '>') && ($best === '' || version_compare($version, $best, '>'))) {
                $best = $version;
            }
        }

        return $best;
    }
}
