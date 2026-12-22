<?php

/**
 * Runs drive.php once for every mutation, each has to turn a check red. The result, one line each, names the check.
 *
 * Usage: php mutants.php <folder of the stand> [<names>]
 *        php mutants.php <folder of a stand with YOOtheme Pro> --yootheme [<names>]: those of yootheme.php
 *        A folder that is not there, an unknown key or name, a word twice: nothing runs (exit 2).
 */

// Required by another script, or included: nothing runs
if (strcasecmp((string) realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')), (string) realpath(__FILE__)) !== 0) {
    fwrite(STDERR, "mutants.php runs only as a command of its own: nothing was run.\n");

    return;
}

if (!is_dir((string) ($argv[1] ?? ''))) {
    fwrite(STDERR, 'Not taken: ' . ($argv[1] ?? 'no folder of the stand') . ". Nothing was run.\nUsage: php mutants.php <folder of the stand> [--yootheme] [<names>]\n");
    exit(2);
}

$all = array_keys(require __DIR__ . (in_array('--yootheme', $argv, true) ? '/mutations-yootheme.php' : '/mutations.php'));

// An unknown key or mutation, a word given twice: nothing runs (exit 2)
$given = array_slice($argv, 2);
$wrong = array_merge(array_diff(array_diff($given, ['--yootheme']), $all), array_keys(array_filter(array_count_values($given), fn ($n) => $n > 1)));

if ($wrong) {
    fwrite(STDERR, 'Not taken: ' . implode(' ', array_unique($wrong)) . ". Nothing was run.\nUsage: php mutants.php <folder of the stand> [--yootheme] [<names>]\n");
    exit(2);
}

require __DIR__ . '/own.inc.php';
standOwnsDatabase(rtrim($argv[1] ?? exit((print "the folder of the stand\n") + 1), '/\\'));

$yootheme = in_array('--yootheme', $argv, true);
$list     = __DIR__ . ($yootheme ? '/mutations-yootheme.php' : '/mutations.php');
$names    = array_values(array_diff(array_slice($argv, 2), ['--yootheme'])) ?: array_keys(require $list);
$survived = [];
$all      = array_keys(require $list);

foreach ($names as $name) {
    putenv("MUTATE=$name");

    if ($yootheme) {
        $out   = (string) shell_exec('"' . PHP_BINARY . '" "' . __DIR__ . '/yootheme.php" "' . $argv[1] . '" 2>&1');
        $first = preg_match('~^FAIL  (.*)$~m', $out, $m) ? 'caught: ' . $m[1] : 'SURVIVED: ' . trim(substr($out, -200));

        if (!str_starts_with($first, 'caught')) {
            $survived[] = $name;
        }

        echo str_pad($name, 20), $first, "\n";

        continue;
    }

    // The checks of one stage are quicker. What they let through gets the whole run
    $place = array_search($name, $all, true);
    $stage = str_starts_with($name, 'edit-') ? '11' : (str_starts_with($name, 'maillog-') ? '12' : (str_starts_with($name, 'mod-') ? '13' : (str_starts_with($name, 'pend-') || str_starts_with($name, 'two-') ? '14' : null)));
    $stage ??= str_starts_with($name, 'downgrade-') ? '7' : (str_starts_with($name, 'h12-') || str_starts_with($name, 'move-') || str_starts_with($name, 'rmark-') ? '8' : (str_starts_with($name, 'edition-') ? '10' : (str_starts_with($name, 'link-') ? '15' : null)));
    $stage ??= (str_starts_with($name, 'stop-rule') || str_starts_with($name, 'stop-options')) ? '' : (str_starts_with($name, 'stop-') ? '6' : null);
    $stage ??= str_starts_with($name, 'mail-') ? '5' : (str_starts_with($name, 'uninstall') || $place < array_search('list-escape-title', $all, true) ? '' : ($place < array_search('avail-state', $all, true) ? '2' : '3'));

    foreach (array_unique([$stage, '']) as $only) {
        putenv("ONLY=$only");
        $out = (string) shell_exec('"' . PHP_BINARY . '" "' . __DIR__ . '/drive.php" "' . $argv[1] . '" 2>&1');

        if (str_contains($out, 'FAIL  ')) {
            break;
        }
    }

    $first = preg_match('~^FAIL  (.*)$~m', $out, $m) ? 'caught: ' . $m[1] : 'SURVIVED: ' . trim(substr($out, -200));

    if (!str_starts_with($first, 'caught')) {
        $survived[] = $name;
    }

    echo str_pad($name, 20), $first, "\n";
}

echo count($names) - count($survived), ' of ', count($names), " caught\n";
exit($survived ? 1 : 0);
