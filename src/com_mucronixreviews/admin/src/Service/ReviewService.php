<?php

/**
 * @package     Mucronix Reviews
 * @subpackage  com_mucronixreviews
 *
 * @copyright   (C) 2026 Mucronix
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Mucronix\Component\MucronixReviews\Administrator\Service;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\Database\QueryInterface;
use Joomla\Event\DispatcherInterface;
use Joomla\Event\Event;
use Joomla\Utilities\ArrayHelper;
use Mucronix\Component\MucronixReviews\Administrator\Event\AfterChangeEvent;
use Mucronix\Component\MucronixReviews\Administrator\Event\AfterDeleteEvent;
use Mucronix\Component\MucronixReviews\Administrator\Event\AfterReplyEvent;
use Mucronix\Component\MucronixReviews\Administrator\Event\AfterSaveEvent;
use Mucronix\Component\MucronixReviews\Administrator\Event\AuthorNamesEvent;
use Mucronix\Component\MucronixReviews\Administrator\Event\BlockPlaceEvent;
use Mucronix\Component\MucronixReviews\Administrator\Event\CanReviewEvent;
use Mucronix\Component\MucronixReviews\Administrator\Exception\ReviewException;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * The reviews. Everything that reads or writes them goes through this class: the adapters, the plugins and the
 * administrator have no SQL of their own for the tables of the reviews.
 *
 * Every change and the recalculation after it are one transaction. The locks are always taken in one order, or two
 * requests could wait for each other: first the author, then the statistics sorted by type and id of the object.
 *
 * The rights of an administrator are checked by the caller: saveReview() is the only method for authors.
 *
 * @since  0.1.0
 */
class ReviewService
{
    /**
     * The seconds between two reviews sent by one user
     *
     * @var    integer
     * @since  0.1.0
     */
    private const FLOOD_SECONDS = 5;

    /**
     * The largest id the column holds
     *
     * @var    integer
     * @since  0.1.0
     */
    private const MAX_ID = 4294967295;

    /**
     * The longest text that is looked at, in bytes, as it was sent: tags included
     *
     * @var    integer
     * @since  0.1.0
     */
    private const MAX_BYTES = 131072;

    /**
     * The statistics
     *
     * @var    StatsTable
     * @since  0.1.0
     */
    private readonly StatsTable $stats;

    /**
     * The statistics read in this request, by type and canonical id
     *
     * @var    object[]
     * @since  1.2.0
     */
    private array $statsRead = [];

    /**
     * The aliases of the statistics joined to queries of others, with their types
     *
     * @var    string[]
     * @since  1.2.0
     */
    private array $joined = [];

    /**
     * The average rating of all the objects of a type, by type
     *
     * @var    float[]
     * @since  1.2.0
     */
    private array $typeAverage = [];

    /**
     * What is told to the plugins once the transaction of a change is committed
     *
     * @var    callable[]
     * @since  1.2.0
     */
    private array $afterCommit = [];

    /**
     * Constructor
     *
     * @param   DatabaseInterface    $db          The database driver
     * @param   ContextRegistry      $contexts    The types of objects
     * @param   DispatcherInterface  $dispatcher  The event dispatcher
     *
     * @since   0.1.0
     */
    public function __construct(
        private readonly DatabaseInterface $db,
        private readonly ContextRegistry $contexts,
        private readonly DispatcherInterface $dispatcher
    ) {
        $this->stats = new StatsTable($db);
    }

    /**
     * Returns the options. Joomla does not give those of a disabled component, and a user can be deleted meanwhile:
     * the defaults would keep the reviews somebody wants deleted.
     *
     * @return  Settings
     *
     * @since   0.1.0
     */
    public function getSettings(): Settings
    {
        if (ComponentHelper::isEnabled('com_mucronixreviews')) {
            return new Settings(ComponentHelper::getParams('com_mucronixreviews')->toArray());
        }

        $query = $this->db->createQuery()
            ->select($this->db->quoteName('params'))
            ->from($this->db->quoteName('#__extensions'))
            ->where($this->db->quoteName('type') . ' = ' . $this->db->quote('component'))
            ->where($this->db->quoteName('element') . ' = ' . $this->db->quote('com_mucronixreviews'));

        return new Settings((array) json_decode((string) $this->db->setQuery($query)->loadResult(), true));
    }

    /**
     * Whether the groups of a user may leave reviews. The groups count with those above them, as for access rights.
     *
     * @param   User  $user  The user
     *
     * @return  boolean
     *
     * @since   0.3.0
     */
    public function isAllowed(User $user): bool
    {
        return (bool) array_intersect($this->getSettings()->allowedGroups(), ArrayHelper::toInteger($user->getAuthorisedGroups()));
    }

    /**
     * Returns the stored statistics of an object.
     *
     * @param   string   $context  The type of the object
     * @param   integer  $itemId   The id of the object
     *
     * @return  object
     *
     * @since   0.1.0
     */
    public function getStats(string $context, int $itemId): object
    {
        return $this->getStatsMany($context, [$itemId])[$itemId];
    }

    /**
     * Returns the stored statistics of several objects of a type with one query. What was read stays for the rest of
     * the request, until a change.
     *
     * @param   string     $context  The type of the objects
     * @param   integer[]  $itemIds  The ids of the objects
     *
     * @return  object[]  By the ids that were asked for
     *
     * @since   1.2.0
     */
    public function getStatsMany(string $context, array $itemIds): array
    {
        $canonical = [];

        foreach (array_unique(ArrayHelper::toInteger($itemIds)) as $itemId) {
            $canonical[$itemId] = $this->contexts->canonical($context, $itemId);
        }

        $missing = array_values(array_filter(array_unique($canonical), fn (int $id): bool => !isset($this->statsRead[$context . '.' . $id])));

        foreach ($this->stats->readMany($context, $missing) as $itemId => $stats) {
            $this->statsRead[$context . '.' . $itemId] = $stats;
        }

        $result = [];

        foreach ($canonical as $itemId => $id) {
            $result[$itemId] = clone $this->statsRead[$context . '.' . $id];
        }

        return $result;
    }

    /**
     * Returns the published reviews of an object.
     *
     * @param   string   $context  The type of the object
     * @param   integer  $itemId   The id of the object
     * @param   array    $options  limit, offset, order (newest, highest, lowest), withTextOnly
     *
     * @return  object[]  The text is plain: it has to be escaped. The author is the username, of a deleted account the stored one.
     *                    reply, reply_created and reply_outdated (since 1.3.0): the reply of the owner of the site, plain
     *                    text, null if none; the date of the first reply; 1 if the author changed the review after it.
     *                    This component does not show them.
     *
     * @since   0.1.0
     */
    public function getReviews(string $context, int $itemId, array $options = []): array
    {
        $itemId   = $this->contexts->canonical($context, $itemId);
        $settings = $this->getSettings();
        $state    = ModerationRules::PUBLISHED;
        $limit    = max(1, (int) ($options['limit'] ?? $settings->listLimit()));
        $offset   = max(0, (int) ($options['offset'] ?? 0));
        $orders   = ['newest' => '', 'highest' => 'r.rating DESC, ', 'lowest' => 'r.rating ASC, '];
        $order    = $orders[$options['order'] ?? ''] ?? $orders[$settings->listOrder()];

        $query = $this->db->createQuery()
            ->select($this->db->quoteName(['r.id', 'r.context', 'r.item_id', 'r.user_id', 'r.rating', 'r.text', 'r.created', 'r.modified', 'r.moderator_modified', 'r.reply', 'r.reply_created', 'r.reply_outdated']))
            ->select('COALESCE(' . $this->db->quoteName('u.username') . ', ' . $this->db->quoteName('r.username') . ') AS ' . $this->db->quoteName('author'))
            ->from($this->db->quoteName('#__mucronixreviews_reviews', 'r'))
            ->join('LEFT', $this->db->quoteName('#__users', 'u'), $this->db->quoteName('u.id') . ' = ' . $this->db->quoteName('r.user_id'))
            ->where($this->db->quoteName('r.context') . ' = :context')
            ->where($this->db->quoteName('r.item_id') . ' = :itemId')
            ->where($this->db->quoteName('r.state') . ' = :state')
            ->bind(':context', $context)
            ->bind(':itemId', $itemId, ParameterType::INTEGER)
            ->bind(':state', $state, ParameterType::INTEGER)
            ->order($order . 'r.created DESC, r.id DESC')
            ->setLimit($limit, $offset);

        if (!empty($options['withTextOnly'])) {
            $query->where($this->db->quoteName('r.text') . " <> ''");
        }

        $reviews = $this->db->setQuery($query)->loadObjectList();

        foreach ($reviews as $review) {
            $review->reply_outdated = (int) $review->reply_outdated;
        }

        $this->nameAuthors($reviews);

        return $reviews;
    }

    /**
     * Signs the reviews without an account as the plugins say: one event for the list. The others keep their author.
     *
     * @param   object[]  $reviews  The reviews: id, context, item_id, user_id, username or author. author is set.
     *
     * @return  integer[]  The ids of the reviews a plugin has signed
     *
     * @since   1.2.0
     */
    public function nameAuthors(array $reviews): array
    {
        $unsigned = [];

        foreach ($reviews as $review) {
            if ($review->user_id === null && (int) $review->id > 0) {
                $unsigned[(int) $review->id] = (object) [
                    'id'       => (int) $review->id,
                    'context'  => (string) $review->context,
                    'item_id'  => (int) $review->item_id,
                    'username' => (string) ($review->username ?? $review->author ?? ''),
                ];
            }
        }

        if (!$unsigned) {
            return [];
        }

        $event = new AuthorNamesEvent($unsigned);

        if (!$this->tell($event)) {
            return [];
        }

        $names = $event->getNames();

        foreach ($reviews as $review) {
            if ($review->user_id === null && isset($names[(int) $review->id])) {
                $review->author = $names[(int) $review->id];
            }
        }

        return array_keys($names);
    }

