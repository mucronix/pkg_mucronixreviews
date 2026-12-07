<?php

/**
 * A plugin of the group mucronixreviews for the checks of the stand, as an integration would be: it writes what it
 * hears into mxrprobe.log at the root of the site, and registers the type com_probe.item, whose ids 2 and 3 keep
 * their reviews under 1 and 5 under 4. Object 2 is "archived": it can be seen, not reviewed. And com_probe.page, a
 * type of YOOtheme Pro whose object 7 is on every page, as a product on the page of a product. Not part of the package.
 *
 * The events of 1.2, by its parameters, which the checks write: deny "<type>.<id>" with the reason deny_reason; places
 * puts a mark into every place of the block; sign gives a name to the reviews without an account whose stored username
 * it is; form adds the field probe_note to the form of a review in the administrator. What it hears is logged as JSON.
 */

namespace Mucronix\Plugin\Mucronixreviews\Mxrprobe\Extension;

\defined('_JEXEC') or die;

use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\User\User;
use Joomla\Event\Event;
use Joomla\Event\SubscriberInterface;
use Mucronix\Component\MucronixReviews\Administrator\Context\CanonicalContextInterface;
use Mucronix\Component\MucronixReviews\Administrator\Context\ContextHandlerInterface;
use Mucronix\Component\MucronixReviews\Administrator\Context\ViewableContextInterface;
use Mucronix\Component\MucronixReviews\Administrator\Context\YoothemeContextInterface;
use Mucronix\Component\MucronixReviews\Administrator\Event\AfterDeleteEvent;
use Mucronix\Component\MucronixReviews\Administrator\Event\AfterReplyEvent;
use Mucronix\Component\MucronixReviews\Administrator\Event\AfterSaveEvent;
use Mucronix\Component\MucronixReviews\Administrator\Event\AuthorNamesEvent;
use Mucronix\Component\MucronixReviews\Administrator\Event\BlockPlaceEvent;
use Mucronix\Component\MucronixReviews\Administrator\Event\CanReviewEvent;
use Mucronix\Component\MucronixReviews\Administrator\Event\RegisterContextsEvent;

