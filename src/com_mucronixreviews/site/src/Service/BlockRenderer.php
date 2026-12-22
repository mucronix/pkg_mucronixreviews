<?php

/**
 * @package     Mucronix Reviews
 * @subpackage  com_mucronixreviews
 *
 * @copyright   (C) 2026 Mucronix
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Mucronix\Component\MucronixReviews\Site\Service;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\FileLayout;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\User\User;
use Mucronix\Component\MucronixReviews\Administrator\Context\YoothemeContextInterface;
use Mucronix\Component\MucronixReviews\Administrator\Service\ContextRegistry;
use Mucronix\Component\MucronixReviews\Administrator\Service\ModerationRules;
use Mucronix\Component\MucronixReviews\Administrator\Service\ReviewService;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Shows the reviews on the site, by the layouts of the component. A template replaces a layout with
 * html/layouts/com_mucronixreviews/<name>.php.
 *
 * Whether the visitor may see the object is checked by the caller.
 *
 * @since  0.3.0
 */
class BlockRenderer
{
    /**
     * The classes of UIkit, for a template of YOOtheme Pro
     *
     * @var    string[]
     * @since  0.5.0
     */
    public const UIKIT = [
        'kit'      => 'uikit',
        'button'   => 'uk-button uk-button-default',
        'submit'   => 'uk-button uk-button-primary',
        'textarea' => 'uk-textarea',
        'notice'   => 'uk-alert',
        'success'  => 'uk-alert uk-alert-success',
        'error'    => 'uk-alert uk-alert-danger',
    ];

    /**
     * The start of the mark of a block that is made after the component, see placeBlock()
     *
     * @var    string
     * @since  1.0.1
     */
    public const PLACE = 'mucronixreviews:block:';

    /**
     * A link that leads to the form of an object (an email that asks for a review, since 1.3.0):
     * ?mxr_review=<the id of the object>#mxr-review. The form of that object comes open, or, for a guest, the text that
     * asks to log in, and the id FRAGMENT is on it: the browser goes there itself, no script is needed. After logging in
     * the guest comes back to the same address, so to the open form. Nothing of it when the object takes no review from
     * this user any more (a review left since, the object closed): the page as it is.
     *
     * @var    string
     * @since  1.3.0
     */
    public const OPEN = 'mxr_review';

    /**
     * The id the form, or the text for a guest, has when a link leads to it
     *
     * @var    string
     * @since  1.3.0
     */
    public const FRAGMENT = 'mxr-review';

    /**
     * Whether the form a link leads to was made: the id is on the first one only
     *
     * @var    boolean
     * @since  1.3.0
     */
    private bool $opened = false;

    /**
     * The objects whose whole block is on the page: one for a page, however it is put there
     *
     * @var    boolean[]
     * @since  0.5.0
     */
    private array $blocks = [];

    /**
     * The classes of the template, once worked out
     *
     * @var    string[]|null
     * @since  0.5.0
     */
    private ?array $ui = null;

    /**
     * Constructor
     *
     * @param   ReviewService    $reviews   The reviews
     * @param   ContextRegistry  $contexts  The types of objects
     *
     * @since   0.3.0
     */
    public function __construct(private readonly ReviewService $reviews, private readonly ContextRegistry $contexts)
    {
    }

    /**
     * Shows the block: the summary, the form or a notice instead of it, and the list.
     *
     * @param   string   $context  The type of the object
     * @param   integer  $itemId   The id of the object
     * @param   array    $options  form and list: whether they are shown, yes if left out; return: the address of the page
     *
     * @return  string  Empty if the block of the object is on the page already
     *
     * @since   0.3.0
     */
    public function renderBlock(string $context, int $itemId, array $options = []): string
    {
        if (isset($this->blocks[$context . '.' . $itemId])) {
            return '';
        }

        $this->blocks[$context . '.' . $itemId] = true;

        $this->prepare();

        return $this->layout(
            'block',
            [
                'anchor' => $this->anchor($context, $itemId),
                'body'   => $this->renderBody($context, $itemId, $options),
            ]
        );
    }

