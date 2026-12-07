<?php

/**
 * @package     Mucronix Reviews
 * @subpackage  com_mucronixreviews
 *
 * @copyright   (C) 2026 Mucronix
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Mucronix\Component\MucronixReviews\Administrator\Event;

use Joomla\Event\Event;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * The event after reviews are deleted, however: by an administrator, with the trash, with their object, with their
 * author, or dropped by a move for a later review of their author. After the transaction.
 *
 * @since  1.2.0
 */
class AfterDeleteEvent extends Event
{
    /**
     * The name of the event
     *
     * @var    string
     * @since  1.2.0
     */
    public const NAME = 'onMucronixReviewsAfterDelete';

    /**
     * Constructor
     *
     * @param   object[]  $reviews  The reviews that are gone, as they were: all their columns
     *
     * @since   1.2.0
     */
    public function __construct(private readonly array $reviews)
    {
        parent::__construct(self::NAME);
    }

    /**
     * Returns the reviews that are gone.
     *
     * @return  object[]
     *
     * @since   1.2.0
     */
    public function getReviews(): array
    {
        return $this->reviews;
    }
}
