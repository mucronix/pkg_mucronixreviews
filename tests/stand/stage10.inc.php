<?php

/**
 * The line of the edition at the top of every tab of the options (EditionField, since 1.2.0): the name of the edition
 * and the version installed, and the version Joomla has found as an update of the package. Included by drive.php, or
 * alone with ONLY=10.
 *
 * Joomla is not asked for updates here: a row of #__updates for the package plays one it has found, marked by its
 * description, and is taken away again.
 */

$editionMark    = 'mxr-stand-offer';
$editionPackage = (int) one("SELECT extension_id FROM #__extensions WHERE type = 'package' AND element = 'pkg_mucronixreviews'");
$editionVersion = (string) (json_decode((string) one("SELECT manifest_cache FROM #__extensions WHERE extension_id = $editionPackage"), true)['version'] ?? '');
$editionSite    = (int) one("SELECT update_site_id FROM #__update_sites_extensions WHERE extension_id = $editionPackage ORDER BY update_site_id LIMIT 1");
$editionTabs    = substr_count((string) file_get_contents("$site/administrator/components/com_mucronixreviews/config.xml"), 'type="edition"');
$editionAdmin   = (new Client())->loginAdmin();
$editionOffer   = function (array $versions) use ($editionMark, $editionPackage, $editionSite, $editionAdmin): array {
    global $db;

    run("DELETE FROM #__updates WHERE description = '$editionMark'");

    foreach ($versions as $version) {
        run("INSERT INTO #__updates (update_site_id, extension_id, name, description, element, type, folder, client_id, version, data, detailsurl, infourl, changelogurl, extra_query)
             VALUES ($editionSite, $editionPackage, 'Mucronix Reviews', '$editionMark', 'pkg_mucronixreviews', 'package', '', 0, '" . $db->real_escape_string($version) . "', '', '', '', NULL, '')");
    }

    $html = $editionAdmin->get('administrator/index.php?option=com_config&view=component&component=com_mucronixreviews');

    return [$html, html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8')];
};

$editionParts = array_map('intval', explode('.', $editionVersion . '.0.0'));
$newer    = $editionParts[0] . '.' . ($editionParts[1] + 1) . '.0';
$newest   = $editionParts[0] . '.' . ($editionParts[1] + 2) . '.0';

check('edition: the package is installed, its version known, the line on the tabs', [true, true, true], [$editionPackage > 0, $editionVersion !== '', $editionTabs > 0]);

[$html, $text] = $editionOffer([]);
check('edition, nothing found: "Mucronix Reviews Lite <version>" on every tab, no line of an update, nothing of it sent', [$editionTabs, false, false], [substr_count($text, "Mucronix Reviews Lite $editionVersion"), str_contains($text, 'is available'), str_contains($html, 'jform[edition')]);

[$html, $text] = $editionOffer([$newer]);
check("edition, $newer found: \"Version $newer is available — update\" on every tab, the link to Extensions: Update", [$editionTabs, $editionTabs], [substr_count($text, "Version $newer is available — update"), substr_count($html, 'option=com_installer&amp;view=update">update</a>')]);

[$html, $text] = $editionOffer([$newer, $newest]);
check("edition, $newer and $newest found: the higher one", [$editionTabs, false], [substr_count($text, "Version $newest is available"), str_contains($text, "Version $newer is available")]);

[$html, $text] = $editionOffer([$editionVersion]);
check('edition, the version installed found: no line of an update', false, str_contains($text, 'is available'));

[$html, $text] = $editionOffer(['0.9.0']);
check('edition, an older version found: no line of an update', false, str_contains($text, 'is available'));

$editionOffer([]);
check('edition: the rows played are taken away', '0', (string) one("SELECT COUNT(*) FROM #__updates WHERE description = '$editionMark'"));
