<?php

/**
 * @package     Mucronix Reviews
 * @subpackage  com_mucronixreviews
 *
 * @copyright   (C) 2026 Mucronix
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;

/**
 * A review of the list.
 *
 * @var  object  $review  author and text are plain text
 * @var  string  $stars   The stars
 * @var  string  $date    The date. Empty if it is not shown.
 * @var  string  $time    The date for machines
 * @var  string  $moderated    When a moderator changed the text, in the format of the date. Empty if not (since 1.2.0)
 * @var  string  $moderatedAt  The same for machines (since 1.2.0)
 * @var  string  $afterAuthor  What plugins put after the author and the date: HTML (since 1.2.0)
 * @var  string  $afterText    What plugins put under the text: HTML (since 1.2.0)
 *
 * The new ones at the start of their lines: when they are empty they add nothing, not even a line
 */
extract($displayData);
$moderated   ??= '';
$moderatedAt ??= '';
$afterAuthor ??= '';
$afterText   ??= '';
?>
<li class="mxr-review">
    <div class="mxr-review__head">
        <span class="mxr-review__author"><?php echo $this->escape($review->author); ?></span>
        <?php echo $stars; ?>
        <?php if ($date !== '') : ?>
            <time class="mxr-review__date" datetime="<?php echo $this->escape($time); ?>"><?php echo $this->escape($date); ?></time>
        <?php endif; ?>
<?php echo $afterAuthor; ?>
    </div>
    <?php if ((string) $review->text !== '') : ?>
        <p class="mxr-review__text"><?php echo nl2br($this->escape($review->text), false); ?></p>
    <?php endif; ?>
<?php if ($moderated !== '') : ?>
    <p class="mxr-review__moderated"><?php echo $this->escape(Text::_('COM_MUCRONIXREVIEWS_MODERATOR_MODIFIED')); ?> <time datetime="<?php echo $this->escape($moderatedAt); ?>"><?php echo $this->escape($moderated); ?></time></p>
<?php endif; ?>
<?php echo $afterText; ?>
</li>
