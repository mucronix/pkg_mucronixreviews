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
 * Asks the plugins for what they put into a place of the block. The places: summary.after under the summary,
 * review.author after the author and the date of a review, review.after under the text of a review. Wherever the
 * block is made: by the content plugin, by the shortcode, by the element of YOOtheme Pro, by "Show more".
 *
 * @since  1.2.0
 */
class BlockPlaceEvent extends Event
{
    /**
     * The name of the event
     *
     * @var    string
     * @since  1.2.0
     */
    public const NAME = 'onMucronixReviewsBlockPlace';

    /**
     * The places
     *
     * @var    string[]
     * @since  1.2.0
     */
    public const PLACES = ['summary.after', 'review.author', 'review.after'];

    /**
     * What the plugins gave
     *
     * @var    string[]
     * @since  1.2.0
     */
    private array $html = [];

    /**
     * Constructor
     *
     * @param   string       $place    The place
     * @param   string       $context  The type of the object
     * @param   integer      $itemId   The id of the object
     * @param   object|null  $review   The review, for the places of a review: as getReviews() gives it
     *
     * @since   1.2.0
     */
    public function __construct(
        private readonly string $place,
        private readonly string $context,
        private readonly int $itemId,
        private readonly ?object $review = null
    ) {
        parent::__construct(self::NAME);
    }

    /**
     * Returns the place.
     *
     * @return  string
     *
     * @since   1.2.0
     */
    public function getPlace(): string
    {
        return $this->place;
    }

    /**
     * Returns the type of the object.
     *
     * @return  string
     *
     * @since   1.2.0
     */
    public function getContext(): string
    {
        return $this->context;
    }

    /**
     * Returns the id of the object.
     *
     * @return  integer
     *
     * @since   1.2.0
     */
    public function getItemId(): int
    {
        return $this->itemId;
    }

    /**
     * Returns the review.
     *
     * @return  object|null  Null for the place of the summary
     *
     * @since   1.2.0
     */
    public function getReview(): ?object
    {
        return $this->review;
    }

    /**
     * Puts HTML into the place. It goes out as it is: the plugin escapes what it has to.
     *
     * @param   string  $html  The HTML
     *
     * @return  void
     *
     * @since   1.2.0
     */
    public function addHtml(string $html): void
    {
        $this->html[] = $html;
    }

    /**
     * Returns what the plugins gave.
     *
     * @return  string  Empty if nothing
     *
     * @since   1.2.0
     */
    public function getHtml(): string
    {
        return implode('', $this->html);
    }
}
