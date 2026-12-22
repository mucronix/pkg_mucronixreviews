<?php

/**
 * The events and the methods of 1.2 for integrations, T7 to T12 of stage 9 of the specification. Included by
 * stage8.inc.php while its probe plugin is there: the probe plays the integration, by its parameters.
 */

$probeSet = function (array $params): void {
    run("UPDATE #__extensions SET params = '" . addslashes(json_encode($params)) . "' WHERE element = 'mxrprobe' AND folder = 'mucronixreviews'");
};
$events = function () use ($probe): array {
    return array_values(array_filter(array_map(fn (string $line) => str_starts_with($line, '{') ? json_decode($line, true) : null, $probe())));
};
$only = fn (array $events, string $name): array => array_values(array_filter($events, fn (array $e): bool => $e['e'] === $name));
$token = '$app->getInput()->post->set(Joomla\CMS\Session\Session::getFormToken(), "1");';
$as    = fn (string $username): string => '$app->loadIdentity($container->get(Joomla\CMS\User\UserFactoryInterface::class)->loadUserByUsername("' . $username . '"));';
$blockOf = fn (int $item) => inside('$app->loadLanguage(); echo $app->bootComponent("com_mucronixreviews")->getBlockRenderer()->renderBody("com_probe.item", ' . $item . ', ["return" => "/"]);');

wipe();
options(['moderation' => 'none', 'allowed_groups' => [2, 8]]);
$probeSet([]);

// ---------------------------------------------------------------- T7: a plugin may refuse
[$status] = $anna8->review(['context' => 'com_probe.item', 'item_id' => 6, 'rating' => 3, 'text' => 'Before']);
check('T7: without a refusal, as before', 200, $status);
rest();

$probeSet(['deny' => 'com_probe.item.6', 'deny_reason' => 'Only for <buyers> & friends']);
@unlink($probeLog);
$html = $blockOf(6);
check('T7: no form, the reason instead, escaped', [false, true, false], [str_contains($html, 'name="rating"'), str_contains($html, 'Only for &lt;buyers&gt; &amp; friends'), str_contains($html, '<buyers>')]);
check('T7: asked with the user', ['e' => 'can', 'object' => 'com_probe.item.6', 'user' => (int) one("SELECT id FROM #__users WHERE username = 'standadmin'")], $only($events(), 'can')[0] ?? null);
$html = $blockOf(8);
check('T7: another object, as before', true, str_contains($html, 'name="rating"'));

[$status, $answer] = $anna8->review(['context' => 'com_probe.item', 'item_id' => 6, 'rating' => 1, 'text' => 'Changed']);
check('T7: the change of an own review refused, with the reason', [403, 'denied', 'Only for <buyers> & friends', '3|Before'], [$status, $answer['error'] ?? null, $answer['message'] ?? null, implode('|', (array) rows("SELECT rating, text FROM #__mucronixreviews_reviews WHERE context = 'com_probe.item' AND item_id = 6")[0])]);
rest();
$boris8 = (new Client())->login('boris');
[$status, $answer] = $boris8->review(['context' => 'com_probe.item', 'item_id' => 6, 'rating' => 1]);
check('T7: a new review refused', [403, 'denied', '0'], [$status, $answer['error'] ?? null, (string) one("SELECT COUNT(*) FROM #__mucronixreviews_reviews WHERE context = 'com_probe.item' AND user_id = {$ids['boris']}")]);
$boris8->request('POST', 'index.php?option=com_mucronixreviews&task=review.save', ['context' => 'com_probe.item', 'item_id' => 6, 'rating' => 2, $boris8->token => 1]);
check('T7: refused without JavaScript too', '0', (string) one("SELECT COUNT(*) FROM #__mucronixreviews_reviews WHERE context = 'com_probe.item' AND user_id = {$ids['boris']}"));
[$status] = $boris8->review(['context' => 'com_probe.item', 'item_id' => 8, 'rating' => 2]);
check('T7: another object, saved', 200, $status);

$probeSet(['deny' => 'com_probe.item.6']);
[$status, $answer] = $boris8->review(['context' => 'com_probe.item', 'item_id' => 6, 'rating' => 1]);
check('T7: no reason, the general text', [403, 'You cannot review this.'], [$status, $answer['message'] ?? null]);
check('T7: no reason, the general text instead of the form', [false, true], [str_contains($blockOf(6), 'name="rating"'), str_contains($blockOf(6), 'You cannot review this.')]);
$guest8 = new Client();
$guest8->get('index.php');
$html = inside('$app->loadLanguage(); $app->loadIdentity(new Joomla\CMS\User\User()); echo $app->bootComponent("com_mucronixreviews")->getBlockRenderer()->renderBody("com_probe.item", 6, ["return" => "/"]);');
check('T7: a guest is still asked to log in', [true, false], [str_contains($html, 'Log in'), str_contains($html, 'You cannot review this.')]);
// A reason with words in [ ] takes the place of the text of a guest (since 1.3.0): the words the link to log in, coming
// back to the page; no bracket left; the rest escaped
$probeSet(['deny' => 'com_probe.item.6', 'deny_reason' => 'Only for <buyers> & friends. Bought it? [Log in] first.']);
$html   = inside('$app->loadLanguage(); $app->loadIdentity(new Joomla\CMS\User\User()); echo $app->bootComponent("com_mucronixreviews")->getBlockRenderer()->renderBody("com_probe.item", 6, ["return" => "/"]);');
$notice = preg_match('~<div class="mxr-notice[^"]*">(.*?)</div>~s', $html, $nm) ? $nm[1] : '';
$link   = preg_match('~<a href="([^"]+)">Log in</a>~', $notice, $lm) ? html_entity_decode($lm[1]) : '';
parse_str((string) parse_url($link, PHP_URL_QUERY), $linkQuery);
check('T7: a guest, a reason with [ ]: the reason instead of the text of a guest, the words a link to log in coming back to the page, no bracket, the rest escaped, no form', ['Only for &lt;buyers&gt; &amp; friends. Bought it? <a href="' . ($lm[1] ?? '') . '">Log in</a> first.', ['com_users', 'login', '/'], false, false, false], [$notice, [$linkQuery['option'] ?? '', $linkQuery['view'] ?? '', base64_decode((string) ($linkQuery['return'] ?? ''))], str_contains($notice, '[') || str_contains($notice, ']'), str_contains($html, 'to leave a review'), str_contains($html, 'name="rating"')]);
$probeSet([]);
rest();