    /**
     * Asks the plugins whether a user may review an object, after the object is known to be available to the user. For a
     * guest only the form of the block asks (since 1.3.0): saving needs a user who is logged in.
     *
     * @param   string   $context  The type of the object
     * @param   integer  $itemId   The id of the object, as the page has it
     * @param   User     $user     The user: logged in, or a guest when the form of the block asks
     *
     * @return  string|null  Null if the user may; otherwise why not, plain text
     *
     * @since   1.2.0
     */
    public function refusalOf(string $context, int $itemId, User $user): ?string
    {
        // The plugins of the group are loaded with the types
        $this->contexts->getHandlers();

        $event = new CanReviewEvent($context, $itemId, $user);

        $this->dispatcher->dispatch(CanReviewEvent::NAME, $event);

        if (!$event->isDenied()) {
            return null;
        }

        return $event->getReason() !== '' ? $event->getReason() : (new ReviewException('denied', 403))->getMessage();
    }

    /**
     * Returns what the plugins put into a place of the block.
     *
     * @param   string       $place    summary.after, review.author or review.after
     * @param   string       $context  The type of the object
     * @param   integer      $itemId   The id of the object
     * @param   object|null  $review   The review, for the places of a review
     *
     * @return  string  HTML; empty if nothing, or if a plugin failed
     *
     * @since   1.2.0
     */
    public function placeHtml(string $place, string $context, int $itemId, ?object $review = null): string
    {
        $event = new BlockPlaceEvent($place, $context, $itemId, $review);

        return $this->tell($event) ? $event->getHtml() : '';
    }

    /**
     * Returns the review a user has left, in any state. pending_rating, pending_text and pending_created are those of a
     * change of the published review that waits for a moderator, null if none waits (since 1.3.0). reply and
     * reply_outdated: the reply of the owner of the site, null if none, and its mark (since 1.3.0).
     *
     * @param   string   $context  The type of the object
     * @param   integer  $itemId   The id of the object
     * @param   integer  $userId   The id of the user
     *
     * @return  object|null
     *
     * @since   0.1.0
     */
    public function getUserReview(string $context, int $itemId, int $userId): ?object
    {
        return $this->userReview($context, $this->contexts->canonical($context, $itemId), $userId);
    }

    /**
     * Returns the review a user has left under an id as it is stored.
     *
     * @param   string   $context  The type of the object
     * @param   integer  $itemId   The stored id of the object
     * @param   integer  $userId   The id of the user
     *
     * @return  object|null
     *
     * @since   1.2.0
     */
    private function userReview(string $context, int $itemId, int $userId): ?object
    {
        if ($userId < 1) {
            return null;
        }

        $query = $this->db->createQuery()
            ->select($this->db->quoteName(['id', 'rating', 'text', 'state', 'created', 'modified', 'pending_rating', 'pending_text', 'pending_created', 'reply', 'reply_outdated']))
            ->from($this->db->quoteName('#__mucronixreviews_reviews'))
            ->where($this->db->quoteName('context') . ' = :context')
            ->where($this->db->quoteName('item_id') . ' = :itemId')
            ->where($this->db->quoteName('user_id') . ' = :userId')
            ->bind(':context', $context)
            ->bind(':itemId', $itemId, ParameterType::INTEGER)
            ->bind(':userId', $userId, ParameterType::INTEGER);

        $review = $this->db->setQuery($query)->loadObject();

        if (!$review) {
            return null;
        }

        foreach (['id', 'rating', 'state', 'reply_outdated'] as $column) {
            $review->$column = (int) $review->$column;
        }

        $review->text = (string) $review->text;

        // The change of a published review that waits for a moderator, if there is one (since 1.3.0)
        $review->pending_rating = $review->pending_created === null ? null : (int) $review->pending_rating;
        $review->pending_text   = $review->pending_created === null ? null : (string) $review->pending_text;

        return $review;
    }

    /**
     * Creates or changes the review of the user who is logged in. All the checks are here, so no caller can leave one out.
     *
     * @param   string          $context  The type of the object
     * @param   integer         $itemId   The id of the object
     * @param   integer         $userId   The id of the author: the user who is logged in
     * @param   integer|string  $rating   The stars, 1 to 5
     * @param   string          $text     The text as it was sent
     *
     * @return  SaveResult
     *
     * @throws  ReviewException  If the review is refused
     *
     * @since   0.1.0
     */
    public function saveReview(string $context, int $itemId, int $userId, int|string $rating, string $text = ''): SaveResult
    {
        $settings = $this->getSettings();
        $user     = $this->requireAuthor($userId);

        $this->requireToken();
        $this->requireObject($context, $itemId, $user);
        $this->requireAllowed($context, $itemId, $user);

        // Asked with the id of the page, kept under the canonical one
        $itemId = $this->contexts->canonical($context, $itemId);
        $rating = $this->checkRating($rating);
        $text   = $this->cleanText($text, $settings);

        if ($settings->links() === 'forbid' && LinkDetector::containsLink($text)) {
            throw new ReviewException('links', 422);
        }

        $result = $this->change(
            [$context],
            fn (): SaveResult => $this->store($settings, $context, $itemId, $userId, $rating, $text)
        );

        // After the transaction: the review is there whatever becomes of the email
        (new ModeratorMail($this->db, $this->contexts, $settings))->send($result, $context, $itemId, $userId, $rating);

        $this->tell(new AfterSaveEvent($this->row($result->id), $result->created, $result->previous, 'site'));

        return $result;
    }

    /**
     * Changes the state of reviews. A published review with a change that waits (since 1.3.0): publishing it takes the
     * change, rejecting it rubs the change out and leaves the review published, both told as AfterSave of the
     * administrator; the trash, spam and moderation take the whole review, its change rubbed out.
     *
     * @param   integer[]  $ids    The ids of the reviews
     * @param   integer    $state  The new state
     *
     * @return  integer  How many reviews have changed, the changes taken or rubbed out counted
     *
     * @throws  \InvalidArgumentException  If there is no such state
     *
     * @since   0.1.0
     */
    public function setState(array $ids, int $state): int
    {
        return array_sum($this->moderate($ids, $state));
    }

    /**
     * Changes the state of reviews as setState() does, and says what became of them.
     *
     * @param   integer[]  $ids    The ids of the reviews
     * @param   integer    $state  The new state
     *
     * @return  array  reviews: how many reviews have changed their state; taken: how many changes that waited were
     *                 published; rejected: how many were rubbed out, their reviews left published
     *
     * @throws  \InvalidArgumentException  If there is no such state
     *
     * @since   1.3.0
     */
    public function moderate(array $ids, int $state): array
    {
        if (!\in_array($state, ModerationRules::STATES, true)) {
            throw new \InvalidArgumentException('Not a state of a review: ' . $state);
        }

        $ids = array_values(array_unique(array_filter(ArrayHelper::toInteger($ids), static fn (int $id): bool => $id > 0)));

        if (!$ids) {
            return ['reviews' => 0, 'taken' => 0, 'rejected' => 0];
        }

        $objects = $this->objects($this->db->createQuery()->whereIn($this->db->quoteName('id'), $ids));

        return $this->change(
            $this->contextsOf($objects),
            function () use ($ids, $state, $objects): array {
                $this->lockObjects($objects);

                // The changes that wait, as they are once the reviews are locked
                $edited = array_map('intval', $this->db->setQuery(
                    $this->db->createQuery()
                        ->select($this->db->quoteName('id'))
                        ->from($this->db->quoteName('#__mucronixreviews_reviews'))
                        ->whereIn($this->db->quoteName('id'), $ids)
                        ->where($this->db->quoteName('pending_created') . ' IS NOT NULL')
                )->loadColumn());

                $changed = ['reviews' => 0, 'taken' => 0, 'rejected' => 0];
                $takes   = $edited && \in_array($state, [ModerationRules::PUBLISHED, ModerationRules::REJECTED], true);

                if ($takes) {
                    $query = $this->db->createQuery()->update($this->db->quoteName('#__mucronixreviews_reviews'));

                    if ($state === ModerationRules::PUBLISHED) {
                        // A reply to what the author wrote before is marked when the rating or the text is another now
                        // (since 1.3.0). First: MySQL sets the columns in their order, so rating and text are still the old ones
                        $query->set($this->db->quoteName('reply_outdated') . ' = ' . $this->outdatedByChange());

                        // The text is the author's again: the mark of a moderator goes; the time of the change is the author's
                        $query->set($this->db->quoteName('rating') . ' = ' . $this->db->quoteName('pending_rating'))
                            ->set($this->db->quoteName('text') . ' = ' . $this->db->quoteName('pending_text'))
                            ->set($this->db->quoteName('modified') . ' = ' . $this->db->quoteName('pending_created'))
                            ->set($this->db->quoteName('moderator_modified') . ' = NULL');
                    }

                    $query->set($this->db->quoteName('pending_rating') . ' = NULL')
                        ->set($this->db->quoteName('pending_text') . ' = NULL')
                        ->set($this->db->quoteName('pending_created') . ' = NULL')
                        ->whereIn($this->db->quoteName('id'), $edited);

                    $this->db->setQuery($query)->execute();
                    $changed[$state === ModerationRules::PUBLISHED ? 'taken' : 'rejected'] = $this->db->getAffectedRows();

                    foreach ($edited as $id) {
                        $this->afterCommit[] = fn () => $this->tell(new AfterSaveEvent($this->row($id), false, ModerationRules::PUBLISHED, 'admin'));
                    }
                }

                $rest = $takes ? array_values(array_diff($ids, $edited)) : $ids;

                if ($rest) {
                    // The whole review: a change that waits goes with it
                    $query = $this->db->createQuery()
                        ->update($this->db->quoteName('#__mucronixreviews_reviews'))
                        ->set($this->db->quoteName('state') . ' = :state')
                        ->set($this->db->quoteName('pending_rating') . ' = NULL')
                        ->set($this->db->quoteName('pending_text') . ' = NULL')
                        ->set($this->db->quoteName('pending_created') . ' = NULL')
                        ->whereIn($this->db->quoteName('id'), $rest)
                        ->bind(':state', $state, ParameterType::INTEGER);

                    $this->db->setQuery($query)->execute();
                    $changed['reviews'] = $this->db->getAffectedRows();
                }

                $this->recalculateObjects($objects);

                return $changed;
            }
        );
    }

