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
 * The event after a reply to a review is saved. After the transaction.
 *
 * @since  1.2.0
 */
class AfterReplyEvent extends Event
{
    /**
     * The name of the event
     *
     * @var    string
     * @since  1.2.0
     */
    public const NAME = 'onMucronixReviewsAfterReply';

    /**
     * Constructor
     *
     * @param   object   $review   The review with its reply, as it is stored now: all its columns
     * @param   boolean  $isFirst  Whether the review had no reply before
     *
     * @since   1.2.0
     */
    public function __construct(private readonly object $review, private readonly bool $isFirst)
    {
        parent::__construct(self::NAME);
    }

    /**
     * Returns the review.
     *
     * @return  object
     *
     * @since   1.2.0
     */
    public function getReview(): object
    {
        return $this->review;
    }

    /**
     * Whether it is the first reply.
     *
     * @return  boolean
     *
     * @since   1.2.0
     */
    public function isFirst(): bool
    {
        return $this->isFirst;
    }
}
