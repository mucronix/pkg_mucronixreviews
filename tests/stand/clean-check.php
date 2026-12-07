<?php

/**
 * A clean installation and uninstallation, against a snapshot of the site taken before: install, uninstall keeping the
 * data, install over it, uninstall deleting it. The files and the tables have to come back to the snapshot. On a clean
 * stand (stand.sh setup), nothing of the package installed. Not part of the package.
 *
 * Usage: php clean-check.php <folder of the stand> [<package .zip>]   (default: the package of build/)
 *        BREAK=file|table leaves a file or a table behind after the installation: the snapshot checks must turn red
 */

$dir  = rtrim($argv[1] ?? exit("the folder of the stand\n"), '/\\');
$zip  = $argv[2] ?? glob(__DIR__ . '/../../build/pkg_mucronixreviews-lite-*.zip')[0] ?? exit("no package in build/\n");
$site = "$dir/site";
$db = new mysqli('127.0.0.1', 'stand', 'stand-only-pass-1', 'stand', 33998);
$failed = $passed = 0;
function check(string $n, $e, $a): void { global $failed, $passed; if ($e === $a) { $passed++; echo "ok    $n\n"; return; } $failed++; echo "FAIL  $n\n  expected: " . json_encode($e) . "\n  actual:   " . substr(json_encode($a), 0, 600) . "\n"; }
function rows(string $q): array { global $db; return $db->query(str_replace('#__', 'st_', $q))->fetch_all(MYSQLI_ASSOC); }
function one(string $q) { return array_values(rows($q)[0] ?? [null])[0]; }
function cli(string $c): string { global $site; return (string) shell_exec('"' . PHP_BINARY . '" "' . $site . '/cli/joomla.php" ' . $c . ' 2>&1'); }
function install(): string { global $zip; return cli('extension:install --path="' . realpath($zip) . '" --no-interaction'); }
function remove(): string { global $site; $id = one("SELECT extension_id FROM #__extensions WHERE element = 'pkg_mucronixreviews'"); return (string) shell_exec('echo yes| "' . PHP_BINARY . '" "' . $site . '/cli/joomla.php" extension:remove ' . $id . ' 2>&1'); }
function files(): array {
    global $site; $skip = '~^(tmp|cache|administrator/cache|administrator/logs)(/|$)~'; $out = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($site, FilesystemIterator::SKIP_DOTS)) as $f) {
        $rel = str_replace('\\', '/', substr($f->getPathname(), strlen($site) + 1));
        if (!preg_match($skip, $rel)) $out[$rel] = md5_file($f->getPathname());
    }
    ksort($out); return $out;
}
function diff(array $a, array $b): array { return ['extra' => array_keys(array_diff_key($b, $a)), 'missing' => array_keys(array_diff_key($a, $b)), 'changed' => array_keys(array_diff_assoc(array_intersect_key($b, $a), $a))]; }
function tables(): array { return array_column(rows("SHOW TABLES"), array_key_first(rows("SHOW TABLES")[0])); }
function ours(): array { return [
    'extensions' => (int) one("SELECT COUNT(*) FROM #__extensions WHERE element LIKE '%mucronixreviews%'"),
    'menu' => (int) one("SELECT COUNT(*) FROM #__menu WHERE link LIKE '%mucronixreviews%'"),
    'assets' => (int) one("SELECT COUNT(*) FROM #__assets WHERE name LIKE '%mucronixreviews%'"),
    'mail' => (int) one("SELECT COUNT(*) FROM #__mail_templates WHERE extension = 'com_mucronixreviews'"),
    'update_sites' => (int) one("SELECT COUNT(*) FROM #__update_sites WHERE location LIKE '%mucronixreviews%'"),
    'orphan_links' => (int) one("SELECT COUNT(*) FROM #__update_sites_extensions ue LEFT JOIN #__extensions e USING (extension_id) WHERE e.extension_id IS NULL"),
    'orphan_schemas' => (int) one("SELECT COUNT(*) FROM #__schemas s LEFT JOIN #__extensions e USING (extension_id) WHERE e.extension_id IS NULL"),
]; }
function home(): int { $c = curl_init('http://127.0.0.1:8097/index.php'); curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60]); curl_exec($c); return (int) curl_getinfo($c, CURLINFO_HTTP_CODE); }
function quiet(string $out): bool { return !preg_match('~\b(Warning|Notice|Deprecated|Fatal error)\b[: ]~', $out); }
$version = preg_replace('~^.*-([0-9.]+)\.zip$~', '$1', $zip);
$errlog = "$dir/php-errors.log";
@file_put_contents($errlog, '');