    /**
     * Changes a review for an administrator. What an author has to comply with, the required fields, the shortest text
     * and the links, does not count here. The longest text is the one the table holds: a review from before the options
     * were changed can still be stored. The time of the last change stays that of the author, the pause counts from it.
     *
     * A published review with a change that waits (since 1.3.0): the rating and the text are those of the change, as the
     * moderator may have corrected them. Published takes the change, with the mark of a moderator when the text is not
     * the author's; rejected rubs the change out and leaves the review published; the trash, spam and moderation take
     * the whole review as it is published, the change rubbed out. Without a state nothing is stored: only who may change
     * the state decides a change. The form says which change it showed, $data['pending_created'] the time of it, empty for none. When the change
     * is no longer that one (it came, was replaced, taken or rubbed out while the form was open), nothing is stored.
     *
     * @param   integer         $id      The id of the review
     * @param   integer|string  $rating  The stars, 1 to 5
     * @param   string          $text    The text
     * @param   integer|null    $state   The state, null to leave it as it is
     * @param   array           $data    The data of the form, for the plugins: onMucronixReviewsAfterSave (since 1.2.0)
     *
     * @return  void
     *
     * @throws  ReviewException            If the review is refused, or changed while the form was open, or a change waits
     *                                     and no state is given (since 1.3.0)
     * @throws  \InvalidArgumentException  If there is no such state
     *
     * @since   0.2.0
     */
    public function updateReview(int $id, int|string $rating, string $text, ?int $state = null, array $data = []): void
    {
        if ($state !== null && !\in_array($state, ModerationRules::STATES, true)) {
            throw new \InvalidArgumentException('Not a state of a review: ' . $state);
        }

        $rating = $this->checkRating($rating);
        $text   = $this->plainText($text, Settings::TEXT_LIMIT);

        $objects = $this->objects($this->whereId($this->db->createQuery(), $id));

        if (!$objects) {
            throw new ReviewException('not_found', 404);
        }

        $this->change(
            $this->contextsOf($objects),
            function () use ($id, $rating, $text, $state, $objects, $data): void {
                $this->lockObjects($objects);

                $before              = $this->row($id);
                $previous            = (int) $before->state;
                $this->afterCommit[] = fn () => $this->tell(new AfterSaveEvent($this->row($id), false, $previous, 'admin', $data));

                $values = [
                    'rating' => [$rating, ParameterType::INTEGER],
                    'text'   => [$text === '' ? null : $text, $text === '' ? ParameterType::NULL : ParameterType::STRING],
                ];

                // The text is no longer all the author's: the readers are told (since 1.2.0)
                if ($text !== (string) $before->text) {
                    $values['moderator_modified'] = [Factory::getDate()->toSql(), ParameterType::STRING];
                }

                if ($state !== null) {
                    $values['state'] = [$state, ParameterType::INTEGER];
                }

                // Not the change the form showed: whatever is stored would undo what the author or another moderator did
                if ((string) ($data['pending_created'] ?? '') !== (string) $before->pending_created) {
                    throw new ReviewException('edit_changed', 409);
                }

                if ($before->pending_created !== null) {
                    // Who may not change the state leaves the change to who may
                    if ($state === null) {
                        throw new ReviewException('edit_waits', 403);
                    }

                    $values = $this->decideChange($before, $rating, $text, $state);
                }

                if (($username = $this->username($id)) !== null) {
                    $values['username'] = [$username, ParameterType::STRING];
                }

                $this->update($id, $values);
                $this->recalculateObjects($objects);
            }
        );
    }

    /**
     * What becomes of a published review with a change that waits, saved by a moderator: see updateReview().
     *
     * @param   object        $before  The review as it is
     * @param   integer       $rating  The rating of the change, as the moderator left it
     * @param   string        $text    The text of the change, as the moderator left it
     * @param   integer       $state   The state chosen
     *
     * @return  array  The values of the columns
     *
     * @since   1.3.0
     */
    private function decideChange(object $before, int $rating, string $text, int $state): array
    {
        $text  = ['text' => [$text === '' ? null : $text, $text === '' ? ParameterType::NULL : ParameterType::STRING]];
        $clear = [
            'pending_rating'  => [null, ParameterType::NULL],
            'pending_text'    => [null, ParameterType::NULL],
            'pending_created' => [null, ParameterType::NULL],
        ];

        if ($state === ModerationRules::PUBLISHED) {
            // The mark of a moderator when the text is not the author's
            $own = (string) $text['text'][0] === (string) $before->pending_text;

            // A reply to the published review is marked when the author's change is another rating or text: the author's,
            // not as the moderator corrected it (since 1.3.0)
            $outdated = self::hasReply($before) && ((int) $before->pending_rating !== (int) $before->rating || !self::sameText($before->pending_text, $before->text));

            return ($outdated ? ['reply_outdated' => [1, ParameterType::INTEGER]] : []) + [
                'rating'             => [$rating, ParameterType::INTEGER],
                'text'               => $text['text'],
                'state'              => [$state, ParameterType::INTEGER],
                'modified'           => [(string) $before->pending_created, ParameterType::STRING],
                'moderator_modified' => $own ? [null, ParameterType::NULL] : [Factory::getDate()->toSql(), ParameterType::STRING],
            ] + $clear;
        }

        // Rejected: the change goes, the review stays published; the rest takes the whole review as it is published
        return ($state === ModerationRules::REJECTED ? [] : ['state' => [$state, ParameterType::INTEGER]]) + $clear;
    }

    /**
     * Returns how many reviews wait for a moderator: those on moderation and the published ones with a change that waits.
     *
     * @return  integer
     *
     * @since   0.2.0
     */
    public function countPending(): int
    {
        $query = $this->db->createQuery()
            ->select('COUNT(*)')
            ->from($this->db->quoteName('#__mucronixreviews_reviews'));

        return (int) $this->db->setQuery($this->whereWaits($query))->loadResult();
    }

    /**
     * Keeps to the reviews that wait for a moderator: those on moderation and the published ones with a change that
     * waits. The list of the administrator and the number of its menu count the same.
     *
     * @param   QueryInterface  $query  The query
     * @param   string          $alias  The alias of the table of the reviews in it, empty for none
     *
     * @return  QueryInterface
     *
     * @since   1.3.0
     */
    public function whereWaits(QueryInterface $query, string $alias = ''): QueryInterface
    {
        $prefix = $alias === '' ? '' : $alias . '.';

        return $query->where(
            '(' . $this->db->quoteName($prefix . 'state') . ' = ' . (int) ModerationRules::PENDING
            . ' OR ' . $this->db->quoteName($prefix . 'pending_created') . ' IS NOT NULL)'
        );
    }

    /**
     * Deletes those of the reviews that are in the trash.
     *
     * @param   integer[]  $ids  The ids of the reviews
     *
     * @return  integer  How many reviews are gone
     *
     * @since   0.2.0
     */
    public function deleteTrashed(array $ids): int
    {
        $state = ModerationRules::TRASHED;

        return $this->changeByIds(
            $ids,
            $this->db->createQuery()
                ->delete($this->db->quoteName('#__mucronixreviews_reviews'))
                ->where($this->db->quoteName('state') . ' = :state')
                ->bind(':state', $state, ParameterType::INTEGER),
            true
        );
    }

    /**
     * Deletes reviews.
     *
     * @param   integer[]  $ids  The ids of the reviews
     *
     * @return  integer  How many reviews are gone
     *
     * @since   0.1.0
     */
    public function deleteReviews(array $ids): int
    {
        return $this->changeByIds($ids, $this->db->createQuery()->delete($this->db->quoteName('#__mucronixreviews_reviews')), true);
    }

    /**
     * Deletes the reviews and the statistics of an object.
     *
     * @param   string   $context  The type of the object
     * @param   integer  $itemId   The id of the object
     *
     * @return  integer  How many reviews are gone
     *
     * @since   0.1.0
     */
    public function deleteByItem(string $context, int $itemId): int
    {
        return $this->change(
            [$context],
            function () use ($context, $itemId): int {
                $this->stats->lock($context, $itemId);

                $this->afterCommit[] = $this->deleted($this->rows($this->whereItem($this->db->createQuery(), $context, $itemId)));

                $query = $this->db->createQuery()
                    ->delete($this->db->quoteName('#__mucronixreviews_reviews'))
                    ->where($this->db->quoteName('context') . ' = :context')
                    ->where($this->db->quoteName('item_id') . ' = :itemId')
                    ->bind(':context', $context)
                    ->bind(':itemId', $itemId, ParameterType::INTEGER);

                $this->db->setQuery($query)->execute();

                $deleted = $this->db->getAffectedRows();

                $this->stats->delete($context, $itemId);

                return $deleted;
            }
        );
    }

