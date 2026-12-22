<?php

/**
 * An older version over a newer one is refused (since 1.1.0). Included by drive.php, or alone with ONLY=7.
 *
 * The archive of the package plays the older version; a copy of it with the next number plays the newer one. The newer
 * copy says its refusal in other words: the message has to come from the archive being installed. The mutations
 * "downgrade-..." break the installer script of the older archive, not the installed copy.
 */

$readVersion = fn (string $xml): string => preg_match('~<version>([^<]+)</version>~', $xml, $m) ? $m[1] : '';

$outer   = new ZipArchive();
$outer->open($package);
$current = $readVersion((string) $outer->getFromName('pkg_mucronixreviews.xml'));
$outer->close();
$parts   = explode('.', $current);
$newer   = $parts[0] . '.' . $parts[1] . '.' . ((int) $parts[2] + 1);
$heard   = 'INSTALLED STRINGS SAY THIS';

/** A copy of the package with another number in all its manifests, and with changes of its files */
$copyAs = function (string $to, string $version, array $changes = []) use ($package, $stand): string {
    copy($package, $to);
    $outer = new ZipArchive();
    $outer->open($to);
    $outer->addFromString('pkg_mucronixreviews.xml', preg_replace('~<version>[^<]+<~', "<version>$version<", $outer->getFromName('pkg_mucronixreviews.xml'), 1));

    foreach (['com_mucronixreviews', 'plg_content_mucronixreviews', 'plg_system_mucronixreviews'] as $name) {
        $inner = "$stand/$name-copy.zip";
        file_put_contents($inner, $outer->getFromName("packages/$name.zip"));
        $part = new ZipArchive();
        $part->open($inner);
        $part->addFromString('mucronixreviews.xml', preg_replace('~<version>[^<]+<~', "<version>$version<", $part->getFromName('mucronixreviews.xml'), 1));
        $part->close();
        $outer->addFile($inner, "packages/$name.zip");
    }

    foreach ($changes as $file => [$from, $with]) {
        $code = (string) $outer->getFromName($file);

        if (substr_count($code, $from) !== 1) {
            exit((print "the change of $file does not apply\n") + 1);
        }

        $outer->addFromString($file, str_replace($from, $with, $code));
    }

    $outer->close();

    return $to;
};

// The installed copy says its refusal in other words
$newerZip = $copyAs("$stand/pkg_mucronixreviews-$newer-stand.zip", $newer, array_combine(
    array_map(fn ($tag) => "language/$tag/pkg_mucronixreviews.sys.ini", ['en-GB', 'ru-RU', 'uk-UA']),
    array_map(fn ($tag) => ['PKG_MUCRONIXREVIEWS_ERROR_DOWNGRADE="', "PKG_MUCRONIXREVIEWS_ERROR_DOWNGRADE=\"$heard "], ['en-GB', 'ru-RU', 'uk-UA'])
));

// The older one: the archive itself, or with the installer script broken on purpose
$broken    = str_starts_with($mutate, 'downgrade-') ? (require __DIR__ . '/mutations.php')[$mutate] : null;
$olderZip  = $broken ? $copyAs("$stand/pkg_mucronixreviews-$current-broken.zip", $current, ['script.php' => [$broken[1], $broken[2]]]) : $package;

$versions = fn (): array => array_column(rows("SELECT CONCAT(element, '/', folder) AS part, JSON_UNQUOTE(JSON_EXTRACT(manifest_cache, '$.version')) AS v FROM #__extensions WHERE element IN ('pkg_mucronixreviews', 'com_mucronixreviews') OR (element = 'mucronixreviews' AND type = 'plugin') ORDER BY element, folder"), 'v', 'part');
$state    = fn (): array => [
    $versions(),
    rows('SELECT * FROM #__mucronixreviews_reviews ORDER BY id'),
    one("SELECT params FROM #__extensions WHERE element = 'com_mucronixreviews'"),
    one("SELECT params FROM #__extensions WHERE element = 'mucronixreviews' AND folder = 'content'"),
    rows("SELECT u.location, u.enabled FROM #__update_sites u JOIN #__update_sites_extensions ue USING (update_site_id) JOIN #__extensions e USING (extension_id) WHERE e.element = 'pkg_mucronixreviews'"),
    preg_match('~<version>([^<]+)<~', (string) file_get_contents("$site/administrator/components/com_mucronixreviews/mucronixreviews.xml"), $m) ? $m[1] : '',
];
$all      = fn (string $version): array => ['com_mucronixreviews/' => $version, 'mucronixreviews/content' => $version, 'mucronixreviews/system' => $version, 'pkg_mucronixreviews/' => $version];