// ---------------------------------------------------------------- T8: the places of the block
wipe();
options(['moderation' => 'none', 'allowed_groups' => [2, 8], 'list_limit' => 1]);

foreach (['anna' => 5, 'boris' => 4] as $name => $rating) {
    run("INSERT INTO #__mucronixreviews_reviews (context, item_id, user_id, username, rating, text, state, created) VALUES ('com_probe.item', 9, {$ids[$name]}, '$name', $rating, 'Text of $name', 1, NOW() - INTERVAL $rating MINUTE)");
}

inside('$service->recalculate("com_probe.item", 9);');
$first  = (int) one("SELECT id FROM #__mucronixreviews_reviews WHERE context = 'com_probe.item' AND item_id = 9 AND user_id = {$ids['boris']}");
$second = (int) one("SELECT id FROM #__mucronixreviews_reviews WHERE context = 'com_probe.item' AND item_id = 9 AND user_id = {$ids['anna']}");
$plain  = $blockOf(9);
$probeSet(['places' => 1]);
$marked = $blockOf(9);
check('T8: the marks in their places', [1, 1, 1, 0], [
    preg_match('~</span>\s*<i data-probe="summary\.after:com_probe\.item\.9"></i>~', $marked),
    preg_match('~</time>\s*<i data-probe="review\.author:' . $first . '"></i>\s*</div>~', $marked),
    preg_match('~</p>\s*<i data-probe="review\.after:' . $first . '"></i>\s*</li>~', $marked),
    substr_count($marked, ':' . $second . '"'),
]);
// The token of the form is that of the session, a new one each time
$token32 = fn (string $html) => preg_replace('~name="[0-9a-f]{32}"~', 'name="token"', $html);
check('T8: without the plugin the block is as it was, byte for byte', $token32($plain), $token32(preg_replace('~<i data-probe="[^"]*"></i>~', '', $marked)));

$guest8->get('index.php?option=com_mucronixreviews&task=list.more&format=json&context=com_probe.item&item_id=9&offset=1');
$more = (string) (json_decode($guest8->body, true)['html'] ?? '');
check('T8: "Show more" has the places of its reviews', [true, true], [str_contains($more, 'data-probe="review.author:' . $second . '"'), str_contains($more, 'data-probe="review.after:' . $second . '"')]);
$probeSet([]);

// ---------------------------------------------------------------- T9: the events of a review
wipe();
options(['moderation' => 'none', 'allowed_groups' => [2, 8]]);
@unlink($probeLog);
[$status] = $anna8->review(['context' => 'com_probe.item', 'item_id' => 3, 'rating' => 4, 'text' => 'First']);
$id = (int) one("SELECT id FROM #__mucronixreviews_reviews WHERE context = 'com_probe.item'");
check('T9: saved by the author: new, under the canonical id', [['e' => 'save', 'origin' => 'site', 'id' => $id, 'item' => 'com_probe.item.1', 'user' => (int) $ids['anna'], 'new' => true, 'previous' => null, 'state' => 1, 'rating' => 4, 'note' => null]], $only($events(), 'save'));
rest();
@unlink($probeLog);
$anna8->review(['context' => 'com_probe.item', 'item_id' => 1, 'rating' => 2, 'text' => 'First']);
check('T9: changed by the author', [['site', $id, false, 1, 2]], array_map(fn ($e) => [$e['origin'], $e['id'], $e['new'], $e['previous'], $e['rating']], $only($events(), 'save')));

$probeSet(['form' => 1]);
$admin8->get("administrator/index.php?option=com_mucronixreviews&task=review.edit&id=$id");
@unlink($probeLog);
$admin8->request('POST', "administrator/index.php?option=com_mucronixreviews&layout=edit&id=$id", ['task' => 'review.save', 'jform' => ['id' => $id, 'rating' => '3', 'text' => 'First', 'state' => '0', 'probe_note' => 'Answer <b>here</b>'], $admin8->token => 1]);
check('T9: saved by a moderator, with the field of the plugin', [['admin', $id, false, 1, 0, 3, 'Answer <b>here</b>']], array_map(fn ($e) => [$e['origin'], $e['id'], $e['new'], $e['previous'], $e['state'], $e['rating'], $e['note']], $only($events(), 'save')));
$probeSet([]);