    /**
     * Moves the reviews of one object to another of its type, the statistics of both recalculated. A user who has
     * reviewed both keeps the later review, the other goes. The reviews of deleted accounts all move.
     *
     * A published review gives way only to a published one (since 1.3.0). A later one on moderation becomes its change,
     * as one of its author waits, and its row goes; with the published text, only another rating, the rating is taken at
     * once and no change waits. A later one rejected, trashed or spam goes. Of two that are not published the later one
     * stays. The time of a review is the latest of its creation, its change and the change that waits.
     *
     * @param   string   $context  The type of the objects
     * @param   integer  $fromId   The object the reviews leave
     * @param   integer  $toId     The object they come to
     *
     * @return  array  moved: how many reviews have moved, a review gone into a change of one there among them;
     *                 dropped: how many went for another one of their author
     *
     * @throws  \InvalidArgumentException  If the ids are not two objects
     *
     * @since   1.2.0
     */
    public function moveReviews(string $context, int $fromId, int $toId): array
    {
        if ($fromId < 1 || $toId < 1 || $fromId === $toId) {
            throw new \InvalidArgumentException('Not two objects: ' . $fromId . ', ' . $toId);
        }

        return $this->change(
            [$context],
            function () use ($context, $fromId, $toId): array {
                // In the order of the locks
                $this->stats->lock($context, min($fromId, $toId));
                $this->stats->lock($context, max($fromId, $toId));

                $query = $this->db->createQuery()
                    ->select($this->db->quoteName(['f.id', 't.id'], ['from_id', 'to_id']))
                    ->from($this->db->quoteName('#__mucronixreviews_reviews', 'f'))
                    ->join(
                        'INNER',
                        $this->db->quoteName('#__mucronixreviews_reviews', 't'),
                        $this->db->quoteName('t.context') . ' = ' . $this->db->quoteName('f.context')
                        . ' AND ' . $this->db->quoteName('t.user_id') . ' = ' . $this->db->quoteName('f.user_id')
                        . ' AND ' . $this->db->quoteName('t.item_id') . ' = :toId'
                    )
                    ->where($this->db->quoteName('f.context') . ' = :context')
                    ->where($this->db->quoteName('f.item_id') . ' = :fromId')
                    ->bind(':context', $context)
                    ->bind(':fromId', $fromId, ParameterType::INTEGER)
                    ->bind(':toId', $toId, ParameterType::INTEGER);

                $pairs   = $this->db->setQuery($query)->loadObjectList();
                $dropped = [];
                $folded  = [];
                $movedIn = 0;

                if ($pairs) {
                    $both = [];

                    foreach ($this->rows($this->db->createQuery()->whereIn($this->db->quoteName('id'), array_merge(array_column($pairs, 'from_id'), array_column($pairs, 'to_id')))) as $row) {
                        $both[$row->id] = $row;
                    }

                    $when = static fn (object $row): string => max((string) $row->created, (string) $row->modified, (string) $row->pending_created);

                    foreach ($pairs as $pair) {
                        $from = $both[(int) $pair->from_id];
                        $to   = $both[(int) $pair->to_id];

                        // The same moment: the review already there is the later one
                        [$new, $old] = $when($from) > $when($to) ? [$from, $to] : [$to, $from];

                        if ($old->state !== ModerationRules::PUBLISHED || $new->state === ModerationRules::PUBLISHED) {
                            $dropped[] = $old->id;
                            $this->keepReply($new, $old, (int) $new->rating);
                        } elseif ($new->state === ModerationRules::PENDING) {
                            $this->foldChange($old, $new, $when($new));
                            $folded[] = $new->id;
                            $movedIn += $new === $from ? 1 : 0;
                            // The same text takes the new rating at once; another text waits, the rating published stays
                            $this->keepReply($old, $new, (string) $new->text === (string) $old->text ? (int) $new->rating : (int) $old->rating);
                        } else {
                            $dropped[] = $new->id;
                            $this->keepReply($old, $new, (int) $old->rating);
                        }
                    }

                    // Told as deleted together: the rows read before the change
                    $gone                = array_merge($dropped, $folded);
                    $this->afterCommit[] = $this->deleted(array_values(array_intersect_key($both, array_flip($gone))));

                    $this->db->setQuery(
                        $this->db->createQuery()
                            ->delete($this->db->quoteName('#__mucronixreviews_reviews'))
                            ->whereIn($this->db->quoteName('id'), $gone)
                    )->execute();
                }

                $leaving             = $this->rows($this->whereItem($this->db->createQuery(), $context, $fromId));
                $this->afterCommit[] = function () use ($leaving): void {
                    foreach ($leaving as $review) {
                        $this->tell(new AfterSaveEvent($this->row($review->id) ?? $review, false, $review->state, 'move'));
                    }
                };

                $query = $this->db->createQuery()
                    ->update($this->db->quoteName('#__mucronixreviews_reviews'))
                    ->set($this->db->quoteName('item_id') . ' = :toId')
                    ->where($this->db->quoteName('context') . ' = :context')
                    ->where($this->db->quoteName('item_id') . ' = :fromId')
                    ->bind(':toId', $toId, ParameterType::INTEGER)
                    ->bind(':context', $context)
                    ->bind(':fromId', $fromId, ParameterType::INTEGER);

                $this->db->setQuery($query)->execute();

                $moved = $this->db->getAffectedRows();

                $this->stats->recalculate($context, $toId);
                $this->stats->delete($context, $fromId);

                return ['moved' => $moved + $movedIn, 'dropped' => \count($dropped)];
            }
        );
    }

    /**
     * Gives a review that stays, with no reply, the reply of the review of its author that goes when two objects are
     * joined: the date of the reply stays; the mark when the rating or the text that stays is another than the one the
     * reply was to, else the mark the reply had. Both with a reply: the one that stays keeps its own. Nobody is told:
     * it is no new reply (since 1.3.0).
     *
     * @param   object   $kept    The review that stays, as read before the change
     * @param   object   $gone    The review that goes
     * @param   integer  $rating  The rating published of the review that stays after the change
     *
     * @return  void
     *
     * @since   1.3.0
     */
    private function keepReply(object $kept, object $gone, int $rating): void
    {
        if (self::hasReply($kept) || !self::hasReply($gone)) {
            return;
        }

        $outdated = (int) $gone->rating !== $rating || !self::sameText($gone->text, $kept->text) ? 1 : (int) $gone->reply_outdated;

        $this->update(
            $kept->id,
            [
                'reply'          => [(string) $gone->reply, ParameterType::STRING],
                'reply_created'  => [$gone->reply_created, $gone->reply_created === null ? ParameterType::NULL : ParameterType::STRING],
                'reply_outdated' => [$outdated, ParameterType::INTEGER],
            ]
        );
    }

    /**
     * Whether a review has a reply of the owner of the site: null and empty are none.
     *
     * @param   object  $review  The review, with its column reply
     *
     * @return  boolean
     *
     * @since   1.3.0
     */
    private static function hasReply(object $review): bool
    {
        return (string) ($review->reply ?? '') !== '';
    }

    /**
     * Whether two texts of a review are the same: null and empty are both a review without a text.
     *
     * @param   ?string  $one    A text
     * @param   ?string  $other  Another
     *
     * @return  boolean
     *
     * @since   1.3.0
     */
    private static function sameText(?string $one, ?string $other): bool
    {
        return (string) $one === (string) $other;
    }

    /**
     * The new value of reply_outdated when the change that waits is taken, in SQL, before the rating and the text are
     * set: 1 for a reply when the change is another rating or text, byte for byte (the collation of the table would
     * take letters of another case and spaces at the end for the same), else as it was.
     *
     * @return  string
     *
     * @since   1.3.0
     */
    private function outdatedByChange(): string
    {
        $q = fn (string $name): string => $this->db->quoteName($name);

        return 'CASE WHEN COALESCE(' . $q('reply') . ", '') <> '' AND (" . $q('pending_rating') . ' <> ' . $q('rating')
            . ' OR CAST(COALESCE(' . $q('pending_text') . ", '') AS BINARY) <> CAST(COALESCE(" . $q('text') . ", '') AS BINARY))"
            . ' THEN 1 ELSE ' . $q('reply_outdated') . ' END';
    }

    /**
     * Makes a later review on moderation the change of a published one of its author, as store() does with a change
     * of the author: with the published text the rating is taken at once and nothing waits; otherwise the change waits,
     * the one that waited before replaced.
     *
     * @param   object  $published  The published review
     * @param   object  $later      The review on moderation
     * @param   string  $at         The time of the later one
     *
     * @return  void
     *
     * @since   1.3.0
     */
    private function foldChange(object $published, object $later, string $at): void
    {
        $text = (string) $later->text;

        if ($text === (string) $published->text) {
            // A reply to the published review is marked when the rating is another (since 1.3.0)
            $outdated = self::hasReply($published) && (int) $later->rating !== (int) $published->rating;

            $this->update(
                $published->id,
                ($outdated ? ['reply_outdated' => [1, ParameterType::INTEGER]] : []) + [
                    'rating'          => [$later->rating, ParameterType::INTEGER],
                    'modified'        => [$at, ParameterType::STRING],
                    'pending_rating'  => [null, ParameterType::NULL],
                    'pending_text'    => [null, ParameterType::NULL],
                    'pending_created' => [null, ParameterType::NULL],
                ]
            );

            return;
        }

        $this->update(
            $published->id,
            [
                'pending_rating'  => [$later->rating, ParameterType::INTEGER],
                'pending_text'    => [$text === '' ? null : $text, $text === '' ? ParameterType::NULL : ParameterType::STRING],
                'pending_created' => [$at, ParameterType::STRING],
            ]
        );
    }

    /**
     * Joins the statistics of a type to a query of somebody else, one row of statistics for one row of the query.
     * Objects without statistics get NULL.
     *
     * @param   QueryInterface  $query    The query
     * @param   string          $context  The type of the objects
     * @param   string          $idExpr   The SQL expression of the stored (canonical) id of the object in the query
     *
     * @return  string  The alias of the statistics, for orderByRating()
     *
     * @since   1.2.0
     */
    public function joinStats(QueryInterface $query, string $context, string $idExpr): string
    {
        $alias = 'mxr_stats_' . (\count($this->joined) + 1);

        $this->joined[$alias] = $context;

        // The type as a quoted value, not a bound parameter: somebody else's query may be turned into a string, which
        // drops what is bound (the count of a list of DJ-Catalog2, getTotal())
        $query->join(
            'LEFT',
            $this->db->quoteName('#__mucronixreviews_stats', $alias),
            $this->db->quoteName($alias . '.context') . ' = ' . $this->db->quote($context)
            . ' AND ' . $this->db->quoteName($alias . '.item_id') . ' = ' . $idExpr
        );

        return $alias;
    }