// ---------------------------------------------------------------- the newer version over this one: an update
install($package);
wipe();
options(['text_min' => '88']);
run("UPDATE #__extensions SET params = '{\"show\":\"summary\"}' WHERE element = 'mucronixreviews' AND folder = 'content'");
run("INSERT INTO #__mucronixreviews_reviews (context, item_id, user_id, username, rating, text, state, created) VALUES ('com_test.item', 1, 1, 'old', 4, 'Text', 1, '2026-12-01')");
$out = install($newerZip);
check("downgrade: $current → $newer is an update", [true, $all($newer)], [str_contains($out, '[OK]'), $versions()]);
$before = $state();

// ---------------------------------------------------------------- the older version over it: refused
$out = install($olderZip);
check("downgrade: $newer → $current refused", false, str_contains($out, '[OK]'));
quiet('downgrade refused', $out);
check('downgrade refused: versions, reviews, options, update sites, files stay', $before, $state());

// The message, in the language of the administrator, from the archive being installed
$folder = "$stand/older-package";

if (is_dir($folder)) {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $entry) {
        $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
    }
}

$unzip = new ZipArchive();
$unzip->open($olderZip);
$unzip->extractTo($folder);
$unzip->close();

$adminParams = one("SELECT params FROM #__users WHERE username = 'standadmin'");
$texts       = [];

foreach (['en-GB', 'ru-RU', 'uk-UA'] as $tag) {
    $strings      = parse_ini_file("$folder/language/$tag/pkg_mucronixreviews.sys.ini");
    $texts[$tag]  = str_replace(['%1$s', '%2$s'], [$newer, $current], (string) ($strings['PKG_MUCRONIXREVIEWS_ERROR_DOWNGRADE'] ?? 'none'));
    $json         = $GLOBALS['db']->real_escape_string(json_encode(['admin_language' => $tag]));
    run("UPDATE #__users SET params = '$json' WHERE username = 'standadmin'");
    $installer    = (new Client())->loginAdmin();
    $installer->get('administrator/index.php?option=com_installer&view=install');
    $installer->request('POST', 'administrator/index.php?option=com_installer&view=install', ['task' => 'install.install', 'installtype' => 'folder', 'install_directory' => realpath($folder), $installer->token => 1]);
    $page = html_entity_decode($installer->get('administrator/index.php?option=com_installer&view=install'));
    check("downgrade refused, $tag: the message of the archive", [true, false, 0], [str_contains($page, $texts[$tag]), str_contains($page, $heard), preg_match('~PKG_MUCRONIXREVIEWS_~', $page)]);
}

run("UPDATE #__users SET params = '" . $GLOBALS['db']->real_escape_string((string) $adminParams) . "' WHERE username = 'standadmin'");
check('downgrade refused in the administrator: everything stays', $before, $state());
check('downgrade: the three messages differ', 3, count(array_unique($texts)));

// ---------------------------------------------------------------- the same version again: allowed
$out = install($newerZip);
check("downgrade: $newer over $newer is allowed", [true, $all($newer)], [str_contains($out, '[OK]'), $versions()]);

// ---------------------------------------------------------------- known: a version without the check passes
$released = __DIR__ . '/../../archive/pkg_mucronixreviews-1.0.1.zip';

if (is_file($released)) {
    $out = install($released);
    check("downgrade, known: 1.0.1 has no check of its own and passes over $newer", [true, $all('1.0.1')], [str_contains($out, '[OK]'), $versions()]);
} else {
    echo "SKIPPED  the known downgrade: no archive/pkg_mucronixreviews-1.0.1.zip\n";
}

// Back to the package of the run, then the older archive over it: the same version, allowed
install($package);
check('downgrade: the package of the run again', $all($current), $versions());

// The last release has the check of its own: it refuses to go over the version of the run, a development one too
$lastRelease = __DIR__ . '/../../archive/pkg_mucronixreviews-1.1.0.zip';

if (is_file($lastRelease)) {
    $out = install($lastRelease);
    check("downgrade: 1.1.0 over $current refused, the versions stay", [false, $all($current)], [str_contains($out, '[OK]'), $versions()]);
} else {
    echo "SKIPPED  1.1.0 over the version of the run: no archive/pkg_mucronixreviews-1.1.0.zip
";
}
$out = install($olderZip);
check("downgrade: $current over $current is allowed", [true, $all($current)], [str_contains($out, '[OK]'), $versions()]);
wipe();
options([]);
run("UPDATE #__extensions SET params = '{}' WHERE element = 'mucronixreviews' AND folder = 'content'");