    /**
     * Holds the place of a block that is made only if the place reaches the page (since 1.0.1): a template may leave out
     * what an event gave, as the templates of the builder of YOOtheme Pro do with the events of an article, and it is
     * known only after the component. Nothing is made and no asset is loaded now; fillPlaces() makes the block. The
     * options are in the mark itself, so it stays whole in a cached view.
     *
     * @param   string   $context  The type of the object
     * @param   integer  $itemId   The id of the object
     * @param   array    $options  form and list, as for renderBlock()
     *
     * @return  string  The mark of the place
     *
     * @since   1.0.1
     */
    public function placeBlock(string $context, int $itemId, array $options = []): string
    {
        $flags = (($options['form'] ?? true) ? 'f' : '') . (($options['list'] ?? true) ? 'l' : '');

        return '<!--' . self::PLACE . $context . ':' . $itemId . ':' . ($flags ?: '-') . '-->';
    }

    /**
     * Makes the blocks whose marks reached the page, if the visitor may see their object. A mark that is not one is
     * left as it is.
     *
     * @param   string  $html  The output of the component
     * @param   User    $user  The visitor
     *
     * @return  string
     *
     * @since   1.0.1
     */
    public function fillPlaces(string $html, User $user): string
    {
        if (!str_contains($html, '<!--' . self::PLACE)) {
            return $html;
        }

        return (string) preg_replace_callback(
            '~<!--' . preg_quote(self::PLACE, '~') . '(?<context>[a-z0-9_]{1,50}\.[a-z0-9_]{1,50}):(?<id>[1-9]\d{0,9}):(?<flags>f?l?|-)-->~',
            function (array $mark) use ($user): string {
                $context = $mark['context'];
                $itemId  = (int) $mark['id'];
                $handler = $this->contexts->getHandler($context);

                // The object of the page as on its page, an archived article too; any other as for a shortcode with an id
                $isPage    = $handler instanceof YoothemeContextInterface && $handler->getPageItemId() === $itemId;
                $isVisible = $isPage ? $this->contexts->isViewable($context, $itemId, $user) : (bool) $handler?->isAvailable($itemId, $user);

                if (!$isVisible) {
                    return '';
                }

                $url = (string) $handler->getUrl($itemId);

                return $this->renderBlock(
                    $context,
                    $itemId,
                    [
                        'form'   => str_contains($mark['flags'], 'f'),
                        'list'   => str_contains($mark['flags'], 'l'),
                        'return' => $url !== '' ? $url : Uri::getInstance()->toString(),
                    ]
                );
            },
            $html
        );
    }

    /**
     * Shows what is in the block.
     *
     * @param   string   $context  The type of the object
     * @param   integer  $itemId   The id of the object
     * @param   array    $options  As for renderBlock()
     *
     * @return  string
     *
     * @since   0.3.0
     */
    public function renderBody(string $context, int $itemId, array $options = []): string
    {
        $this->prepare();

        $showList = $options['list'] ?? true;
        $stats    = $this->reviews->getStats($context, $itemId);

        return $this->layout(
            'body',
            [
                'summary' => $this->renderSummary($context, $itemId) . $this->reviews->placeHtml('summary.after', $context, $itemId),
                'form'    => ($options['form'] ?? true) ? $this->renderForm($context, $itemId, $options['return'] ?? Uri::getInstance()->toString(), $showList) : '',
                'list'    => $showList && $stats->rating_count > 0 ? $this->renderList($context, $itemId, $stats->rating_count) : '',
            ]
        );
    }

    /**
     * Shows the summary.
     *
     * @param   string   $context  The type of the object
     * @param   integer  $itemId   The id of the object
     *
     * @return  string
     *
     * @since   0.3.0
     */
    public function renderSummary(string $context, int $itemId): string
    {
        $this->prepare();

        $stats = $this->reviews->getStats($context, $itemId);

        return $this->layout(
            'summary',
            [
                'stars'   => $this->renderStars($stats->rating_average),
                'average' => number_format($stats->rating_average, 1, Text::_('COM_MUCRONIXREVIEWS_DECIMAL_SEPARATOR'), ''),
                'ratings' => $stats->rating_count,
                'object'  => $context . '.' . $itemId,
            ]
        );
    }

    /**
     * Shows stars, rounded as the options say.
     *
     * @param   float   $rating  The rating, 0 to 5
     * @param   string  $label   What a screen reader says. Empty if the text next to the stars says it.
     *
     * @return  string
     *
     * @since   0.3.0
     */
    public function renderStars(float $rating, string $label = ''): string
    {
        $rating = min(5, max(0, $rating));
        $fill   = $this->reviews->getSettings()->rounding() === 'whole' ? 10 * (int) round($rating) : 5 * (int) round($rating * 2);

        return $this->layout('stars', ['fill' => $fill, 'label' => $label]);
    }