    /**
     * Orders a query by the statistics joined with joinStats(). Objects without ratings come last either way.
     * average: by the average, then by the number of ratings. weighted: by the Bayesian average, where an object
     * starts with $weight ratings of the average of all the objects of its type, so that one rating of 5 does not
     * come before fifty of 4.
     *
     * @param   QueryInterface  $query      The query
     * @param   string          $alias      What joinStats() returned
     * @param   string          $direction  ASC or DESC
     * @param   string          $mode       average or weighted
     * @param   integer         $weight     For weighted: how many ratings of the average an object starts with
     *
     * @return  void
     *
     * @throws  \InvalidArgumentException  If an argument is not one of those
     *
     * @since   1.2.0
     */
    public function orderByRating(QueryInterface $query, string $alias, string $direction = 'DESC', string $mode = 'average', int $weight = 0): void
    {
        $direction = strtoupper($direction);

        if (!isset($this->joined[$alias]) || !\in_array($direction, ['ASC', 'DESC'], true) || !\in_array($mode, ['average', 'weighted'], true) || ($mode === 'weighted' && $weight < 1)) {
            throw new \InvalidArgumentException('Not an order by rating: ' . $alias . ' ' . $direction . ' ' . $mode . ' ' . $weight);
        }

        $count = 'COALESCE(' . $this->db->quoteName($alias . '.rating_count') . ', 0)';
        $sum   = 'COALESCE(' . $this->db->quoteName($alias . '.rating_sum') . ', 0)';

        $value = $mode === 'average'
            ? 'COALESCE(' . $this->db->quoteName($alias . '.rating_average') . ', 0)'
            : '((' . number_format($this->typeAverage($this->joined[$alias]) * $weight, 6, '.', '') . ' + ' . $sum . ') / (' . $weight . ' + ' . $count . '))';

        $query->order(['CASE WHEN ' . $count . ' = 0 THEN 1 ELSE 0 END', $value . ' ' . $direction, $count . ' DESC']);
    }

    /**
     * Returns the average rating of all the objects of a type.
     *
     * @param   string  $context  The type
     *
     * @return  float
     *
     * @since   1.2.0
     */
    private function typeAverage(string $context): float
    {
        if (!isset($this->typeAverage[$context])) {
            $query = $this->db->createQuery()
                ->select('COALESCE(SUM(' . $this->db->quoteName('rating_sum') . ') / NULLIF(SUM(' . $this->db->quoteName('rating_count') . '), 0), 0)')
                ->from($this->db->quoteName('#__mucronixreviews_stats'))
                ->where($this->db->quoteName('context') . ' = :context')
                ->bind(':context', $context);

            $this->typeAverage[$context] = (float) $this->db->setQuery($query)->loadResult();
        }

        return $this->typeAverage[$context];
    }

    /**
     * Saves the reply of a moderator to a review. Checked here, so no caller can leave it out: the user who is logged
     * in, with the right to change the state of reviews, and the token of the session. The text is plain, its tags go.
     * The reply is not shown by this component.
     *
     * @param   integer  $reviewId  The id of the review
     * @param   integer  $userId    The id of the moderator: the user who is logged in
     * @param   string   $text      The text as it was sent
     *
     * @return  void
     *
     * @throws  ReviewException  If the reply is refused
     *
     * @since   1.2.0
     */
    public function saveReply(int $reviewId, int $userId, string $text): void
    {
        $this->requireModerator($userId);
        $this->requireToken();

        $limit = Settings::TEXT_LIMIT;
        $text  = $this->plainText($text, $limit);

        if ($text === '') {
            throw new ReviewException('reply_required', 422);
        }

        $review = $this->requireReview($reviewId);

        $this->change(
            [$review->context],
            function () use ($reviewId, $text, $review): void {
                $isFirst = !self::hasReply($review);

                // A reply saved is a reply to the review as it is: the mark goes (since 1.3.0)
                $values = ['reply' => [$text, ParameterType::STRING], 'reply_outdated' => [0, ParameterType::INTEGER]];

                // The date of the reply is that of the first one
                if ($isFirst) {
                    $values['reply_created'] = [Factory::getDate()->toSql(), ParameterType::STRING];
                }

                $this->update($reviewId, $values);

                $this->afterCommit[] = fn () => $this->tell(new AfterReplyEvent($this->row($reviewId), $isFirst));
            }
        );
    }

    /**
     * Deletes the reply to a review, with the same checks as saveReply().
     *
     * @param   integer  $reviewId  The id of the review
     * @param   integer  $userId    The id of the moderator: the user who is logged in
     *
     * @return  void
     *
     * @throws  ReviewException  If it is refused
     *
     * @since   1.2.0
     */
    public function deleteReply(int $reviewId, int $userId): void
    {
        $this->requireModerator($userId);
        $this->requireToken();

        $review = $this->requireReview($reviewId);

        $this->change(
            [$review->context],
            fn () => $this->update($reviewId, ['reply' => [null, ParameterType::NULL], 'reply_created' => [null, ParameterType::NULL], 'reply_outdated' => [0, ParameterType::INTEGER]])
        );
    }

    /**
     * Imports reviews of another extension. None of the checks of an author: neither login nor token, limit, pause,
     * groups, links, stop words or moderation. The rights are checked by the caller. The object need not be available:
     * an archived one gets its old reviews. A user who has a review of the object keeps the later one, by the date.
     * One transaction; the statistics of every object are recalculated once.
     *
     * A row: item_id; user_id, an account, or null; username, kept for a review without an account; rating, 1 to 5;
     * text; created, the date in UTC, Y-m-d with or without the time, a real day (since 1.3.0: not the zero date, not
     * 30 February), not in the future; state, published if left out.
     *
     * @param   string  $context  The type of the objects
     * @param   array   $rows     The rows, arrays or objects
     *
     * @return  array[]  By the keys of the rows: id (null if skipped), result (added, replaced, skipped) and reason
     *                   (item, user, rating, text_long, date, state, older; empty unless skipped)
     *
     * @throws  ReviewException  If nobody has registered the type
     *
     * @since   1.2.0
     */
    public function importReviews(string $context, array $rows): array
    {
        $this->contexts->getHandler($context) ?? throw new ReviewException('context', 404, []);

        $now     = Factory::getDate()->toUnix();
        $results = [];
        $ready   = [];

        foreach ($rows as $key => $row) {
            $row = $this->importRow($context, (array) $row, $now);

            if (\is_string($row)) {
                $results[$key] = ['id' => null, 'result' => 'skipped', 'reason' => $row];
            } else {
                $ready[$key] = $row;
            }
        }

        // The accounts, with their usernames
        $userIds  = array_values(array_unique(array_filter(array_column($ready, 'user_id'))));
        $accounts = [];

        if ($userIds) {
            $query = $this->db->createQuery()
                ->select($this->db->quoteName(['id', 'username']))
                ->from($this->db->quoteName('#__users'))
                ->whereIn($this->db->quoteName('id'), $userIds);

            $accounts = $this->db->setQuery($query)->loadAssocList('id', 'username');
        }

        foreach ($ready as $key => $row) {
            if ($row['user_id'] !== null && !isset($accounts[$row['user_id']])) {
                $results[$key] = ['id' => null, 'result' => 'skipped', 'reason' => 'user'];

                unset($ready[$key]);
            }
        }

        if ($ready) {
            $this->change(
                [$context],
                function () use ($context, $ready, $accounts, &$results): void {
                    $items = array_unique(array_column($ready, 'item_id'));

                    // In the order of the locks
                    sort($items);

                    foreach ($items as $itemId) {
                        $this->stats->lock($context, $itemId);
                    }

                    foreach ($ready as $key => $row) {
                        $results[$key] = $this->importOne($context, $row, $accounts);
                    }

                    foreach ($items as $itemId) {
                        $this->stats->recalculate($context, $itemId);
                    }
                }
            );
        }

        // In the order of the rows
        return array_replace(array_fill_keys(array_keys($rows), null), $results);
    }

    /**
     * Checks a row of an import.
     *
     * @param   string   $context  The type of the objects
     * @param   array    $row      The row
     * @param   integer  $now      The time
     *
     * @return  array|string  The row ready to write, or why it is skipped
     *
     * @since   1.2.0
     */
    private function importRow(string $context, array $row, int $now): array|string
    {
        $itemId = (int) ($row['item_id'] ?? 0);
        $userId = (int) ($row['user_id'] ?? 0);
        $state  = (int) ($row['state'] ?? ModerationRules::PUBLISHED);
        $states = ModerationRules::STATES;
        $limit  = Settings::TEXT_LIMIT;

        if ($itemId < 1 || $itemId > self::MAX_ID) {
            return 'item';
        }

        try {
            $rating = $this->checkRating((string) ($row['rating'] ?? ''));
        } catch (ReviewException $e) {
            return 'rating';
        }

        try {
            $text = $this->plainText((string) ($row['text'] ?? ''), $limit);
        } catch (ReviewException $e) {
            return 'text_long';
        }

        $date = trim((string) ($row['created'] ?? ''));

        try {
            $created = self::realDate($date) ? Factory::getDate($date) : null;
        } catch (\Throwable $e) {
            $created = null;
        }

        if ($created === null || $created->toUnix() > $now) {
            return 'date';
        }

        if (!\in_array($state, $states, true)) {
            return 'state';
        }

        return [
            'item_id'  => $this->contexts->canonical($context, $itemId),
            'user_id'  => $userId > 0 ? $userId : null,
            'username' => mb_substr(trim((string) ($row['username'] ?? '')), 0, 150),
            'rating'   => $rating,
            'text'     => $text,
            'created'  => $created->toSql(),
            'state'    => $state,
        ];
    }

