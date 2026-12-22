<?php

/**
 * @package     Mucronix Reviews
 * @subpackage  com_mucronixreviews
 *
 * @copyright   (C) 2026 Mucronix
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Mucronix\Component\MucronixReviews\Administrator\Service;

use Joomla\CMS\Log\Log;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * The log of the emails to the moderators that did not go out: administrator/logs/com_mucronixreviews.php, one line
 * each with the time, the reason and the number of the review. Never the text of a review, an address or a name.
 *
 * @since  1.3.0
 */
final class MailLog
{
    /**
     * The category: its own, so that no other message of the component comes into the file
     *
     * @var    string
     * @since  1.3.0
     */
    public const CATEGORY = 'com_mucronixreviews.mail';

    /**
     * The file in the folder of the logs of Joomla
     *
     * @var    string
     * @since  1.3.0
     */
    public const FILE = 'com_mucronixreviews.php';

    /**
     * The longest reason written
     *
     * @var    integer
     * @since  1.3.0
     */
    public const MAX = 300;

    /**
     * Writes that an email about a review did not go out. A failure of the log itself is no failure of the review.
     *
     * @param   integer   $reviewId  The review
     * @param   string    $reason    Why
     * @param   integer   $priority  Log::ERROR or Log::WARNING
     * @param   string[]  $private   What must not be written: the text, the names, the addresses known to the caller
     *
     * @return  void
     *
     * @since   1.3.0
     */
    public static function failure(int $reviewId, string $reason, int $priority = Log::ERROR, array $private = []): void
    {
        try {
            // The same options give the same logger: registering it again changes nothing
            Log::addLogger(['text_file' => self::FILE, 'text_entry_format' => '{DATETIME} {PRIORITY} {MESSAGE}'], Log::ALL, [self::CATEGORY]);
            Log::add('review ' . $reviewId . ': ' . self::clean($reason, $private), $priority, self::CATEGORY);
        } catch (\Throwable) {
            return;
        }
    }

    /**
     * A reason fit for the log: the private strings and anything like an address cut out, one line, not too long.
     *
     * @param   string    $reason   The reason, the message of an exception maybe
     * @param   string[]  $private  What must not be written
     *
     * @return  string
     *
     * @since   1.3.0
     */
    public static function clean(string $reason, array $private = []): string
    {
        // The longest first: a name inside an address goes with the address. Shorter than three letters is no
        // name to look for: it would cut letters of the message
        $private = array_filter(array_map('strval', $private), fn (string $value): bool => mb_strlen(trim($value)) >= 3);
        usort($private, fn (string $a, string $b): int => mb_strlen($b) <=> mb_strlen($a));

        foreach ($private as $value) {
            // Whatever the case, Cyrillic letters as well
            $reason = (string) preg_replace('~' . preg_quote(trim($value), '~') . '~iu', '[cut]', $reason);
        }

        $reason = (string) preg_replace('~[^\s<>"\'()\[\],;:]+@[^\s<>"\'()\[\],;:]+~u', '[address]', $reason);
        $reason = trim((string) preg_replace('~\s+~u', ' ', $reason));

        return mb_strlen($reason) > self::MAX ? mb_substr($reason, 0, self::MAX - 1) . '…' : $reason;
    }
}
