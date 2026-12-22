<?php

/**
 * Updates from the older versions. Included by drive.php. The archives of those versions are not in the public
 * repository: without them in archive/ these checks are skipped, and the output says so.
 */

// The columns of 1.2 and 1.3 are not in the older versions: the data are compared without them, their emptiness on its own
$noMark  = fn (array $rows): array => array_map(fn (array $row): array => array_diff_key($row, ['moderator_modified' => true, 'pending_rating' => true, 'pending_text' => true, 'pending_created' => true, 'reply_outdated' => true]), $rows);
$older   = ['0.1.0', '0.2.0', '0.3.0', '0.5.2', '1.0.0', '1.0.1', '1.1.0', '1.2.0'];
$missing = array_values(array_filter($older, fn ($v) => !is_file(__DIR__ . "/../../archive/pkg_mucronixreviews-$v.zip")));

if ($missing) {
    echo 'SKIPPED  the updates from older versions: no archive/pkg_mucronixreviews-' . implode('.zip, ', $missing) . ".zip\n";

    return;
}

// The table of the reviews of a new installation of this version: every update has to come to it
install($package);
$fresh = reviewsTable();
options(['keep_data' => 0]);
remove();
run('DROP TABLE IF EXISTS #__mucronixreviews_reviews, #__mucronixreviews_stats');

// ---------------------------------------------------------------- an update from 0.1.0
check('0.1.0: ok', true, str_contains(install(__DIR__ . '/../../archive/pkg_mucronixreviews-0.1.0.zip'), '[OK]'));
options(['text_min' => '33', 'keep_data' => '1']);
run("INSERT INTO #__mucronixreviews_reviews (context, item_id, user_id, username, rating, title, text, state, created) VALUES ('com_test.item', 1, 1, 'old', 4, 'T', 'Text', 1, '2026-01-01')");
$old = array_map(fn ($row) => array_diff_key($row, ['title' => 1]), $noMark(rows('SELECT * FROM #__mucronixreviews_reviews')));
$out = install($package);
check('update: ok', true, str_contains($out, '[OK]'));
quiet('update', $out);
check('update: the title is gone', '0', (string) count(rows("SHOW COLUMNS FROM #__mucronixreviews_reviews LIKE 'title'")));
check('update: data and options', [$old, '33'], [$noMark(rows('SELECT * FROM #__mucronixreviews_reviews')), json_decode(one("SELECT params FROM #__extensions WHERE element = 'com_mucronixreviews'"))->text_min]);
check('update: menu', '4', (string) one("SELECT COUNT(*) FROM #__menu WHERE link LIKE '%mucronixreviews%'"));
check('update: the templates of the emails', '2', (string) one("SELECT COUNT(*) FROM #__mail_templates WHERE extension = 'com_mucronixreviews'"));
check('update: one schema, the table as a new one', [SCHEMA, $fresh], [one("SELECT GROUP_CONCAT(s.version_id) FROM #__schemas s JOIN #__extensions e USING (extension_id) WHERE e.element = 'com_mucronixreviews'"), reviewsTable()]);
remove();
run('DROP TABLE #__mucronixreviews_reviews, #__mucronixreviews_stats');

// ---------------------------------------------------------------- an update from 0.2.0: the content plugin is new
install(__DIR__ . '/../../archive/pkg_mucronixreviews-0.2.0.zip');
run("UPDATE #__extensions SET enabled = 0 WHERE element = 'mucronixreviews' AND folder = 'system'");
options(['text_min' => '44']);
$enabled = fn () => array_column(rows("SELECT folder, enabled FROM #__extensions WHERE element = 'mucronixreviews' AND type = 'plugin' ORDER BY folder"), 'enabled', 'folder');
$out = install($package);
check('update from 0.2.0: ok', [true, '44'], [str_contains($out, '[OK]'), json_decode(one("SELECT params FROM #__extensions WHERE element = 'com_mucronixreviews'"))->text_min]);
quiet('update from 0.2.0', $out);
check('update from 0.2.0: the new plugin is enabled, the disabled one stays', ['content' => 1, 'system' => 0], array_map('intval', $enabled()));
run("UPDATE #__extensions SET enabled = 1 WHERE element = 'mucronixreviews' AND folder = 'system'");
run("UPDATE #__extensions SET enabled = 0 WHERE element = 'mucronixreviews' AND folder = 'content'");
install($package);
check('update again: what is disabled stays', ['content' => 0, 'system' => 1], array_map('intval', $enabled()));
check('update from 0.2.0: files', [true, true, true], [is_file("$site/media/com_mucronixreviews/css/reviews.css"), is_file("$site/components/com_mucronixreviews/layouts/block.php"), is_file("$site/plugins/content/mucronixreviews/src/Context/ArticleContext.php")]);
remove();
run('DROP TABLE IF EXISTS #__mucronixreviews_reviews, #__mucronixreviews_stats');