    /**
     * Whether the date of a row of an import is a day of the calendar: Y-m-d, with or without the time H:i or H:i:s.
     * Not the zero date of MySQL, not a day the month has not (30 February), which PHP would take as another day.
     *
     * @param   string  $date  The date
     *
     * @return  boolean
     *
     * @since   1.3.0
     */
    private static function realDate(string $date): bool
    {
        if (!preg_match('~^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2})(?::(\d{2}))?)?$~D', $date, $m)) {
            return false;
        }

        return (int) $m[1] >= 1000 && checkdate((int) $m[2], (int) $m[3], (int) $m[1])
            && (int) ($m[4] ?? 0) <= 23 && (int) ($m[5] ?? 0) <= 59 && (int) ($m[6] ?? 0) <= 59;
    }

    /**
     * Writes a row of an import. Runs in its transaction.
     *
     * @param   string    $context   The type of the object
     * @param   array     $row       The row, checked
     * @param   string[]  $accounts  The usernames of the accounts, by id
     *
     * @return  array  id, result, reason
     *
     * @since   1.2.0
     */
    private function importOne(string $context, array $row, array $accounts): array
    {
        $values = [
            'username' => [$row['user_id'] !== null ? $accounts[$row['user_id']] : $row['username'], ParameterType::STRING],
            'rating'   => [$row['rating'], ParameterType::INTEGER],
            'text'     => [$row['text'] === '' ? null : $row['text'], $row['text'] === '' ? ParameterType::NULL : ParameterType::STRING],
            'state'    => [$row['state'], ParameterType::INTEGER],
            'created'  => [$row['created'], ParameterType::STRING],
        ];

        $existing = $row['user_id'] !== null ? $this->userReview($context, $row['item_id'], $row['user_id']) : null;

        if ($existing) {
            // The later review stays; the same moment keeps the one already there. A change that waits is the latest
            // of the review (since 1.3.0)
            if ($row['created'] <= max((string) ($existing->modified ?? $existing->created), (string) ($existing->pending_created ?? ''))) {
                return ['id' => $existing->id, 'result' => 'skipped', 'reason' => 'older'];
            }

            // A reply to the review replaced stays, marked when the rating or the text is another (since 1.3.0)
            if (self::hasReply($existing) && ($row['rating'] !== $existing->rating || !self::sameText($row['text'], $existing->text))) {
                $values['reply_outdated'] = [1, ParameterType::INTEGER];
            }

            // A change that waited goes with the review it was a change of (since 1.3.0)
            $this->update(
                $existing->id,
                $values + [
                    'modified'           => [null, ParameterType::NULL],
                    'moderator_modified' => [null, ParameterType::NULL],
                    'pending_rating'     => [null, ParameterType::NULL],
                    'pending_text'       => [null, ParameterType::NULL],
                    'pending_created'    => [null, ParameterType::NULL],
                ]
            );

            $id       = $existing->id;
            $previous = $existing->state;
        } else {
            $id = $this->insert(
                $values + [
                    'context' => [$context, ParameterType::STRING],
                    'item_id' => [$row['item_id'], ParameterType::INTEGER],
                    'user_id' => [$row['user_id'], $row['user_id'] === null ? ParameterType::NULL : ParameterType::INTEGER],
                ]
            );

            $previous = null;
        }

        $this->afterCommit[] = fn () => $this->tell(new AfterSaveEvent($this->row($id), $previous === null, $previous, 'import'));

        return ['id' => $id, 'result' => $existing ? 'replaced' : 'added', 'reason' => ''];
    }

    /**
     * Deals with the reviews of a deleted account: as the options say, they stay under the stored username or go.
     *
     * @param   integer  $userId  The id of the deleted user
     *
     * @return  integer  How many reviews were concerned
     *
     * @since   0.1.0
     */
    public function handleUserDelete(int $userId): int
    {
        if ($userId < 1) {
            return 0;
        }

        $delete  = $this->getSettings()->deleteWithUser();
        $touched = $this->objects($this->whereUser($this->db->createQuery(), $userId));

        // The statistics stay as they are when the reviews stay
        $objects = $delete ? $touched : [];

        return $this->change(
            $this->contextsOf($touched),
            function () use ($userId, $delete, $objects): int {
                $this->lockObjects($objects);

                $query = $this->db->createQuery();

                if ($delete) {
                    $this->afterCommit[] = $this->deleted($this->rows($this->whereUser($this->db->createQuery(), $userId)));

                    $query->delete($this->db->quoteName('#__mucronixreviews_reviews'));
                } else {
                    // Nobody is left to take a change that waits: it goes (since 1.3.0)
                    $query->update($this->db->quoteName('#__mucronixreviews_reviews'))
                        ->set($this->db->quoteName('user_id') . ' = NULL')
                        ->set($this->db->quoteName('pending_rating') . ' = NULL')
                        ->set($this->db->quoteName('pending_text') . ' = NULL')
                        ->set($this->db->quoteName('pending_created') . ' = NULL');
                }

                $this->db->setQuery($this->whereUser($query, $userId))->execute();

                $changed = $this->db->getAffectedRows();

                $this->recalculateObjects($objects);

                return $changed;
            }
        );
    }

    /**
     * Counts the statistics of an object anew.
     *
     * @param   string   $context  The type of the object
     * @param   integer  $itemId   The id of the object
     *
     * @return  void
     *
     * @since   0.1.0
     */
    public function recalculate(string $context, int $itemId): void
    {
        $this->change(
            [$context],
            function () use ($context, $itemId): void {
                $this->stats->lock($context, $itemId);
                $this->stats->recalculate($context, $itemId);
            }
        );
    }

    /**
     * Counts the statistics of all objects anew. Statistics of objects without reviews go.
     *
     * @return  integer  How many objects have reviews
     *
     * @since   0.1.0
     */
    public function recalculateAll(): int
    {
        $reviewed = $this->objects($this->db->createQuery());

        foreach ($reviewed as $object) {
            $this->recalculate($object->context, (int) $object->item_id);
        }

        $query = $this->db->createQuery()
            ->select($this->db->quoteName(['s.context', 's.item_id']))
            ->from($this->db->quoteName('#__mucronixreviews_stats', 's'))
            ->join(
                'LEFT',
                $this->db->quoteName('#__mucronixreviews_reviews', 'r'),
                $this->db->quoteName('r.context') . ' = ' . $this->db->quoteName('s.context')
                . ' AND ' . $this->db->quoteName('r.item_id') . ' = ' . $this->db->quoteName('s.item_id')
            )
            ->where($this->db->quoteName('r.id') . ' IS NULL');

        foreach ($this->db->setQuery($query)->loadObjectList() as $object) {
            $this->stats->delete($object->context, (int) $object->item_id);
        }

        return \count($reviewed);
    }

    /**
     * Checks that the author is the user who is logged in and that the user may rate.
     *
     * @param   integer  $userId  The id of the author
     *
     * @return  User
     *
     * @throws  ReviewException
     *
     * @since   0.1.0
     */
    private function requireAuthor(int $userId): User
    {
        $user = Factory::getApplication()->getIdentity();

        if (!$user || $user->guest || $user->block || $userId < 1 || (int) $user->id !== $userId) {
            throw new ReviewException('login', 401);
        }

        if (!$this->isAllowed($user)) {
            throw new ReviewException('group', 403);
        }

        return $user;
    }

    /**
     * Checks the token of the session, in the header or in the form.
     * Not Session::checkToken(): it answers a new session with a redirect to the home page.
     *
     * @return  void
     *
     * @throws  ReviewException
     *
     * @since   0.1.0
     */
    private function requireToken(): void
    {
        $token = Session::getFormToken();
        $input = Factory::getApplication()->getInput();

        if (
            !hash_equals($token, (string) $input->server->get('HTTP_X_CSRF_TOKEN', '', 'alnum'))
            && $input->post->get($token, '', 'raw') !== '1'
        ) {
            throw new ReviewException('token', 403);
        }
    }

    /**
     * Checks that the object can be reviewed by the user.
     *
     * @param   string   $context  The type of the object
     * @param   integer  $itemId   The id of the object
     * @param   User     $user     The user
     *
     * @return  void
     *
     * @throws  ReviewException
     *
     * @since   0.1.0
     */
    private function requireObject(string $context, int $itemId, User $user): void
    {
        $handler = $this->contexts->getHandler($context);

        if ($handler === null) {
            throw new ReviewException('context', 404);
        }

        if ($itemId < 1 || $itemId > self::MAX_ID || !$handler->isAvailable($itemId, $user)) {
            throw new ReviewException('unavailable', 404);
        }
    }

    /**
     * Checks the stars.
     *
     * @param   integer|string  $rating  The stars as they were sent
     *
     * @return  integer
     *
     * @throws  ReviewException
     *
     * @since   0.2.0
     */
    private function checkRating(int|string $rating): int
    {
        if (!preg_match('~^[1-5]$~D', (string) $rating)) {
            throw new ReviewException('rating', 422);
        }

        return (int) $rating;
    }

    /**
     * Cleans a text and checks its length.
     *
     * @param   string   $text     The text as it was sent
     * @param   integer  $maximum  The longest text
     *
     * @return  string
     *
     * @throws  ReviewException
     *
     * @since   0.2.0
     */
    private function plainText(string $text, int $maximum): string
    {
        $text = \strlen($text) > self::MAX_BYTES ? null : TextCleaner::text($text);

        if ($text === null || mb_strlen($text) > $maximum) {
            throw new ReviewException('text_long', 422, [$maximum]);
        }

        return $text;
    }

