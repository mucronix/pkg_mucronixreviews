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
 * Asks the plugins how to sign reviews without an account: once for a list, with only those reviews. Without an
 * answer such a review goes by the stored username.
 *
 * @since  1.2.0
 */
class AuthorNamesEvent extends Event
{
    /**
     * The name of the event
     *
     * @var    string
     * @since  1.2.0
     */
    public const NAME = 'onMucronixReviewsAuthorNames';

    /**
     * The names the plugins gave, by the id of the review
     *
     * @var    string[]
     * @since  1.2.0
     */
    private array $names = [];

    /**
     * Constructor
     *
     * @param   object[]  $reviews  The reviews, by id: id, context, item_id, username
     *
     * @since   1.2.0
     */
    public function __construct(private readonly array $reviews)
    {
        parent::__construct(self::NAME);
    }

    /**
     * Returns the reviews.
     *
     * @return  object[]  By id
     *
     * @since   1.2.0
     */
    public function getReviews(): array
    {
        return $this->reviews;
    }

    /**
     * Signs a review. Only one of the list; an empty name is not one.
     *
     * @param   integer  $id    The id of the review
     * @param   string   $name  The name: plain text, it is escaped
     *
     * @return  void
     *
     * @since   1.2.0
     */
    public function setName(int $id, string $name): void
    {
        if (isset($this->reviews[$id]) && trim($name) !== '') {
            $this->names[$id] = trim($name);
        }
    }

    /**
     * Returns the names.
     *
     * @return  string[]  By the id of the review
     *
     * @since   1.2.0
     */
    public function getNames(): array
    {
        return $this->names;
    }
}