// ---------------------------------------------------------------- an update from 0.3.0: no title, the block of the articles moves to the component
install(__DIR__ . '/../../archive/pkg_mucronixreviews-0.3.0.zip');
options(['text_min' => '55']);
run("UPDATE #__extensions SET params = '{\"categories\":[2],\"position\":\"before\"}' WHERE element = 'mucronixreviews' AND folder = 'content'");
run("INSERT INTO #__mucronixreviews_reviews (context, item_id, user_id, username, rating, title, text, state, created) VALUES ('com_test.item', 1, 1, 'old', 4, 'T', 'Text', 1, '2026-01-01')");
$old = array_map(fn ($row) => array_diff_key($row, ['title' => 1]), $noMark(rows('SELECT * FROM #__mucronixreviews_reviews')));
$out = install($package);
check('update from 0.3.0: ok', true, str_contains($out, '[OK]'));
quiet('update from 0.3.0', $out);
check('update from 0.3.0: no title, the rest stays', ['0', $old, SCHEMA], [(string) count(rows("SHOW COLUMNS FROM #__mucronixreviews_reviews LIKE 'title'")), $noMark(rows('SELECT * FROM #__mucronixreviews_reviews')), one("SELECT s.version_id FROM #__schemas s JOIN #__extensions e USING (extension_id) WHERE e.element = 'com_mucronixreviews'")]);
$options = json_decode(one("SELECT params FROM #__extensions WHERE element = 'com_mucronixreviews'"), true);
check('update from 0.3.0: options stay, the plugin options are not moved', ['55', false], [$options['text_min'] ?? null, isset($options['article_categories'])]);
check('update from 0.3.0: the new files, no fields in the plugin', [true, false], [is_file("$site/plugins/content/mucronixreviews/src/Text/Shortcodes.php"), str_contains((string) file_get_contents("$site/plugins/content/mucronixreviews/mucronixreviews.xml"), 'name="categories"')]);

// Kept tables of 0.3.0 under this version: the title goes, too
options(['keep_data' => 1]);
remove();
run("ALTER TABLE #__mucronixreviews_reviews ADD COLUMN title VARCHAR(255) NOT NULL DEFAULT '' AFTER rating");
run("ALTER TABLE #__mucronixreviews_stats COMMENT = 'Mucronix Reviews schema 0.1.0'");
$out = install($package);
check('kept tables of 0.3.0: updated', [true, '0', $old], [str_contains($out, '[OK]') && !str_contains($out, 'could not be updated'), (string) count(rows("SHOW COLUMNS FROM #__mucronixreviews_reviews LIKE 'title'")), $noMark(rows('SELECT * FROM #__mucronixreviews_reviews'))]);
options(['keep_data' => 0]);
remove();
run('DROP TABLE IF EXISTS #__mucronixreviews_reviews, #__mucronixreviews_stats');

// ---------------------------------------------------------------- an update from 0.5.2: the templates of the emails are new
install(__DIR__ . '/../../archive/pkg_mucronixreviews-0.5.2.zip');
options(['text_min' => '66']);
check('0.5.2: no templates', '0', (string) one("SELECT COUNT(*) FROM #__mail_templates WHERE extension = 'com_mucronixreviews'"));
$out = install($package);
check('update from 0.5.2: ok', [true, '66'], [str_contains($out, '[OK]'), json_decode(one("SELECT params FROM #__extensions WHERE element = 'com_mucronixreviews'"))->text_min]);
quiet('update from 0.5.2', $out);
check('update from 0.5.2: the templates, the schema', [['com_mucronixreviews.moderation', 'com_mucronixreviews.moderation_more'], SCHEMA], [array_column(rows("SELECT template_id FROM #__mail_templates WHERE extension = 'com_mucronixreviews' ORDER BY template_id"), 'template_id'), one("SELECT s.version_id FROM #__schemas s JOIN #__extensions e USING (extension_id) WHERE e.element = 'com_mucronixreviews'")]);
options(['keep_data' => 0]);
remove();
run('DROP TABLE IF EXISTS #__mucronixreviews_reviews, #__mucronixreviews_stats');