    /**
     * Shows the stars of one review, with what a screen reader says.
     *
     * @param   integer  $rating  The stars, 1 to 5
     *
     * @return  string
     *
     * @since   0.5.0
     */
    public function renderRating(int $rating): string
    {
        $this->prepare();

        return $this->renderStars($rating, Text::sprintf('COM_MUCRONIXREVIEWS_N_OF_FIVE', $rating));
    }

    /**
     * Shows a page of the list, the reviews alone.
     *
     * @param   string   $context  The type of the object
     * @param   integer  $itemId   The id of the object
     * @param   integer  $offset   Where the page starts
     *
     * @return  string
     *
     * @since   0.3.0
     */
    public function renderReviews(string $context, int $itemId, int $offset = 0): string
    {
        $this->prepare();

        $settings = $this->reviews->getSettings();
        $format   = Text::_($settings->dateFormat());
        $html     = '';

        foreach ($this->reviews->getReviews($context, $itemId, ['offset' => $offset]) as $review) {
            $html .= $this->layout(
                'review',
                [
                    'review'      => $review,
                    'stars'       => $this->renderStars((int) $review->rating, Text::sprintf('COM_MUCRONIXREVIEWS_N_OF_FIVE', (int) $review->rating)),
                    'date'        => $settings->showDate() ? HTMLHelper::_('date', $review->created, $format) : '',
                    'time'        => HTMLHelper::_('date', $review->created, 'c'),
                    'moderated'   => $review->moderator_modified ? HTMLHelper::_('date', $review->moderator_modified, $format) : '',
                    'moderatedAt' => $review->moderator_modified ? HTMLHelper::_('date', $review->moderator_modified, 'c') : '',
                    'afterAuthor' => $this->reviews->placeHtml('review.author', $context, $itemId, $review),
                    'afterText'   => $this->reviews->placeHtml('review.after', $context, $itemId, $review),
                ]
            );
        }

        return $html;
    }

    /**
     * Returns where the page after another one starts.
     *
     * @param   integer  $offset   Where the other page starts
     * @param   integer  $ratings  The number of published reviews
     *
     * @return  integer|null  Null if there is none
     *
     * @since   0.3.0
     */
    public function next(int $offset, int $ratings): ?int
    {
        $next = $offset + $this->reviews->getSettings()->listLimit();

        return $next < $ratings ? $next : null;
    }

    /**
     * Returns the id of the block.
     *
     * @param   string   $context  The type of the object
     * @param   integer  $itemId   The id of the object
     *
     * @return  string
     *
     * @since   0.3.0
     */
    public function anchor(string $context, int $itemId): string
    {
        return 'mxr-' . str_replace(['.', '_'], '-', $context) . '-' . $itemId;
    }

    /**
     * Shows the list with its button.
     *
     * @param   string   $context  The type of the object
     * @param   integer  $itemId   The id of the object
     * @param   integer  $ratings  The number of published reviews
     *
     * @return  string
     *
     * @since   0.3.0
     */
    private function renderList(string $context, int $itemId, int $ratings): string
    {
        return $this->layout(
            'list',
            [
                'reviews' => $this->renderReviews($context, $itemId),
                'next'    => $this->next(0, $ratings),
                'url'     => Route::_('index.php?option=com_mucronixreviews&task=list.more&context=' . $context . '&item_id=' . $itemId, false),
                'object'  => $context . '.' . $itemId,
            ]
        );
    }

