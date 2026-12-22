<?php

/**
 * The points of connection of 1.2 for integrations (stage 9 of the specification). Included by drive.php, or alone
 * with ONLY=8.
 *
 * plg_mucronixreviews_mxrprobe plays an integration: a plugin of the group mucronixreviews that writes what it hears
 * into mxrprobe.log and registers com_probe.item, whose ids 2 and 3 keep their reviews under 1 and 5 under 4; object 2
 * can be seen, not reviewed. It is installed here and removed at the end.
 */

$probeLog = "$site/mxrprobe.log";
$probe    = function () use ($probeLog): array {
    clearstatcache();

    return is_file($probeLog) ? file($probeLog, FILE_IGNORE_NEW_LINES) : [];
};

// Alone with ONLY=8 the functions of stage 3 are not there
if (!function_exists('article')) {
    function article(string $title, int $category, string $text): int
    {
        $data = var_export(['title' => $title, 'alias' => strtolower(preg_replace('~\W+~', '-', $title)), 'catid' => $category, 'articletext' => $text, 'state' => 1, 'access' => 1, 'language' => '*', 'created_by' => 1], true);
        $out  = inside('define("JPATH_COMPONENT", JPATH_ADMINISTRATOR . "/components/com_content"); $m = $app->bootComponent("com_content")->getMVCFactory()->createModel("Article", "Administrator", ["ignore_request" => true]);
            if (!$m->save(' . $data . ')) { echo "FAILED ", $m->getError(); } else { echo "id=", $m->getState("article.id"); }');

        return preg_match('~id=(\d+)~', $out, $m) ? (int) $m[1] : throw new RuntimeException("article $title: $out");
    }
}

$zip = "$stand/plg_mucronixreviews_mxrprobe.zip";
@unlink($zip);
$archive = new ZipArchive();
$archive->open($zip, ZipArchive::CREATE);

foreach (['mxrprobe.xml', 'services/provider.php', 'src/Extension/Mxrprobe.php'] as $name) {
    $archive->addFile(__DIR__ . '/plg_mucronixreviews_mxrprobe/' . $name, $name);
}

$archive->close();
check('probe plugin: ok', true, str_contains(install($zip), '[OK]'));
run("UPDATE #__extensions SET enabled = 1 WHERE element = 'mxrprobe' AND folder = 'mucronixreviews'");
sleep(3);
wipe();

// ---------------------------------------------------------------- T1: the group is loaded early
@unlink($probeLog);
(new Client())->get('index.php');
check('T1: a plugin of the group hears the route of the site', ['route site'], $probe());

$admin8 = (new Client())->loginAdmin();
@unlink($probeLog);
$admin8->get('administrator/index.php?option=com_cpanel');
check('T1: and of the administrator', ['route administrator'], $probe());

@unlink($probeLog);
(new Client())->get('api/index.php/v1/content/articles');
check('T1: and of the API', ['route api'], $probe());

// Loaded once into the dispatcher of the application, the one the types are registered with: one registration
$anna8 = (new Client())->login('anna');
@unlink($probeLog);
[$status] = $anna8->review(['context' => 'com_probe.item', 'item_id' => 1]);
check('T1: the types are registered once, with the dispatcher of the application', [200, 1], [$status, count(array_keys($probe(), 'register', true))]);

$deleted = article('Probe deletion', 2, '<p>x</p>');
$admin8->get('administrator/index.php?option=com_content&view=articles&filter[published]=*');
$admin8->request('POST', 'administrator/index.php?option=com_content&view=articles', ['task' => 'articles.trash', 'boxchecked' => 1, 'cid' => [$deleted], $admin8->token => 1]);
@unlink($probeLog);
$admin8->get('administrator/index.php?option=com_content&view=articles&filter[published]=*');
$admin8->request('POST', 'administrator/index.php?option=com_content&view=articles', ['task' => 'articles.delete', 'boxchecked' => 1, 'cid' => [$deleted], $admin8->token => 1]);
check('T1: it hears the deletion of an article', true, in_array('delete com_content.article', $probe(), true));

// ---------------------------------------------------------------- T2: canonical ids
wipe();
rest();
options(['moderation' => 'none']);
@unlink($probeLog);
[$status] = $anna8->review(['context' => 'com_probe.item', 'item_id' => 3, 'rating' => 4, 'text' => 'Shared']);
check('T2: a review sent to 3 is kept under 1', [200, [['item_id' => '1', 'rating' => '4']]], [$status, rows("SELECT item_id, rating FROM #__mucronixreviews_reviews WHERE context = 'com_probe.item'")]);
check('T2: availability is asked with the id of the page', true, in_array('available 3', $probe(), true) && !in_array('available 1', $probe(), true));
check('T2: the statistics are those of 1', ['1 1 4 4.00 0 0 0 1 0', null], [stats(1, 'com_probe.item'), stats(3, 'com_probe.item')]);

$statsOf = fn (int $item) => inside('$s = $service->getStats("com_probe.item", ' . $item . '); echo $s->rating_count, "/", $s->rating_average;');
check('T2: getStats of 2 and 3 is that of 1', ['1/4', '1/4', '1/4', '0/0'], [$statsOf(1), $statsOf(2), $statsOf(3), $statsOf(4)]);
check('T2: getStatsMany by the ids asked for', '1:1 2:1 3:1 4:0 5:0', inside('$out = []; foreach ($service->getStatsMany("com_probe.item", [1, 2, 3, 4, 5]) as $id => $s) { $out[] = "$id:" . $s->rating_count; } echo implode(" ", $out);'));
check('T2: the reviews of 2 are those of 1', 'anna', inside('echo implode(" ", array_map(fn ($r) => $r->author, $service->getReviews("com_probe.item", 2)));'));
check('T2: the review of the user on 2 is the one on 1', 'Shared', inside('echo $service->getUserReview("com_probe.item", 2, ' . $ids['anna'] . ')->text;'));

rest();
[$status, $answer] = $anna8->review(['context' => 'com_probe.item', 'item_id' => 2, 'rating' => 1]);
check('T2: object 2 cannot be reviewed although its reviews are those of 1', [404, 'unavailable', '4'], [$status, $answer['error'] ?? null, (string) one("SELECT rating FROM #__mucronixreviews_reviews WHERE context = 'com_probe.item'")]);
[$status] = $anna8->review(['context' => 'com_probe.item', 'item_id' => 1, 'rating' => 2, 'text' => 'Shared']);
check('T2: on 1 the same review changes', [200, [['item_id' => '1', 'rating' => '2']]], [$status, rows("SELECT item_id, rating FROM #__mucronixreviews_reviews WHERE context = 'com_probe.item'")]);

$more = function (int $item) use ($anna8): array {
    $anna8->request('GET', "index.php?option=com_mucronixreviews&task=list.more&format=json&context=com_probe.item&item_id=$item&offset=0");

    return [$anna8->status, str_contains($anna8->body, 'Shared')];
};
check('T2: the list of 2 can be seen and is that of 1', [200, true], $more(2));
check('T2: an object that cannot be seen has no list', [404, false], $more(41));
options([]);

$body = fn (int $item) => inside('$app->loadLanguage(); echo $app->bootComponent("com_mucronixreviews")->getBlockRenderer()->renderBody("com_probe.item", ' . $item . ', ["return" => "/"]);');
options(['allowed_groups' => [2, 8], 'moderation' => 'none']);
$html2 = $body(2);
$html1 = $body(1);
options([]);
check('T2: on 2 the summary of 1 and no form', [true, true, false], [str_contains($html2, 'data-mxr-summary="com_probe.item.2"'), str_contains($html2, 'Shared'), str_contains($html2, '<form')]);
check('T2: on 1 the form', true, str_contains($html1, '<form'));

// ---------------------------------------------------------------- T3: moveReviews
wipe();
$put = function (int $item, ?int $user, int $rating, string $created, ?string $modified = null, string $context = 'com_test.item'): void {
    $user     = $user === null ? 'NULL' : $user;
    $modified = $modified === null ? 'NULL' : "'$modified'";
    run("INSERT INTO #__mucronixreviews_reviews (context, item_id, user_id, username, rating, state, created, modified) VALUES ('$context', $item, $user, 'u', $rating, 1, '$created', $modified)");
};
$put(31, $ids['anna'], 5, '2026-01-01 10:00:00', '2026-03-01 10:00:00');
$put(32, $ids['anna'], 1, '2026-02-01 10:00:00');
$put(31, $ids['boris'], 4, '2026-01-01 10:00:00');
$put(32, $ids['vera'], 2, '2026-03-01 10:00:00');
$put(31, $ids['gleb'], 3, '2026-01-01 10:00:00');
$put(32, $ids['gleb'], 3, '2026-01-01 10:00:00');
$put(31, null, 1, '2026-01-01 10:00:00');
$put(32, null, 1, '2026-01-01 10:00:00');
$glebKept = (int) one("SELECT id FROM #__mucronixreviews_reviews WHERE item_id = 32 AND user_id = {$ids['gleb']}");
inside('$service->recalculateAll();');

check('T3: moved and dropped', '{"moved":3,"dropped":2}', inside('echo json_encode($service->moveReviews("com_test.item", 31, 32));'));
check('T3: the later review of a user stays, the one there stays at the same moment, those of deleted accounts all move', [
    ['user_id' => (string) $ids['anna'], 'rating' => '5'], ['user_id' => (string) $ids['boris'], 'rating' => '4'], ['user_id' => (string) $ids['vera'], 'rating' => '2'],
    ['user_id' => (string) $ids['gleb'], 'rating' => '3'], ['user_id' => null, 'rating' => '1'], ['user_id' => null, 'rating' => '1'],
], rows("SELECT user_id, rating FROM #__mucronixreviews_reviews WHERE item_id = 32 ORDER BY user_id IS NULL, FIELD(user_id, {$ids['anna']}, {$ids['boris']}, {$ids['vera']}, {$ids['gleb']})"));
check('T3: the review of gleb already there stays', '1', (string) one("SELECT COUNT(*) FROM #__mucronixreviews_reviews WHERE id = $glebKept"));
check('T3: nothing left on 31', ['0', null], [(string) one('SELECT COUNT(*) FROM #__mucronixreviews_reviews WHERE item_id = 31'), stats(31)]);
$moved = stats(32);
inside('$service->recalculate("com_test.item", 32);');
check('T3: the statistics of 32 are those recalculated', ['6 0 16 2.67 2 1 1 1 1', stats(32)], [$moved, $moved]);
// With moderation (since 1.3.0): the later review wins, but a published one gives way only to a published one. A later
// one on moderation becomes the change of the published one, waiting as a change of its author does; a later one
// rejected, trashed or spam goes. The time of a review is the latest of created, modified and its change.
$put13 = function (int $item, string $user, int $rating, int $state, ?string $text, string $created, ?array $pending = null): int {
    global $ids;
    $text    = $text === null ? 'NULL' : "'$text'";
    [$pr, $pt, $pc] = $pending === null ? ['NULL', 'NULL', 'NULL'] : [$pending[0], "'{$pending[1]}'", "'{$pending[2]}'"];
    run("INSERT INTO #__mucronixreviews_reviews (context, item_id, user_id, username, rating, text, state, created, pending_rating, pending_text, pending_created)
        VALUES ('com_test.item', $item, {$ids[$user]}, '$user', $rating, $text, $state, '$created', $pr, $pt, $pc)");

    return (int) one('SELECT LAST_INSERT_ID()');
};
$row13 = fn (int $id): array => rows("SELECT item_id, rating, text, state, modified, pending_rating, pending_text, pending_created FROM #__mucronixreviews_reviews WHERE id = $id")[0] ?? [];
$on13  = fn (int $item): string => (string) one("SELECT COUNT(*) FROM #__mucronixreviews_reviews WHERE item_id = $item");

wipe();
// anna: published on 42, later on moderation on 41 — the one of 41 becomes the change of 42 (it moved, as a change)
$annaOld = $put13(42, 'anna', 5, 1, 'Old words', '2026-01-01 10:00:00');
$annaNew = $put13(41, 'anna', 2, 0, 'New words', '2026-02-01 10:00:00');
// boris: published on 41, later on moderation on 42 — the published one moves with the change
$borisOld = $put13(41, 'boris', 4, 1, 'Boris old', '2026-01-01 10:00:00');
$borisNew = $put13(42, 'boris', 1, 0, 'Boris new', '2026-02-01 10:00:00');
// vera, gleb, dina: published, later rejected, trashed, spam — the published one stays
$veraOld = $put13(42, 'vera', 3, 1, 'Vera old', '2026-01-01 10:00:00');
$veraNew = $put13(41, 'vera', 1, -1, 'Vera new', '2026-02-01 10:00:00');
$glebOld = $put13(41, 'gleb', 3, 1, 'Gleb old', '2026-01-01 10:00:00');
$glebNew = $put13(42, 'gleb', 1, -2, 'Gleb new', '2026-02-01 10:00:00');
$dinaOld = $put13(42, 'dina', 3, 1, 'Dina old', '2026-01-01 10:00:00');
$dinaNew = $put13(41, 'dina', 1, -3, 'Dina new', '2026-02-01 10:00:00');
inside('$service->recalculateAll();');

check('T3 moderation: moved and dropped — a review gone into a change is moved, not dropped', '{"moved":3,"dropped":3}', inside('echo json_encode($service->moveReviews("com_test.item", 41, 42));'));
check('T3 moderation: the later one on moderation is the change of the published one there; its row gone', [
    ['item_id' => '42', 'rating' => '5', 'text' => 'Old words', 'state' => '1', 'modified' => null, 'pending_rating' => '2', 'pending_text' => 'New words', 'pending_created' => '2026-02-01 10:00:00'], [],
], [$row13($annaOld), $row13($annaNew)]);
check('T3 moderation: the published one moved, the later one on moderation its change; its row gone', [
    ['item_id' => '42', 'rating' => '4', 'text' => 'Boris old', 'state' => '1', 'modified' => null, 'pending_rating' => '1', 'pending_text' => 'Boris new', 'pending_created' => '2026-02-01 10:00:00'], [],
], [$row13($borisOld), $row13($borisNew)]);
check('T3 moderation: later rejected, trashed, spam — the published one stays, they go', [['42', '42', '42'], [[], [], []]], [
    [$row13($veraOld)['item_id'] ?? null, $row13($glebOld)['item_id'] ?? null, $row13($dinaOld)['item_id'] ?? null], [$row13($veraNew), $row13($glebNew), $row13($dinaNew)],
]);
check('T3 moderation: nothing left on 41; the statistics of 42 are of the published ones', ['0', '5 5 18 3.60 0 0 3 1 1', null], [$on13(41), stats(42), stats(41)]);

wipe();
// anna: on moderation, later rejected — neither published, the later one wins
$annaOld = $put13(44, 'anna', 5, 0, 'Anna waits', '2026-01-01 10:00:00');
$annaNew = $put13(43, 'anna', 2, -1, 'Anna rejected', '2026-02-01 10:00:00');
// boris: rejected, later on moderation — the later one wins
$borisOld = $put13(43, 'boris', 4, -1, 'Boris rejected', '2026-01-01 10:00:00');
$borisNew = $put13(44, 'boris', 1, 0, 'Boris waits', '2026-02-01 10:00:00');
// avtor: on moderation, later published — the published one wins
$avtorOld = $put13(43, 'avtor', 4, 0, 'Avtor waits', '2026-01-01 10:00:00');
$avtorNew = $put13(44, 'avtor', 2, 1, 'Avtor published', '2026-02-01 10:00:00');
// vera: published with a change of March, later on moderation in April — the new one replaces the change
$veraOld = $put13(44, 'vera', 3, 1, 'Vera published', '2026-01-01 10:00:00', [2, 'Vera waiting', '2026-03-01 10:00:00']);
$veraNew = $put13(43, 'vera', 5, 0, 'Vera newer', '2026-04-01 10:00:00');
// gleb: published with a change of April, on moderation of March — the change makes the published one the later: it wins
$glebOld = $put13(43, 'gleb', 3, 1, 'Gleb published', '2026-01-01 10:00:00', [4, 'Gleb waiting', '2026-04-01 10:00:00']);
$glebNew = $put13(44, 'gleb', 1, 0, 'Gleb on moderation', '2026-03-01 10:00:00');
inside('$service->recalculateAll();');

check('T3 moderation: moved and dropped when neither or the later one is published, and with a change', '{"moved":3,"dropped":4}', inside('echo json_encode($service->moveReviews("com_test.item", 43, 44));'));
check('T3 moderation: neither published — the later one wins, whatever its state', [['44', '-1'], [], ['44', '0'], []], [
    [$row13($annaNew)['item_id'] ?? null, $row13($annaNew)['state'] ?? null], $row13($annaOld), [$row13($borisNew)['item_id'] ?? null, $row13($borisNew)['state'] ?? null], $row13($borisOld),
]);
check('T3 moderation: the later one published wins over one on moderation', [['44', '1'], []], [[$row13($avtorNew)['item_id'] ?? null, $row13($avtorNew)['state'] ?? null], $row13($avtorOld)]);
check('T3 moderation: a later one on moderation replaces the change that waited', [
    ['item_id' => '44', 'rating' => '3', 'text' => 'Vera published', 'state' => '1', 'modified' => null, 'pending_rating' => '5', 'pending_text' => 'Vera newer', 'pending_created' => '2026-04-01 10:00:00'], [],
], [$row13($veraOld), $row13($veraNew)]);
check('T3 moderation: the time of the change counts — the published one with a later change wins, its change kept', [
    ['item_id' => '44', 'rating' => '3', 'text' => 'Gleb published', 'state' => '1', 'modified' => null, 'pending_rating' => '4', 'pending_text' => 'Gleb waiting', 'pending_created' => '2026-04-01 10:00:00'], [],
], [$row13($glebOld), $row13($glebNew)]);

wipe();
// The text of the later one on moderation is the published one: only the rating differs. As when the author gives the
// published text back: the rating at once, no change (the one that waited goes too), the later row gone
$annaOld = $put13(46, 'anna', 5, 1, 'Same words', '2026-01-01 10:00:00', [1, 'Anna waiting', '2026-02-01 10:00:00']);
$annaNew = $put13(45, 'anna', 2, 0, 'Same words', '2026-03-01 10:00:00');
$borisOld = $put13(45, 'boris', 4, 1, null, '2026-01-01 10:00:00');
$borisNew = $put13(46, 'boris', 3, 0, null, '2026-03-01 10:00:00');
inside('$service->recalculateAll();');
check('T3 moderation, the same text: moved and dropped', '{"moved":2,"dropped":0}', inside('echo json_encode($service->moveReviews("com_test.item", 45, 46));'));
check('T3 moderation, the same text: the rating at once, modified at the time of the later one, no change', [
    ['item_id' => '46', 'rating' => '2', 'text' => 'Same words', 'state' => '1', 'modified' => '2026-03-01 10:00:00', 'pending_rating' => null, 'pending_text' => null, 'pending_created' => null], [],
    ['item_id' => '46', 'rating' => '3', 'text' => null, 'state' => '1', 'modified' => '2026-03-01 10:00:00', 'pending_rating' => null, 'pending_text' => null, 'pending_created' => null], [],
], [$row13($annaOld), $row13($annaNew), $row13($borisOld), $row13($borisNew)]);
$moved = stats(46);
inside('$service->recalculate("com_test.item", 46);');
check('T3 moderation, the same text: the statistics of 46 with the new ratings', ['2 1 5 2.50 0 1 1 0 0', stats(46)], [$moved, $moved]);

check('T3: not two objects', 'refused refused refused', trim(inside('foreach ([[5, 5], [0, 5], [5, -1]] as [$a, $b]) { try { $service->moveReviews("com_test.item", $a, $b); } catch (InvalidArgumentException $e) { echo "refused "; } }')));

// A failure in the middle undoes everything: a trigger of the stand refuses the move to 999
wipe();
$put(33, $ids['anna'], 5, '2026-03-01 10:00:00');
$put(999, $ids['anna'], 1, '2026-01-01 10:00:00');
$put(33, $ids['boris'], 4, '2026-01-01 10:00:00');
inside('$service->recalculateAll();');
// The user of the stand may not make triggers while the binary log is on: root of the stand's own server does
$root = new mysqli('127.0.0.1', 'root', '', 'stand', 33998);
$root->query('DROP TRIGGER IF EXISTS st_mxr_refuse');
$root->query("CREATE TRIGGER st_mxr_refuse BEFORE UPDATE ON st_mucronixreviews_reviews FOR EACH ROW BEGIN IF NEW.item_id = 999 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'refused by the stand'; END IF; END");
$before = rows('SELECT id, item_id, rating FROM #__mucronixreviews_reviews ORDER BY id');
$statsBefore = [stats(33), stats(999)];
check('T3: a failure is thrown', true, str_contains(inside('try { $service->moveReviews("com_test.item", 33, 999); } catch (Throwable $e) { echo $e->getMessage(); }'), 'refused by the stand'));
$root->query('DROP TRIGGER IF EXISTS st_mxr_refuse');
$root->close();
check('T3: after a failure the reviews and the statistics are as they were', [$before, $statsBefore], [rows('SELECT id, item_id, rating FROM #__mucronixreviews_reviews ORDER BY id'), [stats(33), stats(999)]]);

// ---------------------------------------------------------------- T4: the statistics of many objects with one query
wipe();

for ($item = 1; $item <= 20; $item++) {
    $put($item, null, 1 + $item % 5, '2026-01-01 10:00:00');
}

inside('$service->recalculateAll();');
$counted = inside('$db = Joomla\CMS\Factory::getContainer()->get(Joomla\Database\DatabaseInterface::class); $monitor = new Joomla\Database\Monitor\DebugMonitor(); $db->setMonitor($monitor);
    $many = $service->getStatsMany("com_test.item", range(1, 20)); $one = [];
    foreach (range(1, 20) as $id) { $one[] = $service->getStats("com_test.item", $id)->rating_sum; }
    $reads = count(array_filter($monitor->getLogs(), fn ($sql) => str_contains($sql, "mucronixreviews_stats")));
    echo $reads, " ", implode(",", array_map(fn ($s) => $s->rating_sum, $many)) === implode(",", $one) ? "same" : "different";');
check('T4: twenty objects, one query, and getStats takes them from it', '1 same', $counted);
check('T4: a change forgets what was read', '2 1', inside('$a = $service->getStats("com_test.item", 1)->rating_sum; $id = (int) Joomla\CMS\Factory::getContainer()->get(Joomla\Database\DatabaseInterface::class)->setQuery("SELECT id FROM #__mucronixreviews_reviews WHERE item_id = 1")->loadResult();
    $service->updateReview($id, 1, ""); echo $a, " ", $service->getStats("com_test.item", 1)->rating_sum;'));

// ---------------------------------------------------------------- T5: the order by rating of a query of somebody else
wipe();
$put(6, null, 5, '2026-01-01 10:00:00');

for ($n = 0; $n < 50; $n++) {
    $put(7, null, 4, '2026-01-01 10:00:00');
}

for ($n = 0; $n < 10; $n++) {
    $put(8, null, 2, '2026-01-01 10:00:00');
}

$put(10, null, 2, '2026-01-01 10:00:00');
inside('$service->recalculateAll();');
$order = fn (string $arguments) => inside('$db = Joomla\CMS\Factory::getContainer()->get(Joomla\Database\DatabaseInterface::class);
    $q = $db->createQuery()->select("n.id")->from("(SELECT 6 AS id UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9 UNION ALL SELECT 10) AS n");
    $alias = $service->joinStats($q, "com_test.item", "n.id"); $service->orderByRating($q, $alias, ' . $arguments . '); $q->order("n.id");
    echo implode(" ", $db->setQuery($q)->loadColumn());');
check('T5: by the average, none last', '6 7 8 10 9', $order('"DESC"'));
check('T5: by the average, from the lowest, none last', '8 10 7 6 9', $order('"asc"'));
// The average of these objects is 3.66 (227 / 62): only below 195 / 49 (3.98) is one 5 pulled under fifty 4
check('T5: weighted, the average of the type 3.66: one 5 pulled under fifty 4, one 2 pulled over ten 2', '7 6 10 8 9', $order('"DESC", "weighted", 5'));
check('T5: the rows of the query stay, with the count of a list', '5 5', inside('$db = Joomla\CMS\Factory::getContainer()->get(Joomla\Database\DatabaseInterface::class);
    $q = $db->createQuery()->select("n.id")->from("(SELECT 6 AS id UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9 UNION ALL SELECT 10) AS n");
    $alias = $service->joinStats($q, "com_test.item", "n.id"); $service->orderByRating($q, $alias, "DESC", "weighted", 5);
    $c = clone $q; $c->clear("select")->clear("order")->select("COUNT(*)");
    echo count($db->setQuery($q)->loadColumn()), " ", $db->setQuery($c)->loadResult();'));
check('T5: no such order', 'refused refused refused refused', trim(inside('$q = Joomla\CMS\Factory::getContainer()->get(Joomla\Database\DatabaseInterface::class)->createQuery()->select("1");
    $alias = $service->joinStats($q, "com_test.item", "1");
    foreach ([["x", "DESC", "average", 0], [$alias, "UP", "average", 0], [$alias, "DESC", "best", 0], [$alias, "DESC", "weighted", 0]] as $a) {
        try { $service->orderByRating($q, ...$a); } catch (InvalidArgumentException $e) { echo "refused "; } }')));

// The average of a shop, about 4.5 (449 / 101): one 5 on 6, fifty 4 on 7, twenty of 4.7 on 8 (fourteen 5, six 4),
// thirty 5 on 9, none on 10. One 5 is pulled to the average (4.54) and goes over fifty 4 (4.04), which are under it;
// twenty of 4.7 (4.65) and thirty 5 (4.92) stay over one 5.
wipe();
$put(6, null, 5, '2026-01-01 10:00:00');

for ($n = 0; $n < 50; $n++) {
    $put(7, null, 4, '2026-01-01 10:00:00');
}

for ($n = 0; $n < 20; $n++) {
    $put(8, null, $n < 14 ? 5 : 4, '2026-01-01 10:00:00');
}

for ($n = 0; $n < 30; $n++) {
    $put(9, null, 5, '2026-01-01 10:00:00');
}

inside('$service->recalculateAll();');
check('T5: weighted, the average of the type about 4.5: thirty 5, twenty of 4.7, one 5 pulled to the average over fifty 4, none last', '9 8 6 7 10', $order('"DESC", "weighted", 5'));

// ---------------------------------------------------------------- T6: the rating for markup of its own
wipe();
rest();
$put(1, $ids['anna'], 4, '2026-01-01 10:00:00', null, 'com_probe.item');
$put(1, $ids['boris'], 2, '2026-01-02 10:00:00', null, 'com_probe.item');
run("UPDATE #__mucronixreviews_reviews SET text = 'Good one' WHERE user_id = {$ids['anna']}");
inside('$service->recalculateAll();');
$schema = fn (string $html, int $item = 2) => inside('echo json_encode($app->bootComponent("com_mucronixreviews")->getSchemaBuilder()->getRatingSchema("com_probe.item", ' . $item . ', ' . var_export($html, true) . '));');
$summary = '<div data-mxr-summary="com_probe.item.2"></div>';
$list    = '<div data-mxr-list="com_probe.item.2"></div>';

options(['schema_contexts' => []]);
check('T6: the type not chosen: nothing', 'null', $schema($summary . $list));
options(['schema_contexts' => ['com_probe.item']]);
check('T6: no summary on the page: nothing', 'null', $schema($list));
check('T6: the summary of another object: nothing', 'null', $schema('<div data-mxr-summary="com_probe.item.1"></div>'));
$only = json_decode($schema($summary), true);
check('T6: the summary alone: the rating of 1, no reviews', [['@type' => 'AggregateRating', 'ratingValue' => '3.0', 'bestRating' => '5', 'worstRating' => '1', 'ratingCount' => '2', 'reviewCount' => '1'], false], [$only['aggregateRating'] ?? null, isset($only['review'])]);
$full = json_decode($schema($summary . $list), true);
check('T6: with the list: the reviews with a text only', [['anna'], ['Good one']], [array_column(array_column($full['review'] ?? [], 'author'), 'name'), array_column($full['review'] ?? [], 'reviewBody')]);
check('T6: an object without ratings: nothing', 'null', $schema('<div data-mxr-summary="com_probe.item.4"></div>', 4));
check('T6: a type nobody registered: nothing', 'null', inside('echo json_encode($app->bootComponent("com_mucronixreviews")->getSchemaBuilder()->getRatingSchema("com_nobody.item", 1, ' . var_export('<div data-mxr-summary="com_nobody.item.1"></div>', true) . '));'));
options([]);

// T7 to T12, while the probe is there
require __DIR__ . '/stage9.inc.php';

// ---------------------------------------------------------------- the probe goes
wipe();
@unlink($probeLog);
$probeId = one("SELECT extension_id FROM #__extensions WHERE element = 'mxrprobe' AND folder = 'mucronixreviews'");
shell_exec('echo yes| "' . PHP_BINARY . '" "' . $site . '/cli/joomla.php" extension:remove ' . $probeId . ' 2>&1');
check('probe plugin: removed', '0', (string) one("SELECT COUNT(*) FROM #__extensions WHERE element = 'mxrprobe'"));