// ---------------------------------------------------------------- updates from 1.0.0, 1.0.1, 1.1.0 and 1.2.0, the versions released before
foreach (['1.0.0', '1.0.1', '1.1.0', '1.2.0'] as $released) {
    install(__DIR__ . "/../../archive/pkg_mucronixreviews-$released.zip");
    options(['text_min' => '77', 'keep_data' => '1', 'schema_contexts' => ['com_content.article']]);
    run("UPDATE #__extensions SET params = '{\"categories\":[2],\"position\":\"before\",\"show\":\"summary\"}' WHERE element = 'mucronixreviews' AND folder = 'content'");
    run("UPDATE #__extensions SET enabled = 0 WHERE element = 'mucronixreviews' AND folder = 'system'");
    run("INSERT INTO #__mucronixreviews_reviews (context, item_id, user_id, username, rating, text, state, created) VALUES ('com_test.item', 1, 1, 'old', 5, 'Text', 1, '2026-11-25')");
    $old       = $noMark(rows('SELECT * FROM #__mucronixreviews_reviews'));
    $sites     = fn (): array => rows("SELECT u.location, u.enabled FROM #__update_sites u JOIN #__update_sites_extensions ue USING (update_site_id) JOIN #__extensions e USING (extension_id) WHERE e.element = 'pkg_mucronixreviews'");
    $sitesWere = $sites();
    $out = install($package);
    check("update from $released: ok", true, str_contains($out, '[OK]'));
    quiet("update from $released", $out);
    check("update from $released: data, options, the options of the plugin, the disabled plugin stays", [$old, '77', ['com_content.article'], 'summary', '0'], [$noMark(rows('SELECT * FROM #__mucronixreviews_reviews')), json_decode(one("SELECT params FROM #__extensions WHERE element = 'com_mucronixreviews'"))->text_min, json_decode(one("SELECT params FROM #__extensions WHERE element = 'com_mucronixreviews'"))->schema_contexts, json_decode(one("SELECT params FROM #__extensions WHERE element = 'mucronixreviews' AND folder = 'content'"))->show ?? null, (string) one("SELECT enabled FROM #__extensions WHERE element = 'mucronixreviews' AND folder = 'system'")]);
    check("update from $released: one update site, the same", [1, $sitesWere], [count($sites()), $sites()]);
    check("update from $released: the version of the archive, the schema, the table as a new one", [preg_replace('~^.*-([0-9.]+(?:-[0-9A-Za-z.]+)?)\.zip$~', '$1', $package), SCHEMA, $fresh], [json_decode(one("SELECT manifest_cache FROM #__extensions WHERE element = 'pkg_mucronixreviews'"))->version, one("SELECT s.version_id FROM #__schemas s JOIN #__extensions e USING (extension_id) WHERE e.element = 'com_mucronixreviews'"), reviewsTable()]);
    run("UPDATE #__extensions SET enabled = 1 WHERE element = 'mucronixreviews' AND folder = 'system'");
    options(['keep_data' => 0]);
    remove();
    run('DROP TABLE IF EXISTS #__mucronixreviews_reviews, #__mucronixreviews_stats, #__mucronixreviews_away');
}