    /**
     * Cleans and checks the text.
     *
     * @param   string    $text      The text as it was sent
     * @param   Settings  $settings  The options
     *
     * @return  string  Empty if texts are off
     *
     * @throws  ReviewException
     *
     * @since   0.1.0
     */
    private function cleanText(string $text, Settings $settings): string
    {
        if ($settings->textMode() === 'off') {
            return '';
        }

        $text   = $this->plainText($text, $settings->textMax());
        $length = mb_strlen($text);

        if ($settings->textMode() === 'required') {
            if ($length === 0) {
                throw new ReviewException('text_required', 422);
            }

            if ($length < $settings->textMin()) {
                throw new ReviewException('text_short', 422, [$settings->textMin()]);
            }
        }

        return $text;
    }

    /**
     * Writes the review. Runs in a transaction.
     *
     * @param   Settings  $settings  The options
     * @param   string    $context   The type of the object
     * @param   integer   $itemId    The id of the object
     * @param   integer   $userId    The id of the author
     * @param   integer   $rating    The stars
     * @param   string    $text      The clean text
     *
     * @return  SaveResult
     *
     * @throws  ReviewException
     *
     * @since   0.1.0
     */
    private function store(Settings $settings, string $context, int $itemId, int $userId, int $rating, string $text): SaveResult
    {
        $username = $this->lockAuthor($userId);

        $this->stats->lock($context, $itemId);

        $now      = Factory::getDate();
        $existing = $this->userReview($context, $itemId, $userId);

        if ($existing && !$settings->allowEdit()) {
            throw new ReviewException('edit', 403);
        }

        $this->requirePause($userId, $now->toUnix());

        if (!$existing) {
            $this->requireLimit($userId, $now->toUnix(), $settings);
        }

        // A field that is off does not touch what was written while it was on
        if ($existing && $settings->textMode() === 'off') {
            $text = $existing->text;
        }

        $hasLinks = LinkDetector::containsLink($text);
        $hasStops = StopWords::contains($text, $settings->stopWords(), $settings->stopWordExceptions());

        $editWaits = false;

        if ($existing) {
            // Compared with the published text: back to it, a change that waits goes
            $changed = $text !== $existing->text;
            $state   = ModerationRules::stateOfEdited($settings, $existing->state, $changed, $hasLinks, $hasStops);

            // A published review stays as it is while a change of its text waits (since 1.3.0)
            $editWaits = $existing->state === ModerationRules::PUBLISHED && $state === ModerationRules::PENDING;
        } else {
            $state = ModerationRules::stateOfNew($settings, $text !== '', $hasLinks, $hasStops);
        }

        if ($editWaits) {
            // The rating waits with the text; the one that waited before is replaced
            $this->update(
                $existing->id,
                [
                    'username'        => [$username, ParameterType::STRING],
                    'pending_rating'  => [$rating, ParameterType::INTEGER],
                    'pending_text'    => [$text === '' ? null : $text, $text === '' ? ParameterType::NULL : ParameterType::STRING],
                    'pending_created' => [$now->toSql(), ParameterType::STRING],
                ]
            );

            return new SaveResult($existing->id, ModerationRules::PUBLISHED, false, $existing->state, $hasLinks, $hasStops, true, $existing->pending_created !== null);
        }

        $values = [
            'username' => [$username, ParameterType::STRING],
            'rating'   => [$rating, ParameterType::INTEGER],
            'text'     => [$text === '' ? null : $text, $text === '' ? ParameterType::NULL : ParameterType::STRING],
            'state'    => [$state, ParameterType::INTEGER],
        ];

        if ($existing) {
            $id = $existing->id;

            // A text of the author again: the mark of a moderator goes (since 1.2.0)
            if ($changed) {
                $values['moderator_modified'] = [null, ParameterType::NULL];
            }

            // A reply to what the author wrote before is marked: another rating or text is stored (since 1.3.0)
            if (self::hasReply($existing) && ($rating !== $existing->rating || !self::sameText($text, $existing->text))) {
                $values['reply_outdated'] = [1, ParameterType::INTEGER];
            }

            // Whatever waited is no change any more: published at once, or the text is the published one (since 1.3.0)
            $values['pending_rating']  = [null, ParameterType::NULL];
            $values['pending_text']    = [null, ParameterType::NULL];
            $values['pending_created'] = [null, ParameterType::NULL];

            $this->update($id, $values + ['modified' => [$now->toSql(), ParameterType::STRING]]);
        } else {
            $id = $this->insert(
                $values + [
                    'context' => [$context, ParameterType::STRING],
                    'item_id' => [$itemId, ParameterType::INTEGER],
                    'user_id' => [$userId, ParameterType::INTEGER],
                    'created' => [$now->toSql(), ParameterType::STRING],
                ]
            );
        }

        $this->stats->recalculate($context, $itemId);

        return new SaveResult($id, $state, !$existing, $existing ? (int) $existing->state : null, $hasLinks, $hasStops);
    }

    /**
     * Locks the account of the author until the end of the transaction: two requests of one user come one after
     * another, so neither the limit nor the pause can be outrun, and an account deleted meanwhile leaves no review.
     * The query builder has no FOR UPDATE for MySQL.
     *
     * @param   integer  $userId  The id of the author
     *
     * @return  string  The username
     *
     * @throws  ReviewException  If the account is gone or blocked
     *
     * @since   0.1.0
     */
    private function lockAuthor(int $userId): string
    {
        $query = $this->db->createQuery()
            ->setQuery(
                'SELECT ' . $this->db->quoteName('username') . ' FROM ' . $this->db->quoteName('#__users')
                . ' WHERE ' . $this->db->quoteName('id') . ' = :userId AND ' . $this->db->quoteName('block') . ' = 0 FOR UPDATE'
            )
            ->bind(':userId', $userId, ParameterType::INTEGER);

        $username = $this->db->setQuery($query)->loadResult();

        if ($username === null) {
            throw new ReviewException('login', 401);
        }

        return $username;
    }

    /**
     * Checks the pause since the last review the user has sent.
     *
     * @param   integer  $userId  The id of the author
     * @param   integer  $now     The time
     *
     * @return  void
     *
     * @throws  ReviewException
     *
     * @since   0.1.0
     */
    private function requirePause(int $userId, int $now): void
    {
        $query = $this->db->createQuery()
            // A change that waits counts as well (since 1.3.0)
            ->select(
                'MAX(GREATEST(COALESCE(' . $this->db->quoteName('modified') . ', ' . $this->db->quoteName('created') . '), COALESCE('
                . $this->db->quoteName('pending_created') . ', ' . $this->db->quoteName('created') . ')))'
            )
            ->from($this->db->quoteName('#__mucronixreviews_reviews'));

        $last = $this->db->setQuery($this->whereUser($query, $userId))->loadResult();

        if ($last !== null && $now - Factory::getDate($last)->toUnix() < self::FLOOD_SECONDS) {
            throw new ReviewException('flood', 429);
        }
    }

    /**
     * Checks the limit of new reviews in the last 24 hours.
     *
     * @param   integer   $userId    The id of the author
     * @param   integer   $now       The time
     * @param   Settings  $settings  The options
     *
     * @return  void
     *
     * @throws  ReviewException
     *
     * @since   0.1.0
     */
    private function requireLimit(int $userId, int $now, Settings $settings): void
    {
        $limit = $settings->dailyLimit();

        if ($limit === 0) {
            return;
        }

        $since = Factory::getDate($now - 86400)->toSql();

        $query = $this->db->createQuery()
            ->select('COUNT(*)')
            ->from($this->db->quoteName('#__mucronixreviews_reviews'))
            ->where($this->db->quoteName('created') . ' > :since')
            ->bind(':since', $since);

        if ((int) $this->db->setQuery($this->whereUser($query, $userId))->loadResult() >= $limit) {
            throw new ReviewException('limit', 429);
        }
    }

    /**
     * Inserts a review.
     *
     * @param   array  $values  The columns, each with its value and type
     *
     * @return  integer  The id
     *
     * @since   0.1.0
     */
    private function insert(array $values): int
    {
        $columns = array_keys($values);

        $query = $this->db->createQuery()
            ->insert($this->db->quoteName('#__mucronixreviews_reviews'))
            ->columns($this->db->quoteName($columns))
            ->values(':' . implode(', :', $columns));

        foreach ($columns as $column) {
            $query->bind(':' . $column, $values[$column][0], $values[$column][1]);
        }

        $this->db->setQuery($query)->execute();

        return (int) $this->db->insertid();
    }

    /**
     * Updates a review.
     *
     * @param   integer  $id      The id
     * @param   array    $values  The columns, each with its value and type
     *
     * @return  void
     *
     * @since   0.1.0
     */
    private function update(int $id, array $values): void
    {
        $query = $this->db->createQuery()
            ->update($this->db->quoteName('#__mucronixreviews_reviews'))
            ->where($this->db->quoteName('id') . ' = :id')
            ->bind(':id', $id, ParameterType::INTEGER);

        foreach (array_keys($values) as $column) {
            $query->set($this->db->quoteName($column) . ' = :' . $column)
                ->bind(':' . $column, $values[$column][0], $values[$column][1]);
        }

        $this->db->setQuery($query)->execute();
    }

    /**
     * Changes reviews by their ids and recalculates their objects.
     *
     * @param   integer[]       $ids       The ids
     * @param   QueryInterface  $query     The change, without its conditions
     * @param   boolean         $deleting  Whether the change deletes: the plugins are told what is gone (since 1.2.0)
     *
     * @return  integer  How many reviews have changed
     *
     * @since   0.1.0
     */
    private function changeByIds(array $ids, QueryInterface $query, bool $deleting = false): int
    {
        $ids = array_values(array_unique(array_filter(ArrayHelper::toInteger($ids), static fn (int $id): bool => $id > 0)));

        if (!$ids) {
            return 0;
        }

        $objects = $this->objects($this->db->createQuery()->whereIn($this->db->quoteName('id'), $ids));

        return $this->change(
            $this->contextsOf($objects),
            function () use ($ids, $query, $objects, $deleting): int {
                $this->lockObjects($objects);

                if ($deleting) {
                    $this->afterCommit[] = $this->deleted($this->rows($this->db->createQuery()->whereIn($this->db->quoteName('id'), $ids)));
                }

                $this->db->setQuery($query->whereIn($this->db->quoteName('id'), $ids))->execute();

                $changed = $this->db->getAffectedRows();

                $this->recalculateObjects($objects);

                return $changed;
            }
        );
    }

