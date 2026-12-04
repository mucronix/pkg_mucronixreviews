<?php

/**
 * @package     Mucronix Reviews
 * @subpackage  com_mucronixreviews
 *
 * @copyright   (C) 2026 Mucronix
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Mucronix\Component\MucronixReviews\Administrator\Rule;

use Joomla\CMS\Form\Form;
use Joomla\CMS\Form\FormRule;
use Joomla\CMS\Language\Text;
use Joomla\Registry\Registry;
use Mucronix\Component\MucronixReviews\Administrator\Service\StopWords;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Checks a list of stop words or of exceptions: each entry can be used, no more than the most. An empty list is right.
 *
 * @since  1.1.0
 */
class StopwordsRule extends FormRule
{
    /**
     * Method to test the value.
     *
     * @param   \SimpleXMLElement  $element  The SimpleXMLElement object representing the form field.
     * @param   mixed              $value    The form field value to validate.
     * @param   ?string            $group    The field name group control value.
     * @param   ?Registry          $input    An optional Registry object with the entire data set to validate against the entire form.
     * @param   ?Form              $form     The form object for which the field is being tested.
     *
     * @return  boolean  True if the value is valid.
     *
     * @throws  \UnexpectedValueException  With what is wrong
     *
     * @since   1.1.0
     */
    public function test(\SimpleXMLElement $element, $value, $group = null, ?Registry $input = null, ?Form $form = null)
    {
        $label   = Text::_((string) $element['label']);
        $entries = StopWords::entries(\is_string($value) ? $value : '');

        foreach ($entries as $entry) {
            if (!StopWords::isValid($entry)) {
                // Messages are shown as they are
                $shown = htmlspecialchars($entry, ENT_QUOTES, 'UTF-8');

                throw new \UnexpectedValueException(Text::sprintf('COM_MUCRONIXREVIEWS_RULE_STOP_WORD', $label, $shown));
            }
        }

        if (\count($entries) > StopWords::MAX) {
            throw new \UnexpectedValueException(Text::sprintf('COM_MUCRONIXREVIEWS_RULE_STOP_WORDS_MAX', $label, StopWords::MAX));
        }

        return true;
    }
}