// Moved: the reviews of 21 to 22, one dropped for a later review of its author
run("INSERT INTO #__mucronixreviews_reviews (context, item_id, user_id, username, rating, state, created) VALUES
    ('com_probe.item', 21, {$ids['anna']}, 'anna', 5, 1, '2026-01-01 10:00:00'),
    ('com_probe.item', 22, {$ids['anna']}, 'anna', 2, 1, '2026-02-01 10:00:00'),
    ('com_probe.item', 21, {$ids['boris']}, 'boris', 4, 0, '2026-01-01 10:00:00')");
$old  = (int) one("SELECT id FROM #__mucronixreviews_reviews WHERE item_id = 21 AND user_id = {$ids['anna']}");
$went = (int) one("SELECT id FROM #__mucronixreviews_reviews WHERE item_id = 21 AND user_id = {$ids['boris']}");
@unlink($probeLog);
inside('$service->moveReviews("com_probe.item", 21, 22);');
check('T9: moved: the review that went and the review that moved', [[['e' => 'delete', 'ids' => [$old], 'items' => ['com_probe.item.21']]], [['move', $went, 'com_probe.item.22', false, 0]]], [$only($events(), 'delete'), array_map(fn ($e) => [$e['origin'], $e['id'], $e['item'], $e['new'], $e['previous']], $only($events(), 'save'))]);

// Moved with moderation (since 1.3.0): the later review on moderation becomes the change of the published one there,
// its row goes and is told once, as one deleted; the published one with its change is not saved again
run("INSERT INTO #__mucronixreviews_reviews (context, item_id, user_id, username, rating, text, state, created) VALUES
    ('com_probe.item', 26, {$ids['anna']}, 'anna', 5, 'Published', 1, '2026-01-01 10:00:00'),
    ('com_probe.item', 25, {$ids['anna']}, 'anna', 2, 'Waiting', 0, '2026-02-01 10:00:00'),
    ('com_probe.item', 25, {$ids['boris']}, 'boris', 4, NULL, 1, '2026-01-01 10:00:00')");
$folded = (int) one("SELECT id FROM #__mucronixreviews_reviews WHERE item_id = 25 AND user_id = {$ids['anna']}");
$went   = (int) one("SELECT id FROM #__mucronixreviews_reviews WHERE item_id = 25 AND user_id = {$ids['boris']}");
@unlink($probeLog);
inside('$service->moveReviews("com_probe.item", 25, 26);');
check('T9: moved with moderation: the review gone into a change told once as deleted, the review that moved', [[['e' => 'delete', 'ids' => [$folded], 'items' => ['com_probe.item.25']]], [['move', $went, 'com_probe.item.26', false, 1]]], [$only($events(), 'delete'), array_map(fn ($e) => [$e['origin'], $e['id'], $e['item'], $e['new'], $e['previous']], $only($events(), 'save'))]);

// Deleted, however
$deletedBy = function (string $code) use ($probeLog, $events, $only): array {
    @unlink($probeLog);
    inside($code);

    return array_merge(...array_map(fn ($e) => $e['ids'], $only($events(), 'delete')) ?: [[]]);
};
$all = fn (string $where) => array_map('intval', array_column(rows("SELECT id FROM #__mucronixreviews_reviews WHERE $where ORDER BY id"), 'id'));
$one = $all("context = 'com_probe.item' AND item_id = 22");
check('T9: deleted by an administrator', $one, $deletedBy('$service->deleteReviews(' . var_export($one, true) . ');'));
run("INSERT INTO #__mucronixreviews_reviews (context, item_id, user_id, username, rating, state, created) VALUES ('com_probe.item', 23, NULL, 'a', 5, -2, NOW()), ('com_probe.item', 23, NULL, 'b', 4, 1, NOW())");
$both    = $all("context = 'com_probe.item' AND item_id = 23");
$trashed = $all("context = 'com_probe.item' AND item_id = 23 AND state = -2");
check('T9: deleted from the trash: only those in it', $trashed, $deletedBy('$service->deleteTrashed(' . var_export($both, true) . ');'));
check('T9: deleted with the object', array_values(array_diff($both, $trashed)), $deletedBy('$service->deleteByItem("com_probe.item", 23);'));
check('T9: nothing deleted, nothing told', [], $deletedBy('$service->deleteByItem("com_probe.item", 23);'));
$dina = user('dina9', 2);
run("INSERT INTO #__mucronixreviews_reviews (context, item_id, user_id, username, rating, state, created) VALUES ('com_probe.item', 24, $dina, 'dina9', 5, 1, NOW()), ('com_probe.item', 25, $dina, 'dina9', 3, 1, NOW())");
$hers = $all("user_id = $dina");
options(['moderation' => 'none', 'allowed_groups' => [2, 8], 'user_delete' => 'delete']);
@unlink($probeLog);
cli('user:delete --username=dina9');
check('T9: deleted with the user', $hers, array_merge(...array_map(fn ($e) => $e['ids'], $only($events(), 'delete')) ?: [[]]));
options(['moderation' => 'none', 'allowed_groups' => [2, 8]]);

// A change that fails is undone, and nobody is told of it: neither saved nor deleted
wipe();
run("INSERT INTO #__mucronixreviews_reviews (context, item_id, user_id, username, rating, text, state, created) VALUES
    ('com_probe.item', 31, {$ids['anna']}, 'anna', 5, 'Older', 1, '2026-01-01 10:00:00'),
    ('com_probe.item', 32, {$ids['anna']}, 'anna', 2, 'Later', 1, '2026-02-01 10:00:00'),
    ('com_probe.item', 31, {$ids['boris']}, 'boris', 4, 'Moving', 1, '2026-01-01 10:00:00')");
inside('$service->recalculateAll();');
$kept = rows('SELECT id, item_id, rating, text FROM #__mucronixreviews_reviews ORDER BY id');
// The user of the stand may not make triggers while the binary log is on: root of the stand's own server does
$root = new mysqli('127.0.0.1', 'root', '', 'stand', 33998);
$root->query('DROP TRIGGER IF EXISTS st_mxr_refuse');
$root->query("CREATE TRIGGER st_mxr_refuse BEFORE UPDATE ON st_mucronixreviews_reviews FOR EACH ROW BEGIN IF NEW.item_id = 32 OR NEW.text = 'refuse me' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'refused by the stand'; END IF; END");
@unlink($probeLog);
$moved   = inside('try { $service->moveReviews("com_probe.item", 31, 32); } catch (Throwable $e) { echo $e->getMessage(); }');
$changed = inside('try { $service->updateReview(' . (int) $kept[0]['id'] . ', 3, "refuse me", null, ["probe_note" => "x"]); } catch (Throwable $e) { echo $e->getMessage(); }');
$root->query('DROP TRIGGER IF EXISTS st_mxr_refuse');
$root->close();
check('rollback: the move and the change fail', [true, true], [str_contains($moved, 'refused by the stand'), str_contains($changed, 'refused by the stand')]);
check('rollback: the reviews are as they were, nothing told', [$kept, [], []], [rows('SELECT id, item_id, rating, text FROM #__mucronixreviews_reviews ORDER BY id'), $only($events(), 'save'), $only($events(), 'delete')]);

// ---------------------------------------------------------------- T10: the reply of a moderator
wipe();
run("INSERT INTO #__mucronixreviews_reviews (context, item_id, user_id, username, rating, text, state, created) VALUES ('com_probe.item', 26, {$ids['anna']}, 'anna', 4, 'Asked', 1, NOW())");
$id    = (int) one("SELECT id FROM #__mucronixreviews_reviews WHERE item_id = 26");
$adminId = (int) one("SELECT id FROM #__users WHERE username = 'standadmin'");
$reply = fn () => rows("SELECT reply, reply_created IS NOT NULL AS dated FROM #__mucronixreviews_reviews WHERE id = $id")[0];
$tryReply = fn (string $before, int $userId, string $text = 'Thanks') => trim(inside($before . 'try { $service->saveReply(' . $id . ', ' . $userId . ', ' . var_export($text, true) . '); echo "saved"; } catch (Throwable $e) { echo get_class($e), ":", $e->getMessage(); }'));

foreach ([
    'a user without the right' => [$as('anna') . $token, $ids['anna']],
    'a guest'                  => ['$app->loadIdentity(new Joomla\CMS\User\User());' . $token, 0],
    'the id of another user'   => [$token, $ids['anna']],
    'without the token'        => ['', $adminId],
] as $name => [$before, $userId]) {
    check("T10: refused: $name", [true, ['reply' => null, 'dated' => '0']], [str_contains($tryReply($before, $userId), 'ReviewException'), $reply()]);
}

check('T10: refused: an empty text', true, str_contains($tryReply($token, $adminId, ' <b> </b> '), 'ReviewException'));
check('T10: refused: a text too long', true, str_contains($tryReply($token, $adminId, str_repeat('x', 16001)), 'ReviewException'));
@unlink($probeLog);
check('T10: saved by a moderator, the tags gone', ['saved', ['reply' => 'Thanks a lot', 'dated' => '1']], [$tryReply($token, $adminId, 'Thanks <b>a lot</b>'), $reply()]);
run("UPDATE #__mucronixreviews_reviews SET reply_created = reply_created - INTERVAL 1 DAY WHERE id = $id");
$dated = one("SELECT reply_created FROM #__mucronixreviews_reviews WHERE id = $id");
check('T10: changed, the date of the first reply stays', ['saved', 'Again', $dated], [$tryReply($token, $adminId, 'Again'), one("SELECT reply FROM #__mucronixreviews_reviews WHERE id = $id"), one("SELECT reply_created FROM #__mucronixreviews_reviews WHERE id = $id")]);
check('T10: the event, first only for the first reply', [[$id, true, 'Thanks a lot', true], [$id, false, 'Again', true]], array_map(fn ($e) => [$e['id'], $e['first'], $e['reply'], $e['created']], $only($events(), 'reply')));
check('T10: the review itself stays', '4|Asked|1', implode('|', (array) rows("SELECT rating, text, state FROM #__mucronixreviews_reviews WHERE id = $id")[0]));
check('T10: deleted by a moderator', ['deleted', ['reply' => null, 'dated' => '0']], [trim(inside($token . '$service->deleteReply(' . $id . ', ' . $adminId . '); echo "deleted";')), $reply()]);
$tryReply($token, $adminId, 'Once more');
check('T10: refused to delete: a user without the right', [true, 'Once more'], [str_contains(inside($as('anna') . $token . 'try { $service->deleteReply(' . $id . ', ' . $ids['anna'] . '); } catch (Throwable $e) { echo get_class($e); }'), 'ReviewException'), one("SELECT reply FROM #__mucronixreviews_reviews WHERE id = $id")]);

// ---------------------------------------------------------------- T10: the mark of a reply the author changed the review after (since 1.3.0)
// Every way a rating or a text of the author becomes the published one: saved by the author, a change taken from the
// list or in the form; a moderator alone, a change that waits or is rejected never marks. No text is NULL or empty,
// both the same; no reply is NULL or empty, both the same.
wipe();
options(['moderation' => 'none', 'allowed_groups' => [2, 8]]);
$sqlOf = fn ($v): string => $v === null ? 'NULL' : "'" . $GLOBALS['db']->real_escape_string((string) $v) . "'";
/** A review of a user on an object, as given, with a reply unless said; its id */
$put = function (array $set, int $item = 1, string $user = 'anna') use ($ids, $sqlOf): int {
    run("DELETE FROM #__mucronixreviews_reviews WHERE context = 'com_probe.item' AND item_id = $item AND user_id = {$ids[$user]}");
    $row = ['context' => 'com_probe.item', 'item_id' => $item, 'user_id' => $ids[$user], 'username' => $user]
        + $set + ['rating' => 4, 'text' => 'Said', 'state' => 1, 'created' => '2026-01-01 10:00:00', 'reply' => 'Thanks', 'reply_created' => '2026-01-02 10:00:00', 'reply_outdated' => 0];
    run('INSERT INTO #__mucronixreviews_reviews (' . implode(', ', array_keys($row)) . ') VALUES (' . implode(', ', array_map($sqlOf, $row)) . ')');

    return (int) one("SELECT id FROM #__mucronixreviews_reviews WHERE context = 'com_probe.item' AND item_id = $item AND user_id = {$ids[$user]}");
};
$markOf = fn (int $id): array => array_map(fn ($v) => $v === null ? null : (string) $v, rows("SELECT reply_outdated, rating, text, reply, reply_created FROM #__mucronixreviews_reviews WHERE id = $id")[0] ?? []);
$waits  = ['pending_rating' => 4, 'pending_text' => 'Said more', 'pending_created' => '2026-01-03 10:00:00'];

// Saved by the author (moderation none: published at once)
$byAuthor = function (array $stored, int $rating, string $text) use ($put, $anna8, $markOf): array {
    $id       = $put($stored);
    [$status] = $anna8->review(['context' => 'com_probe.item', 'item_id' => 1, 'rating' => $rating, 'text' => $text]);

    return [$status, $markOf($id)['reply_outdated'] ?? 'gone'];
};
foreach ([
    'another rating'                        => [[], 3, 'Said', '1'],
    'nothing changed'                       => [[], 4, 'Said', '0'],
    'a text in letters of another case'     => [[], 4, 'said', '1'],
    'stars only, then a text'               => [['text' => null], 4, 'Now words', '1'],
    'a text, then taken away'               => [[], 4, '', '1'],
    'stars only stored as NULL, saved empty' => [['text' => null], 4, '', '0'],
    'stars only stored empty, saved empty'  => [['text' => ''], 4, '', '0'],
    'no reply (NULL)'                       => [['reply' => null, 'reply_created' => null], 3, 'Said', '0'],
    'no reply (empty)'                      => [['reply' => '', 'reply_created' => null], 3, 'Said', '0'],
    'marked before, saved unchanged'        => [['reply_outdated' => 1], 4, 'Said', '1'],
] as $name => [$stored, $rating, $text, $mark]) {
    check("T10 mark: saved by the author: $name", [200, $mark], $byAuthor($stored, $rating, $text));
}

options(['moderation' => 'all', 'allowed_groups' => [2, 8]]);
$id = $put([]);
$anna8->review(['context' => 'com_probe.item', 'item_id' => 1, 'rating' => 2, 'text' => 'Said other']);
check('T10 mark: saved by the author, the change waits: no mark yet', ['0', '4', 'Said', '2', 'Said other'], [$markOf($id)['reply_outdated'], $markOf($id)['rating'], $markOf($id)['text'], (string) one("SELECT pending_rating FROM #__mucronixreviews_reviews WHERE id = $id"), (string) one("SELECT pending_text FROM #__mucronixreviews_reviews WHERE id = $id")]);
options(['moderation' => 'none', 'allowed_groups' => [2, 8]]);

// A change taken from the list (Publish, Reject)
$fromList = function (array $stored, string $task) use ($put, $admin8, $markOf, $waits): array {
    $id = $put($stored + $waits);
    action($admin8, $task, [$id]);

    return [$markOf($id)['reply_outdated'], (string) one("SELECT pending_created IS NULL FROM #__mucronixreviews_reviews WHERE id = $id")];
};
foreach ([
    'another text'                          => [['pending_text' => 'Said more'], 'publish', '1'],
    'another rating, the same text'         => [['pending_rating' => 2, 'pending_text' => 'Said'], 'publish', '1'],
    'a text in letters of another case'     => [['pending_text' => 'said'], 'publish', '1'],
    'stars only, then a text'               => [['text' => null, 'pending_text' => 'Words'], 'publish', '1'],
    'a text, then taken away'               => [['pending_text' => null], 'publish', '1'],
    'stars only, NULL and empty the same'   => [['text' => null, 'pending_text' => ''], 'publish', '0'],
    'rejected'                              => [[], 'reject', '0'],
    'no reply (NULL)'                       => [['reply' => null, 'reply_created' => null], 'publish', '0'],
    'no reply (empty)'                      => [['reply' => '', 'reply_created' => null], 'publish', '0'],
] as $name => [$stored, $task, $mark]) {
    check("T10 mark: a change taken from the list: $name", [$mark, '1'], $fromList($stored, $task));
}

// A change taken in the form: the author's change is compared, not the text as the moderator corrected it
$inForm = function (array $stored, array $fields) use ($put, $admin8, $markOf): array {
    $id = $put($stored);
    $admin8->get("administrator/index.php?option=com_mucronixreviews&task=review.edit&id=$id");
    $admin8->request('POST', "administrator/index.php?option=com_mucronixreviews&layout=edit&id=$id", ['task' => 'review.save', 'jform' => $fields + ['id' => $id, 'state' => '1', 'pending_created' => (string) one("SELECT pending_created FROM #__mucronixreviews_reviews WHERE id = $id")], $admin8->token => 1]);
    $admin8->get("administrator/index.php?option=com_mucronixreviews&task=review.cancel&id=$id");
    $row = $markOf($id);

    return [$row['reply_outdated'], $row['rating'], $row['text'], (string) one("SELECT pending_created IS NULL FROM #__mucronixreviews_reviews WHERE id = $id")];
};
foreach ([
    'another text, corrected back to the published one' => [$waits, ['rating' => '4', 'text' => 'Said'], ['1', '4', 'Said', '1']],
    'another rating, the same text'         => [['pending_rating' => 2, 'pending_text' => 'Said'] + $waits, ['rating' => '2', 'text' => 'Said'], ['1', '2', 'Said', '1']],
    'stars only, then a text'               => [['text' => null, 'pending_text' => 'Words'] + $waits, ['rating' => '4', 'text' => 'Words'], ['1', '4', 'Words', '1']],
    'a text, then taken away'               => [['pending_text' => null] + $waits, ['rating' => '4', 'text' => ''], ['1', '4', null, '1']],
    'NULL and empty the same, the moderator wrote a text' => [['text' => null, 'pending_text' => ''] + $waits, ['rating' => '4', 'text' => 'Fixed'], ['0', '4', 'Fixed', '1']],
    'rejected'                              => [$waits, ['rating' => '4', 'text' => 'Said more', 'state' => '-1'], ['0', '4', 'Said', '1']],
    'no change waits, the moderator changes the text' => [[], ['rating' => '3', 'text' => 'Corrected'], ['0', '3', 'Corrected', '1']],
] as $name => [$stored, $fields, $expected]) {
    check("T10 mark: in the form: $name", $expected, $inForm($stored, $fields));
}

// The reply saved again or deleted: the mark goes, the date of the first reply stays
$id = $put(['reply_outdated' => 1]);
trim(inside($token . '$service->saveReply(' . $id . ', ' . $adminId . ', "Thanks");'));
check('T10 mark: the same reply saved again: the mark goes, the date stays', ['0', 'Thanks', '2026-01-02 10:00:00'], [$markOf($id)['reply_outdated'], $markOf($id)['reply'], $markOf($id)['reply_created']]);
$id = $put(['reply_outdated' => 1]);
trim(inside($token . '$service->deleteReply(' . $id . ', ' . $adminId . ');'));
check('T10 mark: the reply deleted: no reply, no mark', ['0', null, null], [$markOf($id)['reply_outdated'], $markOf($id)['reply'], $markOf($id)['reply_created']]);

// Replaced by an import: the reply stays, marked when the rating or the text is another
$imported = function (array $stored, array $row) use ($put, $ids, $markOf): array {
    $id = $put($stored);
    inside('$service->importReviews("com_probe.item", [' . var_export($row + ['item_id' => 1, 'user_id' => $ids['anna'], 'username' => 'anna', 'created' => '2026-06-01 10:00:00'], true) . ']);');

    return [$markOf($id)['reply_outdated'], $markOf($id)['reply']];
};
check('T10 mark: replaced by an import with another text', ['1', 'Thanks'], $imported([], ['rating' => 4, 'text' => 'Imported']));
check('T10 mark: replaced by an import with the same rating and text', ['0', 'Thanks'], $imported([], ['rating' => 4, 'text' => 'Said']));
check('T10 mark: replaced by an import, stars only, NULL and empty the same', ['0', 'Thanks'], $imported(['text' => null], ['rating' => 4, 'text' => '']));
check('T10 mark: replaced by an import, an empty reply is none', ['0', ''], $imported(['reply' => '', 'reply_created' => null], ['rating' => 2, 'text' => 'Imported']));

// Two objects joined (moveReviews): a review that stays without a reply takes the reply of the one that goes, with its
// date; nobody is told of a reply, no email
wipe();
@unlink($probeLog);
$moved = function (array $from, array $to) use ($put, $markOf): array {
    $put($from, 31);
    $kept = $put($to, 32);
    inside('$service->moveReviews("com_probe.item", 31, 32);');
    $id = (int) one("SELECT id FROM #__mucronixreviews_reviews WHERE context = 'com_probe.item' AND item_id = 32");

    return [$id === $kept ? 'the one there' : 'the one moved', (int) one("SELECT COUNT(*) FROM #__mucronixreviews_reviews WHERE context = 'com_probe.item' AND item_id IN (31, 32)"), $markOf($id)];
};
$replyOf = fn (string $outdated, string $rating, ?string $text, string $reply = 'Thanks', string $date = '2026-01-02 10:00:00'): array => ['reply_outdated' => $outdated, 'rating' => $rating, 'text' => $text, 'reply' => $reply, 'reply_created' => $date];
foreach ([
    'the later published, the reply only on the earlier, another text' => [['text' => 'Old words', 'rating' => 5], ['text' => 'New words', 'created' => '2026-02-01 10:00:00', 'reply' => null, 'reply_created' => null], ['the one there', 1, $replyOf('1', '4', 'New words')]],
    'the same rating and text: the mark of the reply as it was'       => [['reply_outdated' => 1], ['created' => '2026-02-01 10:00:00', 'reply' => null, 'reply_created' => null], ['the one there', 1, $replyOf('1', '4', 'Said')]],
    'the same rating and text, no mark'                               => [[], ['created' => '2026-02-01 10:00:00', 'reply' => null, 'reply_created' => null], ['the one there', 1, $replyOf('0', '4', 'Said')]],
    'stars only on both, NULL and empty the same'                     => [['text' => null], ['text' => '', 'created' => '2026-02-01 10:00:00', 'reply' => null, 'reply_created' => null], ['the one there', 1, $replyOf('0', '4', '')]],
    'a reply on both: the one that stays keeps its own'               => [['reply' => 'Gone reply'], ['created' => '2026-02-01 10:00:00', 'reply' => 'Mine', 'reply_created' => '2026-02-02 10:00:00'], ['the one there', 1, $replyOf('0', '4', 'Said', 'Mine', '2026-02-02 10:00:00')]],
    'the later rejected goes, its reply to the published one'         => [['text' => 'Later', 'state' => -1, 'created' => '2026-02-01 10:00:00'], ['reply' => null, 'reply_created' => null], ['the one there', 1, $replyOf('1', '4', 'Said')]],
    'the later on moderation becomes the change, its reply to the published one' => [['text' => 'Waiting', 'state' => 0, 'rating' => 2, 'created' => '2026-02-01 10:00:00'], ['text' => 'Published', 'rating' => 5, 'reply' => null, 'reply_created' => null], ['the one there', 1, $replyOf('1', '5', 'Published')]],
    'the later on moderation with the same text: its rating at once, the reply of the published one marked' => [['state' => 0, 'rating' => 2, 'reply' => null, 'reply_created' => null, 'created' => '2026-02-01 10:00:00'], ['rating' => 5], ['the one there', 1, $replyOf('1', '2', 'Said')]],
    'the later on moderation, the published one has the reply: no mark until the change is taken' => [['text' => 'Waiting', 'state' => 0, 'rating' => 2, 'reply' => null, 'reply_created' => null, 'created' => '2026-02-01 10:00:00'], ['text' => 'Published', 'rating' => 5], ['the one there', 1, $replyOf('0', '5', 'Published')]],
] as $name => [$from, $to, $expected]) {
    check("T10 mark: joined: $name", $expected, $moved($from, $to));
}
$kept = (int) one("SELECT id FROM #__mucronixreviews_reviews WHERE context = 'com_probe.item' AND item_id = 32");
action($admin8, 'publish', [$kept]);
check('T10 mark: joined, the change taken then: marked', $replyOf('1', '2', 'Waiting'), $markOf($kept));
check('T10 mark: joined: nobody told of a reply (no email)', [], $only($events(), 'reply'));

// ---------------------------------------------------------------- T11: import
wipe();
// An account of its own: the run deletes some of the others before
$vera9 = user('vera9', 2);
options(['moderation' => 'all', 'allowed_groups' => [2, 8], 'daily_limit' => 1, 'links' => 'forbid', 'text_mode' => 'required', 'text_min' => '50']);
run("INSERT INTO #__mucronixreviews_reviews (context, item_id, user_id, username, rating, text, state, created, moderator_modified) VALUES
    ('com_probe.item', 1, {$ids['anna']}, 'anna', 2, 'Old here', 1, '2026-03-01 10:00:00', '2026-03-02 10:00:00'),
    ('com_probe.item', 4, {$ids['boris']}, 'boris', 2, 'Newer here', 1, '2026-03-01 10:00:00', NULL)");
inside('$service->recalculate("com_probe.item", 1); $service->recalculate("com_probe.item", 4);');
$rows = [
    'guest'    => ['item_id' => 2, 'user_id' => null, 'username' => 'Guest buyer', 'rating' => 5, 'text' => 'Fine <b>see</b> https://example.com', 'created' => '2026-01-05 12:00:00'],
    'account'  => ['item_id' => 40, 'user_id' => $vera9, 'username' => 'Vera Full', 'rating' => 3, 'text' => '', 'created' => '2026-01-06 12:00:00', 'state' => 0],
    'replaces' => ['item_id' => 3, 'user_id' => $ids['anna'], 'username' => 'Anna', 'rating' => 4, 'text' => 'New there', 'created' => '2026-04-01 10:00:00'],
    'older'    => ['item_id' => 5, 'user_id' => $ids['boris'], 'username' => 'Boris', 'rating' => 5, 'text' => 'Old there', 'created' => '2026-02-01 10:00:00'],
    'rating'   => ['item_id' => 1, 'user_id' => null, 'username' => 'x', 'rating' => 6, 'created' => '2026-01-01'],
    'future'   => ['item_id' => 1, 'user_id' => null, 'username' => 'x', 'rating' => 4, 'created' => '2099-01-01'],
    'no date'  => ['item_id' => 1, 'user_id' => null, 'username' => 'x', 'rating' => 4],
    // since 1.3.0: the zero date of MySQL and a day the month has not are not dates (PHP takes them for other days)
    'zero date' => ['item_id' => 1, 'user_id' => null, 'username' => 'x', 'rating' => 4, 'created' => '0000-00-00 00:00:00'],
    'no day'   => ['item_id' => 1, 'user_id' => null, 'username' => 'x', 'rating' => 4, 'created' => '2026-02-30 10:00:00'],
    'gone'     => ['item_id' => 1, 'user_id' => 999999, 'username' => 'x', 'rating' => 4, 'created' => '2026-01-01'],
    'item'     => ['item_id' => 0, 'user_id' => null, 'username' => 'x', 'rating' => 4, 'created' => '2026-01-01'],
    'state'    => ['item_id' => 1, 'user_id' => null, 'username' => 'x', 'rating' => 4, 'created' => '2026-01-01', 'state' => 7],
    'long'     => ['item_id' => 1, 'user_id' => null, 'username' => 'x', 'rating' => 4, 'created' => '2026-01-01', 'text' => str_repeat('y', 16001)],
];
@unlink($probeLog);
$result = json_decode(inside('echo json_encode($service->importReviews("com_probe.item", ' . var_export($rows, true) . '));'), true);
$idOf   = fn (string $where) => (int) one("SELECT id FROM #__mucronixreviews_reviews WHERE context = 'com_probe.item' AND $where");
check('T11: the result of every row, in their order', [
    'guest'    => ['id' => $idOf("username = 'Guest buyer'"), 'result' => 'added', 'reason' => ''],
    'account'  => ['id' => $idOf("user_id = {$vera9}"), 'result' => 'added', 'reason' => ''],
    'replaces' => ['id' => $idOf("user_id = {$ids['anna']}"), 'result' => 'replaced', 'reason' => ''],
    'older'    => ['id' => $idOf("user_id = {$ids['boris']}"), 'result' => 'skipped', 'reason' => 'older'],
    'rating'   => ['id' => null, 'result' => 'skipped', 'reason' => 'rating'],
    'future'   => ['id' => null, 'result' => 'skipped', 'reason' => 'date'],
    'no date'  => ['id' => null, 'result' => 'skipped', 'reason' => 'date'],
    'zero date' => ['id' => null, 'result' => 'skipped', 'reason' => 'date'],
    'no day'   => ['id' => null, 'result' => 'skipped', 'reason' => 'date'],
    'gone'     => ['id' => null, 'result' => 'skipped', 'reason' => 'user'],
    'item'     => ['id' => null, 'result' => 'skipped', 'reason' => 'item'],
    'state'    => ['id' => null, 'result' => 'skipped', 'reason' => 'state'],
    'long'     => ['id' => null, 'result' => 'skipped', 'reason' => 'text_long'],
], $result);
check('T11: the rows as they are kept: canonical ids, the username of the account, no tags, the limit and the moderation do not count', [
    ['item_id' => '1', 'user_id' => null, 'username' => 'Guest buyer', 'rating' => '5', 'text' => 'Fine see https://example.com', 'state' => '1', 'created' => '2026-01-05 12:00:00', 'modified' => null],
    ['item_id' => '40', 'user_id' => (string) $vera9, 'username' => 'vera9', 'rating' => '3', 'text' => null, 'state' => '0', 'created' => '2026-01-06 12:00:00', 'modified' => null],
    ['item_id' => '1', 'user_id' => (string) $ids['anna'], 'username' => 'anna', 'rating' => '4', 'text' => 'New there', 'state' => '1', 'created' => '2026-04-01 10:00:00', 'modified' => null],
    ['item_id' => '4', 'user_id' => (string) $ids['boris'], 'username' => 'boris', 'rating' => '2', 'text' => 'Newer here', 'state' => '1', 'created' => '2026-03-01 10:00:00', 'modified' => null],
], rows("SELECT item_id, user_id, username, rating, text, state, created, modified FROM #__mucronixreviews_reviews WHERE context = 'com_probe.item' ORDER BY FIELD(username, 'Guest buyer', 'vera9', 'anna', 'boris')"));
check('T11: a replaced review is no longer the one a moderator changed', null, one("SELECT moderator_modified FROM #__mucronixreviews_reviews WHERE context = 'com_probe.item' AND user_id = {$ids['anna']}"));
$counted = [stats(1, 'com_probe.item'), stats(4, 'com_probe.item'), stats(40, 'com_probe.item')];
inside('foreach ([1, 4, 40] as $i) { $service->recalculate("com_probe.item", $i); }');
check('T11: the statistics are those recalculated', [stats(1, 'com_probe.item'), stats(4, 'com_probe.item'), stats(40, 'com_probe.item')], $counted);
check('T11: the event of every review written', [['import', true, null], ['import', true, null], ['import', false, 1]], array_map(fn ($e) => [$e['origin'], $e['new'], $e['previous']], $only($events(), 'save')));
check('T11: a type nobody registered', true, str_contains(inside('try { $service->importReviews("com_gone.item", []); } catch (Throwable $e) { echo get_class($e); }'), 'ReviewException'));

// ---------------------------------------------------------------- T12: the names of reviews without an account
options(['moderation' => 'none', 'allowed_groups' => [2, 8], 'schema_contexts' => ['com_probe.item']]);
run("INSERT INTO #__mucronixreviews_reviews (context, item_id, user_id, username, rating, text, state, created) VALUES ('com_probe.item', 1, NULL, 'gone account', 3, 'Was here', 1, '2026-01-04 12:00:00')");
$probeSet(['sign' => 'Guest buyer']);
@unlink($probeLog);
$authors = inside('echo implode("|", array_map(fn ($r) => $r->author, $service->getReviews("com_probe.item", 1)));');
check('T12: the list: signed, the deleted account as before, the others as they are', 'anna|Signed Guest buyer|gone account', $authors);
check('T12: one event for the list, only the reviews without an account', [[$idOf("username = 'Guest buyer'"), $idOf("username = 'gone account'")]], array_map(fn ($e) => $e['ids'], $only($events(), 'names')));
$list = $admin8->get('administrator/index.php?option=com_mucronixreviews&view=reviews&filter[search]=&list[limit]=100');
check('T12: the list of the administrator', [1, 1], [
    preg_match('~Signed Guest buyer\s*</td>~', $list),
    preg_match('~gone account\s*<div class="text-muted">account deleted</div>~', $list),
]);
$schema = json_decode(inside('$app->loadLanguage(); echo json_encode($app->bootComponent("com_mucronixreviews")->getSchemaBuilder()->getRatingSchema("com_probe.item", 1, \'<span data-mxr-summary="com_probe.item.1"></span><ol data-mxr-list="com_probe.item.1"></ol>\'));'), true);
// the edit form of the administrator asks the plugins as the list does (since 1.3.0)
$authorInForm9 = function (int $id) use ($admin8): string {
    $body = $admin8->get("administrator/index.php?option=com_mucronixreviews&task=review.edit&id=$id");
    $admin8->get('administrator/index.php?option=com_mucronixreviews&task=review.cancel');

    return preg_match('~<dt>Author</dt>\s*<dd class="text-break">(.*?)</dd>~s', $body, $m) ? trim(preg_replace('~\s+~', ' ', strip_tags($m[1]))) : 'no author in the form';
};
check('T12: the edit form: signed without the mark of a deleted account, the deleted account with it, an account as it is', ['Signed Guest buyer', 'gone account (account deleted)', 'anna'], [
    $authorInForm9($idOf("username = 'Guest buyer'")), $authorInForm9($idOf("username = 'gone account'")), $authorInForm9($idOf("user_id = {$ids['anna']}")),
]);
check('T12: the markup', ['New there' => 'anna', 'Fine see https://example.com' => 'Signed Guest buyer', 'Was here' => 'gone account'], array_column(array_map(fn ($r) => ['t' => $r['reviewBody'], 'a' => $r['author']['name']], $schema['review'] ?? []), 'a', 't'));
$probeSet([]);
check('T12: without the plugin, as before', 'anna|Guest buyer|gone account', inside('echo implode("|", array_map(fn ($r) => $r->author, $service->getReviews("com_probe.item", 1)));'));
check('T12: the edit form without the plugin, as before: the username kept and the mark of a deleted account', 'Guest buyer (account deleted)', $authorInForm9($idOf("username = 'Guest buyer'")));
options([]);

// ---------------------------------------------------------------- T13: changed by a moderator
wipe();
options(['moderation' => 'none', 'allowed_groups' => [2, 8], 'date_format' => 'Y-m-d']);
$anna8->review(['context' => 'com_probe.item', 'item_id' => 11, 'rating' => 4, 'text' => 'Author text']);
$id     = (int) one("SELECT id FROM #__mucronixreviews_reviews WHERE context = 'com_probe.item' AND item_id = 11");
$marks  = fn () => one("SELECT CONCAT(COALESCE(moderator_modified, '-'), '|', COALESCE(modified, '-')) FROM #__mucronixreviews_reviews WHERE id = $id");
$update = fn (int $rating, string $text, ?int $state = null) => inside('$service->updateReview(' . $id . ', ' . $rating . ', ' . var_export($text, true) . ', ' . var_export($state, true) . ');');
$mark   = '~<p class="mxr-review__moderated">Changed by a moderator <time datetime="[0-9T:+-]+">\d{4}-\d{2}-\d{2}</time></p>~';

$update(2, 'Author text', 0);
$update(2, 'Author <b>text</b>', 1);
check('T13: a moderator changed the rating, the state, the tags only: no mark', '-|-', $marks());
check('T13: no mark in the block', 0, preg_match($mark, $blockOf(11)));

$update(3, 'Text of the moderator');
[$moderated, $modified] = explode('|', $marks());
check('T13: a moderator changed the text: the date, the time of the author stays', [true, '-'], [$moderated !== '-', $modified]);
check('T13: the mark under the text, in the format of the date', 1, preg_match('~<p class="mxr-review__text">Text of the moderator</p>\s*' . trim($mark, '~') . '~', $blockOf(11)));
$admin8->get("administrator/index.php?option=com_mucronixreviews&task=review.edit&id=$id");
check('T13: the date in the form of the administrator, not a field', [1, false], [preg_match('~<dt>Changed by a Moderator</dt>\s*<dd>[^<]+</dd>~', $admin8->body), str_contains($admin8->body, 'jform[moderator_modified]')]);
$admin8->get('administrator/index.php?option=com_mucronixreviews&task=review.cancel');

rest();
$anna8->review(['context' => 'com_probe.item', 'item_id' => 11, 'rating' => 5, 'text' => 'Text of the moderator']);
check('T13: the author changed the rating only: the mark stays', true, explode('|', $marks())[0] === $moderated);
rest();
$anna8->review(['context' => 'com_probe.item', 'item_id' => 11, 'rating' => 5, 'text' => 'Author again']);
check('T13: the author changed the text: no mark', ['-', 0], [explode('|', $marks())[0], preg_match($mark, $blockOf(11))]);
options([]);