    /**
     * Returns the objects of reviews, in the order of the locks.
     *
     * @param   QueryInterface  $query  The conditions of the reviews
     *
     * @return  object[]
     *
     * @since   0.1.0
     */
    private function objects(QueryInterface $query): array
    {
        $query->select('DISTINCT ' . implode(', ', $this->db->quoteName(['context', 'item_id'])))
            ->from($this->db->quoteName('#__mucronixreviews_reviews'))
            ->order($this->db->quoteName(['context', 'item_id']));

        return $this->db->setQuery($query)->loadObjectList();
    }

    /**
     * Locks the statistics of objects.
     *
     * @param   object[]  $objects  The objects
     *
     * @return  void
     *
     * @since   0.1.0
     */
    private function lockObjects(array $objects): void
    {
        foreach ($objects as $object) {
            $this->stats->lock($object->context, (int) $object->item_id);
        }
    }

    /**
     * Recalculates the statistics of locked objects.
     *
     * @param   object[]  $objects  The objects
     *
     * @return  void
     *
     * @since   0.1.0
     */
    private function recalculateObjects(array $objects): void
    {
        foreach ($objects as $object) {
            $this->stats->recalculate($object->context, (int) $object->item_id);
        }
    }

    /**
     * Reads the present username of the author of a review.
     *
     * @param   integer  $id  The id of the review
     *
     * @return  string|null  Null if the account is deleted
     *
     * @since   0.2.0
     */
    private function username(int $id): ?string
    {
        $query = $this->db->createQuery()
            ->select($this->db->quoteName('u.username'))
            ->from($this->db->quoteName('#__mucronixreviews_reviews', 'r'))
            ->join('INNER', $this->db->quoteName('#__users', 'u'), $this->db->quoteName('u.id') . ' = ' . $this->db->quoteName('r.user_id'))
            ->where($this->db->quoteName('r.id') . ' = :id')
            ->bind(':id', $id, ParameterType::INTEGER);

        return $this->db->setQuery($query)->loadResult();
    }

    /**
     * Adds the condition on the id of the review to a query.
     *
     * @param   QueryInterface  $query  The query
     * @param   integer         $id     The id of the review
     *
     * @return  QueryInterface
     *
     * @since   0.2.0
     */
    private function whereId(QueryInterface $query, int $id): QueryInterface
    {
        return $query->where($this->db->quoteName('id') . ' = :id')
            ->bind(':id', $id, ParameterType::INTEGER);
    }

    /**
     * Adds the condition on the author to a query.
     *
     * @param   QueryInterface  $query   The query
     * @param   integer         $userId  The id of the author
     *
     * @return  QueryInterface
     *
     * @since   0.1.0
     */
    private function whereUser(QueryInterface $query, int $userId): QueryInterface
    {
        return $query->where($this->db->quoteName('user_id') . ' = :userId')
            ->bind(':userId', $userId, ParameterType::INTEGER);
    }

    /**
     * Asks the plugins whether the user may review the object.
     *
     * @param   string   $context  The type of the object
     * @param   integer  $itemId   The id of the object, as the page has it
     * @param   User     $user     The user
     *
     * @return  void
     *
     * @throws  ReviewException  With the reason the plugin gave
     *
     * @since   1.2.0
     */
    private function requireAllowed(string $context, int $itemId, User $user): void
    {
        $refusal = $this->refusalOf($context, $itemId, $user);

        if ($refusal !== null) {
            throw new ReviewException('denied', 403, [], $refusal);
        }
    }

    /**
     * Checks that the moderator is the user who is logged in, with the right to change the state of reviews.
     *
     * @param   integer  $userId  The id of the moderator
     *
     * @return  void
     *
     * @throws  ReviewException
     *
     * @since   1.2.0
     */
    private function requireModerator(int $userId): void
    {
        $user     = Factory::getApplication()->getIdentity();
        $loggedIn = $user && !$user->guest && !$user->block && $userId > 0 && $userId === (int) $user->id;

        if (!$loggedIn) {
            throw new ReviewException('login', 401);
        }

        if (!$user->authorise('core.edit.state', 'com_mucronixreviews')) {
            throw new ReviewException('moderate', 403);
        }
    }

    /**
     * Reads a review that has to be there.
     *
     * @param   integer  $id  The id
     *
     * @return  object
     *
     * @throws  ReviewException  If it is not
     *
     * @since   1.2.0
     */
    private function requireReview(int $id): object
    {
        return $this->row($id) ?? throw new ReviewException('not_found', 404, []);
    }

    /**
     * Reads a review with all its columns.
     *
     * @param   integer  $id  The id
     *
     * @return  object|null
     *
     * @since   1.2.0
     */
    private function row(int $id): ?object
    {
        return $this->rows($this->whereId($this->db->createQuery(), $id))[0] ?? null;
    }

    /**
     * Reads reviews with all their columns, the numbers as numbers.
     *
     * @param   QueryInterface  $query  The conditions
     *
     * @return  object[]
     *
     * @since   1.2.0
     */
    private function rows(QueryInterface $query): array
    {
        $query->select('*')
            ->from($this->db->quoteName('#__mucronixreviews_reviews'))
            ->order($this->db->quoteName('id'));

        $rows = $this->db->setQuery($query)->loadObjectList();

        foreach ($rows as $row) {
            foreach (['id', 'item_id', 'rating', 'state', 'reply_outdated'] as $column) {
                $row->$column = (int) $row->$column;
            }

            $row->user_id = $row->user_id === null ? null : (int) $row->user_id;
        }

        return $rows;
    }

    /**
     * Returns what tells the plugins which of some reviews are gone, once the change is committed.
     *
     * @param   object[]  $rows  The reviews, read before the change
     *
     * @return  callable
     *
     * @since   1.2.0
     */
    private function deleted(array $rows): callable
    {
        return function () use ($rows): void {
            if (!$rows) {
                return;
            }

            $query = $this->db->createQuery()
                ->select($this->db->quoteName('id'))
                ->from($this->db->quoteName('#__mucronixreviews_reviews'))
                ->whereIn($this->db->quoteName('id'), array_column($rows, 'id'));

            $left = ArrayHelper::toInteger($this->db->setQuery($query)->loadColumn());
            $gone = array_values(array_filter($rows, static fn (object $row): bool => !\in_array($row->id, $left, true)));

            if ($gone) {
                $this->tell(new AfterDeleteEvent($gone));
            }
        };
    }

    /**
     * Tells the plugins of the group. What a plugin breaks is for the log: the change is stored.
     *
     * @param   Event  $event  The event
     *
     * @return  boolean  False if a plugin failed
     *
     * @since   1.2.0
     */
    private function tell(Event $event): bool
    {
        try {
            // This also loads the plugins of the group
            $this->contexts->getHandlers();
            $this->dispatcher->dispatch($event->getName(), $event);
        } catch (\Throwable $e) {
            Log::add($event->getName() . ': ' . $e->getMessage(), Log::ERROR, 'com_mucronixreviews');

            return false;
        }

        return true;
    }

    /**
     * Adds the condition on the object to a query.
     *
     * @param   QueryInterface  $query    The query
     * @param   string          $context  The type of the object
     * @param   integer         $itemId   The id of the object
     *
     * @return  QueryInterface
     *
     * @since   1.2.0
     */
    private function whereItem(QueryInterface $query, string $context, int $itemId): QueryInterface
    {
        return $query->where($this->db->quoteName('context') . ' = :itemContext')
            ->where($this->db->quoteName('item_id') . ' = :itemItemId')
            ->bind(':itemContext', $context)
            ->bind(':itemItemId', $itemId, ParameterType::INTEGER);
    }

    /**
     * Returns the types of objects.
     *
     * @param   object[]  $objects  The objects
     *
     * @return  string[]
     *
     * @since   0.3.0
     */
    private function contextsOf(array $objects): array
    {
        return array_values(array_unique(array_column($objects, 'context')));
    }

    /**
     * Runs a change as one transaction and tells that it is done.
     *
     * @param   string[]  $contexts  The types of the objects that are concerned
     * @param   callable  $work      The change
     *
     * @return  mixed  What the change returns
     *
     * @throws  \Throwable  What the change throws, after everything is undone
     *
     * @since   0.3.0
     */
    private function change(array $contexts, callable $work): mixed
    {
        $this->db->transactionStart(true);
        $this->afterCommit = [];

        try {
            $result = $work();

            $this->db->transactionCommit(true);
        } catch (\Throwable $e) {
            $this->db->transactionRollback(true);

            throw $e;
        } finally {
            // What was read before may have changed
            $this->statsRead   = [];
            $this->typeAverage = [];
            $waiting           = $this->afterCommit;
            $this->afterCommit = [];
        }

        // Only what was committed: an exception has left before
        foreach ($waiting as $tell) {
            $tell();
        }

        if ($contexts) {
            try {
                // This also loads the plugins that want to know
                $this->contexts->getHandlers();
                $this->dispatcher->dispatch(AfterChangeEvent::NAME, new AfterChangeEvent($contexts));
            } catch (\Throwable $e) {
                // The change is stored, whatever becomes of a cache
                Log::add('After a change: ' . $e->getMessage(), Log::ERROR, 'com_mucronixreviews');
            }
        }

        return $result;
    }
}