// ---------------------------------------------------------------- 1.1.0 and 1.2.0 → this version: the new columns empty, the same pages
foreach (['1.1.0', '1.2.0'] as $released) {
install(__DIR__ . "/../../archive/pkg_mucronixreviews-$released.zip");
options(['keep_data' => '1', 'moderation' => 'none', 'allowed_groups' => ['2']]);
run("UPDATE #__extensions SET params = '{\"categories\":[2],\"position\":\"after\",\"show\":\"full\"}' WHERE element = 'mucronixreviews' AND folder = 'content'");
$snapUser = user('snap', 2);
$snapArticle = (int) preg_replace('~\D~', '', inside('define("JPATH_COMPONENT", JPATH_ADMINISTRATOR . "/components/com_content"); $m = $app->bootComponent("com_content")->getMVCFactory()->createModel("Article", "Administrator", ["ignore_request" => true]);
    $m->save(["title" => "Snapshot", "alias" => "snapshot-' . time() . '", "catid" => 2, "articletext" => "<p>Body {mucronixreviews summary}</p>", "state" => 1, "access" => 1, "language" => "*", "created_by" => 1]); echo $m->getState("article.id");'));
run("INSERT INTO #__mucronixreviews_reviews (context, item_id, user_id, username, rating, text, state, created, modified) VALUES
    ('com_content.article', $snapArticle, $snapUser, 'snap', 4, 'Kept <as> it was', 1, '2026-05-01 10:00:00', '2026-05-02 10:00:00'),
    ('com_content.article', $snapArticle, NULL, 'gone', 2, NULL, 1, '2026-05-03 10:00:00', NULL)");
inside('$service->recalculateAll();');
$columns     = 'id, context, item_id, user_id, username, rating, text, state, created, modified, reply, reply_created';
$reviewsWere = rows("SELECT $columns FROM #__mucronixreviews_reviews ORDER BY id");
$optionsWere = one("SELECT params FROM #__extensions WHERE element = 'com_mucronixreviews'");
$sitesWere   = rows("SELECT u.location, u.enabled FROM #__update_sites u JOIN #__update_sites_extensions ue USING (update_site_id) JOIN #__extensions e USING (extension_id) WHERE e.element = 'pkg_mucronixreviews'");
// The assets carry the version of the media, which every installation changes; the token is that of the session;
// the hits of the article count every look
$snapshot = function () use ($snapArticle): array {
    $mask   = fn (string $html) => preg_replace(['~\?[0-9a-f]{6,}~', '~name="[0-9a-f]{32}"~', '~"csrf\.token":"[0-9a-f]{32}"~', '~"userInteractionCount":\d+~', '~(Hits: )\d+~', '~UserPageVisits:\d+~'], ['?v', 'name="token"', '"csrf.token":"token"', '"userInteractionCount":0', '${1}0', 'UserPageVisits:0'], $html);
    $guest  = new Client();
    $author = (new Client())->login('snap');

    return [
        'guest'    => $mask($guest->get('index.php?option=com_content&view=article&id=' . $snapArticle)),
        'author'   => $mask($author->get('index.php?option=com_content&view=article&id=' . $snapArticle)),
        'category' => $mask($guest->get('index.php?option=com_content&view=category&layout=blog&id=2')),
    ];
};
$before = $snapshot();
$out    = install($package);
check("update from $released to this version: ok", true, str_contains($out, '[OK]'));
quiet("update from $released", $out);
// A column the update did not add is MISSING, not an error of the run
$newColumns = fn (): array => array_map(fn (array $row): string => implode(' ', array_map(fn (string $column): string => array_key_exists($column, $row) ? ($row[$column] ?? 'NULL') : 'MISSING', ['moderator_modified', 'pending_rating', 'pending_text', 'pending_created', 'reply_outdated'])), rows('SELECT * FROM #__mucronixreviews_reviews ORDER BY id'));
check("update from $released: the schema, the table as a new one, the new columns empty (the mark of a reply 0), the reviews, the options and the update site as they were", [SCHEMA, $fresh, array_fill(0, 2, 'NULL NULL NULL NULL 0'), $reviewsWere, $optionsWere, $sitesWere], [
    one("SELECT s.version_id FROM #__schemas s JOIN #__extensions e USING (extension_id) WHERE e.element = 'com_mucronixreviews'"),
    reviewsTable(),
    $newColumns(),
    rows("SELECT $columns FROM #__mucronixreviews_reviews ORDER BY id"),
    one("SELECT params FROM #__extensions WHERE element = 'com_mucronixreviews'"),
    rows("SELECT u.location, u.enabled FROM #__update_sites u JOIN #__update_sites_extensions ue USING (update_site_id) JOIN #__extensions e USING (extension_id) WHERE e.element = 'pkg_mucronixreviews'"),
]);
$after = $snapshot();

foreach ($before as $name => $html) {
    check("update from $released: the page ($name) is the same, byte for byte", true, $html === $after[$name] && str_contains($html, 'mxr-'));

    // What differs, for a look: the two pages next to the stand
    if ($html !== $after[$name]) {
        file_put_contents("$stand/update-$released-before-$name.html", $html);
        file_put_contents("$stand/update-$released-after-$name.html", $after[$name]);
    }
}

options(['keep_data' => 0]);
remove();
run('DROP TABLE IF EXISTS #__mucronixreviews_reviews, #__mucronixreviews_stats, #__mucronixreviews_away');
run("DELETE FROM #__content WHERE id = $snapArticle");
run("DELETE FROM #__users WHERE id = $snapUser");
run("DELETE FROM #__user_usergroup_map WHERE user_id = $snapUser");
}
