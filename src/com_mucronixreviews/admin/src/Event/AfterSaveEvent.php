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
 * The event after a review is saved: by its author (site), by a moderator in the form of the administrator (admin),
 * by an import (import) or by a move to another object (move). After the transaction: the review is stored.
 *
 * @since  1.2.0
 */
class AfterSaveEvent extends Event
{
    /**
     * The name of the event
     *
     * @var    string
     * @since  1.2.0
     */
    public const NAME = 'onMucronixReviewsAfterSave';

    /**
     * Constructor
     *
     * @param   object        $review         The review as it is stored now: all its columns
     * @param   boolean       $isNew          Whether it is a new review
     * @param   integer|null  $previousState  The state before, null for a new review
     * @param   string        $origin         site, admin, import or move
     * @param   array         $data           For admin: the data of the form, the fields of plugins included
     *
     * @since   1.2.0
     */
    public function __construct(
        private readonly object $review,
        private readonly bool $isNew,
        private readonly ?int $previousState,
        private readonly string $origin,
        private readonly array $data = []
    ) {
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
     * Whether it is a new review.
     *
     * @return  boolean
     *
     * @since   1.2.0
     */
    public function isNew(): bool
    {
        return $this->isNew;
    }

    /**
     * Returns the state before.
     *
     * @return  integer|null
     *
     * @since   1.2.0
     */
    public function getPreviousState(): ?int
    {
        return $this->previousState;
    }

    /**
     * Returns who saved it.
     *
     * @return  string  site, admin, import or move
     *
     * @since   1.2.0
     */
    public function getOrigin(): string
    {
        return $this->origin;
    }

    /**
     * Returns the data of the form of the administrator.
     *
     * @return  array  Empty for the other origins
     *
     * @since   1.2.0
     */
    public function getData(): array
    {
        return $this->data;
    }
}
