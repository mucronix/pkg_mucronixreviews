<?php

/**
 * @package     Mucronix Reviews
 * @subpackage  com_mucronixreviews
 *
 * @copyright   (C) 2026 Mucronix
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Mucronix\Component\MucronixReviews\Administrator\Event;

use Joomla\CMS\User\User;
use Joomla\Event\Event;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Asks the plugins whether a user may review an object that is available to the user. Asked when the form is shown
 * and again when a review is saved, a new one or a changed one: a plugin that refuses cannot be gone round.
 *
 * @since  1.2.0
 */
class CanReviewEvent extends Event
{
    /**
     * The name of the event
     *
     * @var    string
     * @since  1.2.0
     */
    public const NAME = 'onMucronixReviewsCanReview';

    /**
     * Why the user may not, as the first plugin that refused said it. Null while nobody has refused.
     *
     * @var    string|null
     * @since  1.2.0
     */
    private ?string $reason = null;

    /**
     * Constructor
     *
     * @param   string   $context  The type of the object
     * @param   integer  $itemId   The id of the object, as the page has it: the same as isAvailable() gets
     * @param   User     $user     The user, logged in
     *
     * @since   1.2.0
     */
    public function __construct(private readonly string $context, private readonly int $itemId, private readonly User $user)
    {
        parent::__construct(self::NAME);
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
     * Returns the user.
     *
     * @return  User
     *
     * @since   1.2.0
     */
    public function getUser(): User
    {
        return $this->user;
    }

    /**
     * Refuses. The first reason stays.
     *
     * @param   string  $reason  Why, for the user: plain text, it is escaped. Empty for the general text.
     *
     * @return  void
     *
     * @since   1.2.0
     */
    public function deny(string $reason = ''): void
    {
        $this->reason ??= trim($reason);
    }

    /**
     * Whether a plugin has refused.
     *
     * @return  boolean
     *
     * @since   1.2.0
     */
    public function isDenied(): bool
    {
        return $this->reason !== null;
    }

    /**
     * Returns why.
     *
     * @return  string  Empty if nobody has refused, or if the plugin gave no reason
     *
     * @since   1.2.0
     */
    public function getReason(): string
    {
        return (string) $this->reason;
    }
}