    /**
     * Shows the form, or the notice that stands instead of it.
     *
     * @param   string   $context   The type of the object
     * @param   integer  $itemId    The id of the object
     * @param   string   $return    The address of the page
     * @param   boolean  $showList  Whether the list is shown with the form
     *
     * @return  string  Empty if the object cannot be reviewed any more
     *
     * @since   0.3.0
     */
    private function renderForm(string $context, int $itemId, string $return, bool $showList): string
    {
        $user    = Factory::getApplication()->getIdentity() ?? new User();
        $handler = $this->contexts->getHandler($context);

        if ($handler === null || !$handler->isAvailable($itemId, $user)) {
            // Who may not see it as a guest may be allowed to after logging in, but then would not be here
            return '';
        }

        $open = $this->linkedTo($context, $itemId);

        if ($user->guest) {
            // Back from logging in to the form the link led to
            $back = $open ? $this->withLink($return, $itemId) : $return;

            // A plugin may refuse a guest too: a reason with words in [ ] takes the place of the text of a guest, the
            // words the link to log in; a reason without them is not shown to a guest, who is asked to log in (since 1.3.0)
            $refusal = $this->reviews->refusalOf($context, $itemId, $user);

            if ($refusal !== null && preg_match('~\[[^\[\]]+\]~', $refusal)) {
                $login = htmlspecialchars(Route::_('index.php?option=com_users&view=login&return=' . urlencode(base64_encode($back)), false), ENT_QUOTES, 'UTF-8');

                return $this->notice(preg_replace_callback('~\[([^\[\]]+)\]~', static fn (array $m): string => '<a href="' . $login . '">' . $m[1] . '</a>', htmlspecialchars($refusal, ENT_QUOTES, 'UTF-8')), $open);
            }

            return $this->notice($this->guestText($back), $open);
        }

        if (!$this->reviews->isAllowed($user)) {
            return $this->notice(htmlspecialchars(Text::_('COM_MUCRONIXREVIEWS_ERROR_GROUP'), ENT_QUOTES, 'UTF-8'));
        }

        // A plugin may refuse, with its reason (since 1.2.0)
        $refusal = $this->reviews->refusalOf($context, $itemId, $user);

        if ($refusal !== null) {
            return $this->notice(htmlspecialchars($refusal, ENT_QUOTES, 'UTF-8'));
        }

        $settings = $this->reviews->getSettings();
        $existing = $this->reviews->getUserReview($context, $itemId, (int) $user->id);

        if ($existing && !$settings->allowEdit()) {
            return $this->notice(htmlspecialchars(Text::_('COM_MUCRONIXREVIEWS_ERROR_EDIT'), ENT_QUOTES, 'UTF-8'));
        }

        $kept = $this->takeKept($context, $itemId);
        // A link opens the form of a review not left yet; one left since: the page as it is
        $open = $open && $existing === null;

        return $this->layout(
            'form',
            [
                'id'        => $this->anchor($context, $itemId),
                'action'    => Route::_('index.php?option=com_mucronixreviews&task=review.save', false),
                'return'    => base64_encode($return),
                'context'   => $context,
                'itemId'    => $itemId,
                'isEdit'    => $existing !== null,
                'unshown'   => $this->unshown($existing),
                'isOpen'    => $kept !== null || $open,
                'anchorId'  => $open ? $this->takeFragment() : '',
                'showList'  => $showList,
                // A change that waits is what the author sees (since 1.3.0)
                'rating'    => (int) ($kept['rating'] ?? $existing->pending_rating ?? $existing->rating ?? 0),
                'text'      => (string) ($kept['text'] ?? ($existing !== null && $existing->pending_created !== null ? $existing->pending_text : $existing->text ?? '')),
                'textMode'  => $settings->textMode(),
                'textMin'   => $settings->textMin(),
                'textMax'   => $settings->textMax(),
            ]
        );
    }

    /**
     * Why the review of the author is not shown as the author sees it in the form.
     *
     * @param   object|null  $existing  The review of the author, from ReviewService::getUserReview()
     *
     * @return  string  pending, edit_pending (a change of the published review waits, since 1.3.0), hidden (rejected,
     *                  in the trash, spam), or empty
     *
     * @since   1.3.0
     */
    private function unshown(?object $existing): string
    {
        if ($existing === null) {
            return '';
        }

        if ($existing->state === ModerationRules::PUBLISHED) {
            return $existing->pending_created === null ? '' : 'edit_pending';
        }

        return $existing->state === ModerationRules::PENDING ? 'pending' : 'hidden';
    }

    /**
     * The text for a guest, with the links to the standard pages of Joomla.
     *
     * @param   string  $return  The address of the page
     *
     * @return  string
     *
     * @since   0.3.0
     */
    private function guestText(string $return): string
    {
        $link = static fn (string $url, string $key): string => '<a href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '">'
            . htmlspecialchars(Text::_($key), ENT_QUOTES, 'UTF-8') . '</a>';

        $login = $link(Route::_('index.php?option=com_users&view=login&return=' . urlencode(base64_encode($return)), false), 'COM_MUCRONIXREVIEWS_GUEST_LOGIN');

        if (!ComponentHelper::getParams('com_users')->get('allowUserRegistration')) {
            return Text::sprintf('COM_MUCRONIXREVIEWS_GUEST', $login);
        }

        return Text::sprintf(
            'COM_MUCRONIXREVIEWS_GUEST_OR_REGISTER',
            $login,
            $link(Route::_('index.php?option=com_users&view=registration', false), 'COM_MUCRONIXREVIEWS_GUEST_REGISTER')
        );
    }