$files0 = files(); $tables0 = tables(); $ours0 = ours();
echo 'snapshot: ' . count($files0) . ' files, ' . count($tables0) . " tables\n";
check('before: nothing of the package', array_fill_keys(array_keys($ours0), 0), $ours0);

// install
$out = install();
check('install: ok, no PHP message', [true, true], [str_contains($out, '[OK]'), quiet($out)]);
check('install: the version of the package and its parts', [$version, $version, $version, $version], array_map(fn ($r) => json_decode($r['manifest_cache'])->version, rows("SELECT manifest_cache FROM #__extensions WHERE element IN ('pkg_mucronixreviews', 'com_mucronixreviews', 'mucronixreviews') ORDER BY type, folder")));
check('install: both plugins enabled', ['1', '1'], array_column(rows("SELECT enabled FROM #__extensions WHERE element = 'mucronixreviews' AND type = 'plugin'"), 'enabled'));
check('install: two tables, schema 1.2.0', [2, '1.2.0'], [count(array_diff(tables(), $tables0)), one("SELECT s.version_id FROM #__schemas s JOIN #__extensions e USING (extension_id) WHERE e.element = 'com_mucronixreviews'")]);
check('install: one update site, the one of GitHub', ['https://raw.githubusercontent.com/mucronix/pkg_mucronixreviews/main/update/pkg_mucronixreviews.xml'], array_column(rows("SELECT location FROM #__update_sites WHERE location LIKE '%mucronixreviews%'"), 'location'));
check('install: the site works', 200, home());
if (getenv('BREAK') === 'file') { file_put_contents("$site/media/leftover.txt", 'x'); }
if (getenv('BREAK') === 'table') { $db->query('CREATE TABLE st_leftover (id INT)'); }

// data, keep it
$db->query("INSERT INTO st_mucronixreviews_reviews (context, item_id, user_id, username, rating, text, state, created) VALUES ('com_test.item', 1, 1, 'kept', 4, 'Kept text', 1, '2026-12-03')");
$db->query("UPDATE st_extensions SET params = '{\"keep_data\":\"1\"}' WHERE element = 'com_mucronixreviews'");
$data = rows('SELECT * FROM #__mucronixreviews_reviews');
$out = remove();
check('uninstall, keep: no PHP message, nothing of the package left but the tables', [true, array_fill_keys(array_keys($ours0), 0)], [quiet($out), ours()]);
check('uninstall, keep: the files as before the installation', ['extra' => [], 'missing' => [], 'changed' => []], diff($files0, files()));
check('uninstall, keep: only the two tables stay', ['st_mucronixreviews_reviews', 'st_mucronixreviews_stats'], array_values(array_diff(tables(), $tables0)));
check('uninstall, keep: the data', $data, rows('SELECT * FROM #__mucronixreviews_reviews'));
check('uninstall, keep: the site works', 200, home());

// install over the kept data
$out = install();
check('install over: ok, no PHP message', [true, true], [str_contains($out, '[OK]'), quiet($out)]);
check('install over: the data', $data, rows('SELECT * FROM #__mucronixreviews_reviews'));
check('install over: schema 1.2.0, plugins enabled', ['1.2.0', ['1', '1']], [one("SELECT s.version_id FROM #__schemas s JOIN #__extensions e USING (extension_id) WHERE e.element = 'com_mucronixreviews'"), array_column(rows("SELECT enabled FROM #__extensions WHERE element = 'mucronixreviews' AND type = 'plugin'"), 'enabled')]);
check('install over: one update site, the templates of the emails, the menu', [1, 2, 4], [ours()['update_sites'], ours()['mail'], ours()['menu']]);
check('install over: the site works', 200, home());

// uninstall, delete
$db->query("UPDATE st_extensions SET params = '{\"keep_data\":\"0\"}' WHERE element = 'com_mucronixreviews'");
$out = remove();
check('uninstall, delete: no PHP message, nothing of the package', [true, array_fill_keys(array_keys($ours0), 0)], [quiet($out), ours()]);
check('uninstall, delete: the files as before the installation', ['extra' => [], 'missing' => [], 'changed' => []], diff($files0, files()));
check('uninstall, delete: the tables as before the installation', $tables0, tables());
check('uninstall, delete: the site works', 200, home());
check('no PHP message in the log of the web server', [], array_values(array_filter(explode("\n", (string) @file_get_contents($errlog)), fn ($l) => preg_match('~PHP (Warning|Notice|Deprecated|Fatal)~', $l))));

echo $failed ? "$failed failed, $passed passed\n" : "all $passed passed\n";
