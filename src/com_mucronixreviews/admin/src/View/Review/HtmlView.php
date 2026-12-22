<?php

/**
 * @package     Mucronix Reviews
 * @subpackage  com_mucronixreviews
 *
 * @copyright   (C) 2026 Mucronix
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Mucronix\Component\MucronixReviews\Administrator\View\Review;

use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Joomla\CMS\User\UserFactoryInterface;
use Mucronix\Component\MucronixReviews\Administrator\Model\ReviewModel;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * The form of a review.
 *
 * @since  0.2.0
 */
class HtmlView extends BaseHtmlView
{
    /**
     * The form
     *
     * @var    Form
     * @since  0.2.0
     */
    protected $form;

    /**
     * The review
     *
     * @var    object
     * @since  0.2.0
     */
    protected $item;

    /**
     * What is reviewed
     *
     * @var    object
     * @since  0.2.0
     */
    protected $object;

    /**
     * The present username of the author. Null if the account is deleted.
     *
     * @var    string|null
     * @since  0.2.0
     */
    protected $account;

    /**
     * The name of the author of a review without an account: as a plugin signs it, or the username kept
     *
     * @var    string
     * @since  1.3.0
     */
    protected $author = '';

    /**
     * Whether a plugin has signed the review without an account: then it is not shown as a deleted account
     *
     * @var    boolean
     * @since  1.3.0
     */
    protected $named = false;

    /**
     * Whether the user may change the state, and so decide a change that waits
     *
     * @var    boolean
     * @since  1.3.0
     */
    protected $canState = false;

    /**
     * Shows the page.
     *
     * @param   string  $tpl  The name of the template file to parse
     *
     * @return  void
     *
     * @throws  \Exception  If there is no such review
     *
     * @since   0.2.0
     */
    public function display($tpl = null): void
    {
        /** @var ReviewModel $model */
        $model = $this->getModel();

        // Not with exceptions yet: the one for a missing record is a 500
        $this->item = $model->getItem();

        if (!$this->item || !$this->item->id) {
            throw new \Exception(Text::_('COM_MUCRONIXREVIEWS_ERROR_NOT_FOUND'), 404);
        }

        $model->setUseExceptions(true);

        $component    = Factory::getApplication()->bootComponent('com_mucronixreviews');
        $this->form   = $model->getForm();
        $this->object = $component->getContextRegistry()->describe($this->item->context, (int) $this->item->item_id);

        $user          = $this->item->user_id ? Factory::getContainer()->get(UserFactoryInterface::class)->loadUserById((int) $this->item->user_id) : null;
        $this->account = $user && $user->id ? $user->username : null;
        $this->author  = (string) $this->item->username;

        // A review without an account goes as a plugin signs it, or as a deleted account, as in the list (since 1.3.0)
        if (!$this->item->user_id) {
            $review = (object) [
                'id'       => (int) $this->item->id,
                'context'  => (string) $this->item->context,
                'item_id'  => (int) $this->item->item_id,
                'user_id'  => null,
                'username' => $this->author,
                'author'   => $this->author,
            ];

            $this->named  = (bool) $component->getReviewService()->nameAuthors([$review]);
            $this->author = (string) $review->author;
        }

        $this->canState = Factory::getApplication()->getIdentity()->authorise('core.edit.state', 'com_mucronixreviews');

        Factory::getApplication()->getInput()->set('hidemainmenu', true);

        ToolbarHelper::title(Text::_('COM_MUCRONIXREVIEWS_REVIEW_TITLE'), 'star');

        $toolbar = $this->getDocument()->getToolbar();

        $toolbar->apply('review.apply');
        $toolbar->save('review.save');
        $toolbar->cancel('review.cancel', 'JTOOLBAR_CLOSE');

        $this->form->addControlField('task');

        parent::display($tpl);
    }
}
