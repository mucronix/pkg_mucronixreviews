<?php

/**
 * @package     Mucronix Reviews
 * @subpackage  com_mucronixreviews
 *
 * @copyright   (C) 2026 Mucronix
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

\defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;

/** @var \Mucronix\Component\MucronixReviews\Administrator\View\Review\HtmlView $this */

$this->getDocument()->getWebAssetManager()
    ->useScript('keepalive')
    ->useScript('form.validate');
?>
<form action="<?php echo Route::_('index.php?option=com_mucronixreviews&layout=edit&id=' . (int) $this->item->id); ?>" method="post" name="adminForm" id="review-form" class="form-validate" aria-label="<?php echo Text::_('COM_MUCRONIXREVIEWS_REVIEW_TITLE', true); ?>">
    <div class="row main-card p-3">
        <div class="col-lg-8">
            <?php if (!empty($this->item->pending_created)) : ?>
                <div class="alert alert-info mxr-edit-note">
                    <?php echo Text::sprintf('COM_MUCRONIXREVIEWS_REVIEW_EDIT_WAITS_NOTE', HTMLHelper::_('date', $this->item->pending_created, Text::_('DATE_FORMAT_LC5'))); ?>
                    <?php if (!$this->canState) : ?>
                        <p class="mb-0 mt-2 mxr-edit-readonly"><?php echo Text::_('COM_MUCRONIXREVIEWS_REVIEW_EDIT_READONLY'); ?></p>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            <?php echo $this->form->renderFieldset('review'); ?>
            <?php if (!empty($this->item->pending_created)) : ?>
                <section class="card mt-3 mxr-published-version" aria-labelledby="mxr-published-version">
                    <div class="card-body">
                        <h2 class="h5" id="mxr-published-version"><?php echo Text::_('COM_MUCRONIXREVIEWS_REVIEW_PUBLISHED_VERSION'); ?></h2>
                        <p class="mb-1">
                            <span aria-hidden="true"><?php echo str_repeat('★', (int) $this->item->rating) . str_repeat('☆', 5 - (int) $this->item->rating); ?></span>
                            <span class="visually-hidden"><?php echo Text::sprintf('COM_MUCRONIXREVIEWS_N_OF_FIVE', (int) $this->item->rating); ?></span>
                        </p>
                        <?php if ((string) $this->item->text !== '') : ?>
                            <p class="text-break mb-1 mxr-published-text"><?php echo nl2br($this->escape($this->item->text), false); ?></p>
                        <?php else : ?>
                            <p class="text-muted mb-1 mxr-published-text"><?php echo Text::_('COM_MUCRONIXREVIEWS_STARS_ONLY'); ?></p>
                        <?php endif; ?>
                        <?php if (!empty($this->item->moderator_modified)) : ?>
                            <p class="small text-muted mb-0 mxr-published-moderated"><?php echo Text::_('COM_MUCRONIXREVIEWS_CHANGED_BY_MODERATOR'); ?>: <?php echo HTMLHelper::_('date', $this->item->moderator_modified, Text::_('DATE_FORMAT_LC5')); ?></p>
                        <?php endif; ?>
                    </div>
                </section>
            <?php endif; ?>
        </div>
        <div class="col-lg-4">
            <dl>
                <dt><?php echo Text::_('COM_MUCRONIXREVIEWS_HEADING_OBJECT'); ?></dt>
                <dd class="text-break">
                    <?php if ($this->object->url !== '') : ?>
                        <a href="<?php echo $this->escape($this->object->url); ?>" target="_blank" rel="noopener"><?php echo $this->escape($this->object->title); ?><span class="visually-hidden"> <?php echo Text::_('JGLOBAL_OPENS_IN_A_NEW_WINDOW'); ?></span></a>
                    <?php else : ?>
                        <?php echo $this->escape($this->object->title); ?>
                    <?php endif; ?>
                    <div class="small"><?php echo $this->escape($this->object->type); ?></div>
                </dd>
                <dt><?php echo Text::_('JAUTHOR'); ?></dt>
                <dd class="text-break">
                    <?php echo $this->escape($this->account ?? $this->author); ?>
                    <?php if ($this->account === null && !$this->named) : ?>
                        <span class="text-muted">(<?php echo Text::_('COM_MUCRONIXREVIEWS_ACCOUNT_DELETED'); ?>)</span>
                    <?php endif; ?>
                </dd>
                <dt><?php echo Text::_('COM_MUCRONIXREVIEWS_CREATED'); ?></dt>
                <dd><?php echo HTMLHelper::_('date', $this->item->created, Text::_('DATE_FORMAT_LC5')); ?></dd>
                <?php if ($this->item->modified) : ?>
                    <dt><?php echo Text::_('COM_MUCRONIXREVIEWS_CHANGED_BY_AUTHOR'); ?></dt>
                    <dd><?php echo HTMLHelper::_('date', $this->item->modified, Text::_('DATE_FORMAT_LC5')); ?></dd>
                <?php endif; ?>
                <?php if (!empty($this->item->moderator_modified)) : ?>
                    <dt><?php echo Text::_('COM_MUCRONIXREVIEWS_CHANGED_BY_MODERATOR'); ?></dt>
                    <dd><?php echo HTMLHelper::_('date', $this->item->moderator_modified, Text::_('DATE_FORMAT_LC5')); ?></dd>
                <?php endif; ?>
                <dt><?php echo Text::_('JGRID_HEADING_ID'); ?></dt>
                <dd><?php echo (int) $this->item->id; ?></dd>
            </dl>
        </div>
    </div>
    <?php echo $this->form->renderControlFields(); ?>
</form>
