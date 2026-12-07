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
check('T5: weighted: one 5 does not come before fifty 4', '7 6 10 8 9', $order('"DESC", "weighted", 5'));
check('T5: the rows of the query stay, with the count of a list', '5 5', inside('$db = Joomla\CMS\Factory::getContainer()->get(Joomla\Database\DatabaseInterface::class);
    $q = $db->createQuery()->select("n.id")->from("(SELECT 6 AS id UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9 UNION ALL SELECT 10) AS n");
    $alias = $service->joinStats($q, "com_test.item", "n.id"); $service->orderByRating($q, $alias, "DESC", "weighted", 5);
    $c = clone $q; $c->clear("select")->clear("order")->select("COUNT(*)");
    echo count($db->setQuery($q)->loadColumn()), " ", $db->setQuery($c)->loadResult();'));
check('T5: no such order', 'refused refused refused refused', trim(inside('$q = Joomla\CMS\Factory::getContainer()->get(Joomla\Database\DatabaseInterface::class)->createQuery()->select("1");
    $alias = $service->joinStats($q, "com_test.item", "1");
    foreach ([["x", "DESC", "average", 0], [$alias, "UP", "average", 0], [$alias, "DESC", "best", 0], [$alias, "DESC", "weighted", 0]] as $a) {
        try { $service->orderByRating($q, ...$a); } catch (InvalidArgumentException $e) { echo "refused "; } }')));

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