final class Mxrprobe extends CMSPlugin implements SubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [
            'onAfterRoute'                      => 'route',
            // The API has a route of its own
            'onBeforeApiRoute'                  => 'route',
            'onContentAfterDelete'              => 'deleted',
            'onMucronixReviewsRegisterContexts' => 'register',
            'onMucronixReviewsCanReview'        => 'canReview',
            'onMucronixReviewsBlockPlace'       => 'place',
            'onMucronixReviewsAfterSave'        => 'afterSave',
            'onMucronixReviewsAfterDelete'      => 'afterDelete',
            'onMucronixReviewsAfterReply'       => 'afterReply',
            'onMucronixReviewsAuthorNames'      => 'names',
            'onContentPrepareForm'              => 'form',
        ];
    }

    public static function json(array $line): void
    {
        self::log(json_encode($line, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    public function canReview(CanReviewEvent $event): void
    {
        self::json(['e' => 'can', 'object' => $event->getContext() . '.' . $event->getItemId(), 'user' => (int) $event->getUser()->id]);

        if ($this->params->get('deny', '') === $event->getContext() . '.' . $event->getItemId()) {
            $event->deny((string) $this->params->get('deny_reason', ''));
        }
    }

    public function place(BlockPlaceEvent $event): void
    {
        if ($this->params->get('places')) {
            $event->addHtml('<i data-probe="' . $event->getPlace() . ':' . ($event->getReview()->id ?? $event->getContext() . '.' . $event->getItemId()) . '"></i>');
        }
    }

    public function afterSave(AfterSaveEvent $event): void
    {
        $review = $event->getReview();

        self::json(['e' => 'save', 'origin' => $event->getOrigin(), 'id' => $review->id, 'item' => $review->context . '.' . $review->item_id, 'user' => $review->user_id, 'new' => $event->isNew(), 'previous' => $event->getPreviousState(), 'state' => $review->state, 'rating' => $review->rating, 'note' => $event->getData()['probe_note'] ?? null]);
    }

    public function afterDelete(AfterDeleteEvent $event): void
    {
        self::json(['e' => 'delete', 'ids' => array_column($event->getReviews(), 'id'), 'items' => array_values(array_unique(array_map(fn ($r) => $r->context . '.' . $r->item_id, $event->getReviews())))]);
    }

    public function afterReply(AfterReplyEvent $event): void
    {
        self::json(['e' => 'reply', 'id' => $event->getReview()->id, 'first' => $event->isFirst(), 'reply' => $event->getReview()->reply, 'created' => $event->getReview()->reply_created !== null]);
    }

    public function names(AuthorNamesEvent $event): void
    {
        self::json(['e' => 'names', 'ids' => array_keys($event->getReviews())]);

        foreach ($event->getReviews() as $id => $review) {
            if ($review->username !== '' && $review->username === $this->params->get('sign', '')) {
                $event->setName($id, 'Signed ' . $review->username);
            }
        }
    }

    public function form(Event $event): void
    {
        $form = method_exists($event, 'getForm') ? $event->getForm() : $event->getArgument('0');

        if ($this->params->get('form') && $form instanceof \Joomla\CMS\Form\Form && $form->getName() === 'com_mucronixreviews.review') {
            $form->load('<form><fieldset name="probe"><field name="probe_note" type="text" label="Probe note" filter="raw"/></fieldset></form>');
        }
    }

    public static function log(string $line): void
    {
        file_put_contents(JPATH_ROOT . '/mxrprobe.log', $line . "\n", FILE_APPEND);
    }

    public function route(): void
    {
        $app = $this->getApplication();

        self::log('route ' . ($app->isClient('site') ? 'site' : ($app->isClient('administrator') ? 'administrator' : ($app->isClient('api') ? 'api' : 'other'))));
    }

    public function deleted(Event $event): void
    {
        self::log('delete ' . $event->getArgument('context', $event->getArgument('0')));
    }

    public function register(RegisterContextsEvent $event): void
    {
        self::log('register');

        $event->addHandler(
            new class () implements ContextHandlerInterface, ViewableContextInterface, CanonicalContextInterface {
                public function getContext(): string
                {
                    return 'com_probe.item';
                }

                public function getLabel(): string
                {
                    return 'Probe items';
                }

                public function isAvailable(int $itemId, User $user): bool
                {
                    Mxrprobe::log('available ' . $itemId);

                    return $itemId >= 1 && $itemId <= 40 && $itemId !== 2;
                }

                public function isViewable(int $itemId, User $user): bool
                {
                    return $itemId >= 1 && $itemId <= 40;
                }

                public function getCanonicalItemId(int $itemId): int
                {
                    return [2 => 1, 3 => 1, 5 => 4][$itemId] ?? $itemId;
                }

                public function getTitle(int $itemId): string
                {
                    return 'Probe ' . $itemId;
                }

                public function getUrl(int $itemId): string
                {
                    return str_replace('administrator/', '', Uri::base()) . 'index.php?probe=' . $itemId;
                }

                public function getSchemaType(): ?string
                {
                    return 'Product';
                }
            }
        );

        $event->addHandler(
            new class () implements ContextHandlerInterface, YoothemeContextInterface {
                public function getContext(): string
                {
                    return 'com_probe.page';
                }

                public function getLabel(): string
                {
                    return 'Probe pages';
                }

                public function isAvailable(int $itemId, User $user): bool
                {
                    return $itemId >= 1 && $itemId <= 40;
                }

                public function getTitle(int $itemId): string
                {
                    return 'Probe page ' . $itemId;
                }

                public function getUrl(int $itemId): string
                {
                    return '';
                }

                public function getSchemaType(): ?string
                {
                    return null;
                }

                public function getYoothemeTypes(): array
                {
                    return [];
                }

                public function getYoothemeItemId(object $item): int
                {
                    return 0;
                }

                public function getPageItemId(): int
                {
                    return 7;
                }
            }
        );
    }
}