    /**
     * Shows a notice.
     *
     * @param   string  $html  The text, with its links
     *
     * @return  string
     *
     * @since   0.3.0
     */
    private function notice(string $html, bool $open = false): string
    {
        return $this->layout('notice', ['html' => $html, 'anchorId' => $open ? $this->takeFragment() : '']);
    }

    /**
     * Whether the address of the page is a link to the form of this object (OPEN): the id in it is the one of the
     * object or of another with the same reviews (a version in another language, a child product)
     *
     * @param   string   $context  The type of the object
     * @param   integer  $itemId   The id of the object
     *
     * @return  boolean
     *
     * @since   1.3.0
     */
    private function linkedTo(string $context, int $itemId): bool
    {
        $linked = Factory::getApplication()->getInput()->getInt(self::OPEN, 0);

        return $linked > 0 && ($linked === $itemId || $this->contexts->canonical($context, $linked) === $this->contexts->canonical($context, $itemId));
    }

    /**
     * The id FRAGMENT, for the first form a link leads to; empty after it
     *
     * @return  string
     *
     * @since   1.3.0
     */
    private function takeFragment(): string
    {
        if ($this->opened) {
            return '';
        }

        $this->opened = true;

        return self::FRAGMENT;
    }

    /**
     * The address made a link to the form of the object: OPEN with its id, #FRAGMENT. The address to come back to is
     * the one of the object (for an article its own address), which the link may not be.
     *
     * @param   string   $url     The address
     * @param   integer  $itemId  The id of the object
     *
     * @return  string
     *
     * @since   1.3.0
     */
    private function withLink(string $url, int $itemId): string
    {
        $url = (string) preg_replace('~#.*$~s', '', $url);
        $url = (string) preg_replace('~([?&])' . self::OPEN . '=[^&]*&?~', '$1', $url);
        $url = rtrim($url, '?&');

        return $url . (str_contains($url, '?') ? '&' : '?') . self::OPEN . '=' . $itemId . '#' . self::FRAGMENT;
    }

    /**
     * Takes what was typed in a form that was refused without JavaScript. It is shown once.
     *
     * @param   string   $context  The type of the object
     * @param   integer  $itemId   The id of the object
     *
     * @return  array|null
     *
     * @since   0.3.0
     */
    private function takeKept(string $context, int $itemId): ?array
    {
        $app  = Factory::getApplication();
        $key  = 'com_mucronixreviews.form.' . $context . '.' . $itemId;
        $kept = $app->getUserState($key);

        if (!\is_array($kept)) {
            return null;
        }

        $app->setUserState($key, null);

        return $kept;
    }

    /**
     * Loads the language and the assets.
     *
     * @return  void
     *
     * @since   0.3.0
     */
    private function prepare(): void
    {
        $app = Factory::getApplication();

        $app->getLanguage()->load('com_mucronixreviews', JPATH_SITE);

        $document = $app->getDocument();

        if ($document instanceof HtmlDocument) {
            $assets = $document->getWebAssetManager();

            $assets->getRegistry()->addExtensionRegistryFile('com_mucronixreviews');
            $assets->useStyle('com_mucronixreviews.reviews')->useScript('com_mucronixreviews.reviews');
        }
    }

    /**
     * Returns the classes for the buttons, the fields and the messages: those of UIkit on a template of YOOtheme Pro,
     * unless the options say the own look only.
     *
     * @return  string[]  kit, button, submit, textarea, notice, success, error; empty for the own look
     *
     * @since   0.5.0
     */
    public function ui(): array
    {
        if ($this->ui !== null) {
            return $this->ui;
        }

        $this->ui = array_fill_keys(array_keys(self::UIKIT), '');

        if ($this->reviews->getSettings()->controlStyle() === 'auto') {
            $app      = Factory::getApplication();
            $template = $app->isClient('site') ? $app->getTemplate(true) : null;

            if (\is_object($template) && ($template->template === 'yootheme' || ($template->parent ?? '') === 'yootheme')) {
                $this->ui = self::UIKIT;
            }
        }

        return $this->ui;
    }

    /**
     * Renders a layout of the component, or the one a template has instead of it.
     *
     * @param   string  $name  The name
     * @param   array   $data  The data
     *
     * @return  string
     *
     * @since   0.3.0
     */
    private function layout(string $name, array $data): string
    {
        return (new FileLayout($name, null, ['component' => 'com_mucronixreviews', 'client' => 'site']))->render($data + ['ui' => $this->ui()]);
    }
}
