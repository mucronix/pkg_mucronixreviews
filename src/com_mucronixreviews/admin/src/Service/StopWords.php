<?php

/**
 * @package     Mucronix Reviews
 * @subpackage  com_mucronixreviews
 *
 * @copyright   (C) 2026 Mucronix
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Mucronix\Component\MucronixReviews\Administrator\Service;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Finds stop words in plain text. An entry of a list is no regular expression: "word" is a whole word, "word*" a word
 * that begins so, "*word" one that ends so, "*word*" any word that holds it. A word of the text that an exception
 * matches is not compared with the stop words; the other words of the text still are.
 *
 * @since  1.1.0
 */
final class StopWords
{
    /**
     * The most entries of a list
     *
     * @var    integer
     * @since  1.1.0
     */
    public const MAX = 1000;

    /**
     * What a word is made of: letters with their marks, digits and the apostrophe.
     *
     * @var    string
     * @since  1.1.0
     */
    private const WORD = '[\p{L}\p{M}\p{N}\']';

    /**
     * The entries of a list as they are written: separated by lines or commas, without the spaces at their ends and
     * without the empty ones.
     *
     * @param   string  $list  The list
     *
     * @return  string[]
     *
     * @since   1.1.0
     */
    public static function entries(string $list): array
    {
        $entries = [];

        foreach (preg_split('~[\r\n,]+~u', $list) ?: [] as $entry) {
            $entry = preg_replace('~^[\s\x{A0}\x{FEFF}]+|[\s\x{A0}\x{FEFF}]+$~u', '', $entry) ?? '';

            if ($entry !== '') {
                $entries[] = $entry;
            }
        }

        return $entries;
    }

    /**
     * Whether an entry can be used: letters, digits and the apostrophe, at least two letters or digits, with * only
     * at the start or the end. A hyphen, a space or a dot splits words: such an entry would never match.
     *
     * @param   string  $entry  The entry as it is written
     *
     * @return  boolean
     *
     * @since   1.1.0
     */
    public static function isValid(string $entry): bool
    {
        $entry = self::normalize($entry);

        return preg_match('~^\*?' . self::WORD . '+\*?$~u', $entry) === 1
            && preg_match_all('~[\p{L}\p{N}]~u', $entry) >= 2;
    }

    /**
     * The entries of a list that can be used, as they are compared: each once, the first ones up to the most.
     *
     * @param   string  $list  The list
     *
     * @return  string[]
     *
     * @since   1.1.0
     */
    public static function compile(string $list): array
    {
        $compiled = [];

        foreach (self::entries($list) as $entry) {
            if (\count($compiled) >= self::MAX) {
                break;
            }

            if (self::isValid($entry)) {
                $entry            = self::normalize($entry);
                $compiled[$entry] = $entry;
            }
        }

        return array_values($compiled);
    }

    /**
     * Whether the text holds a stop word.
     *
     * @param   string    $text        The text
     * @param   string[]  $stops       The stop words, from compile()
     * @param   string[]  $exceptions  The exceptions, from compile()
     *
     * @return  boolean
     *
     * @since   1.1.0
     */
    public static function contains(string $text, array $stops, array $exceptions = []): bool
    {
        if (!$stops) {
            return false;
        }

        $stops      = self::split($stops);
        $exceptions = self::split($exceptions);

        preg_match_all('~' . self::WORD . '+~u', self::normalize($text), $found);

        foreach (array_unique($found[0] ?? []) as $word) {
            $word = trim($word, "'");

            if ($word === '' || self::matches($word, $exceptions)) {
                continue;
            }

            if (self::matches($word, $stops)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Text as it is compared: one form of each letter, lower case, ё as е, one apostrophe. The ends of an entry lose
     * their apostrophes, as the words of a text do.
     *
     * @param   string  $text  The text
     *
     * @return  string
     *
     * @since   1.1.0
     */
    private static function normalize(string $text): string
    {
        if (class_exists(\Normalizer::class)) {
            $text = \Normalizer::normalize($text, \Normalizer::FORM_C) ?: $text;
        }

        $text = str_replace(['ё', "\u{2019}", "\u{02BC}"], ['е', "'", "'"], mb_strtolower($text, 'UTF-8'));

        // An entry: the apostrophes at its ends, inside the asterisks, go
        return preg_replace('~^(\*?)\'+|\'+(\*?)$~u', '$1$2', $text) ?? $text;
    }

    /**
     * The entries by how they match: whole words as keys, the others by the part they hold.
     *
     * @param   string[]  $entries  The entries
     *
     * @return  array{whole: array<string, true>, start: string[], end: string[], inside: string[]}
     *
     * @since   1.1.0
     */
    private static function split(array $entries): array
    {
        $split = ['whole' => [], 'start' => [], 'end' => [], 'inside' => []];

        foreach ($entries as $entry) {
            $start = str_starts_with($entry, '*');
            $end   = str_ends_with($entry, '*');
            $part  = trim($entry, '*');

            match (true) {
                $start && $end => $split['inside'][] = $part,
                $start         => $split['end'][]    = $part,
                $end           => $split['start'][]  = $part,
                default        => $split['whole'][$part] = true,
            };
        }

        return $split;
    }

    /**
     * Whether an entry matches the word.
     *
     * @param   string  $word     The word of the text
     * @param   array   $entries  The entries, from split()
     *
     * @return  boolean
     *
     * @since   1.1.0
     */
    private static function matches(string $word, array $entries): bool
    {
        if (isset($entries['whole'][$word])) {
            return true;
        }

        foreach ($entries['start'] as $part) {
            if (str_starts_with($word, $part)) {
                return true;
            }
        }

        foreach ($entries['end'] as $part) {
            if (str_ends_with($word, $part)) {
                return true;
            }
        }

        foreach ($entries['inside'] as $part) {
            if (str_contains($word, $part)) {
                return true;
            }
        }

        return false;
    }
}
