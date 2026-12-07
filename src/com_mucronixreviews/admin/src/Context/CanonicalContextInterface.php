<?php

/**
 * @package     Mucronix Reviews
 * @subpackage  com_mucronixreviews
 *
 * @copyright   (C) 2026 Mucronix
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Mucronix\Component\MucronixReviews\Administrator\Context;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * A type whose objects share their reviews: several ids stand for one object, the language versions of a product for
 * example. The reviews and the statistics are kept under the canonical id; whether an object can be seen or reviewed is
 * still asked with the id of its page. Without it, every id is its own.
 *
 * @since  1.2.0
 */
interface CanonicalContextInterface
{
    /**
     * Returns the id under which the reviews of an object are kept. The canonical id of a canonical id is itself.
     *
     * @param   integer  $itemId  The id of the object
     *
     * @return  integer  The canonical id, or the id itself when it has none
     *
     * @since   1.2.0
     */
    public function getCanonicalItemId(int $itemId): int;
}
