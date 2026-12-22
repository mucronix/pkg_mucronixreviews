<?php

/**
 * Stop words and their exceptions (since 1.1.0). Included by drive.php, or alone with ONLY=6. The rules of the options
 * are checked with the other options in drive.php.
 */

require_once __DIR__ . '/mail.inc.php';

$stopIds = [];

foreach (['sanna' => 2, 'sboris' => 2] as $name => $group) {
    run("DELETE FROM #__users WHERE username = '$name'");
    $stopIds[$name] = user($name, $group);
}

run('DELETE FROM #__user_usergroup_map WHERE user_id NOT IN (SELECT id FROM #__users)');
$stopAuthor = (new Client())->login('sanna');
$stopList   = ['stop_words' => "казино, viagra*\n*бля*\nдура\nелка\n*ставк*\nп'ятниц*", 'stop_words_exceptions' => "*потребл*\n*доставк*"];
$stopMail   = ['notify' => 1, 'notify_groups' => [], 'notify_emails' => 'stop@stand.invalid', 'daily_limit' => 0];

/** A new review of sanna on an object of its own: its state and the answer */
$stopItem = 600;
$stopSend = function (array $options, string $text) use ($stopAuthor, &$stopItem, $stopMail): array {
    options($options + $stopMail);
    rest();
    $stopItem++;
    [$status, $answer] = $stopAuthor->review(['item_id' => $stopItem, 'rating' => 4, 'text' => $text]);

    return [$status, (string) one("SELECT state FROM #__mucronixreviews_reviews WHERE item_id = $stopItem"), $answer];
};

// ---------------------------------------------------------------- new reviews
wipe();
clearMail();
$none = ['moderation' => 'none', 'links' => 'allow'] + $stopList;

foreach (
    [
        'whole word, upper case Cyrillic'     => ['Лучшее КАЗИНО города', '0'],
        'whole word, title case Cyrillic'     => ['Казино рядом', '0'],
        'ё against е'                         => ['Ёлка в зале', '0'],
        'begins so'                           => ['Купил VIAGRA123 вчера', '0'],
        'holds it'                            => ['Ну бляха', '0'],
        'begins so, apostrophe ʼ'             => ['Знижки в пʼятницю', '0'],
        'begins so, apostrophe ’'             => ['Знижки в п’ятницю', '0'],
        'inside another word: published'      => ['Это процедура', '1'],
        'exception that holds it: published'  => ['Я употребляю чай', '1'],
        'exception of one word only'          => ['Хорошая доставка, но ставки', '0'],
        'exception alone: published'          => ['Хорошая доставка', '1'],
        'hyphen splits words'                 => ['Онлайн-казино', '0'],
        'no stop word: published'             => ['Обычный хороший текст', '1'],
    ] as $name => [$text, $state]
) {
    [$status, $got] = $stopSend($none, $text);
    check("stop words: $name", [200, $state], [$status, $got]);
}

[$status, $got] = $stopSend(['moderation' => 'none', 'links' => 'allow'], 'Лучшее казино города');
check('stop words: an empty list changes nothing', [200, '1'], [$status, $got]);
[$status, $got] = $stopSend(['moderation' => 'text', 'links' => 'allow'] + $stopList, 'Лучшее казино города');
check('stop words: only with text', [200, '0'], [$status, $got]);

// The author is not told why: the answer is that of a review waiting for any other reason
[, , $control] = $stopSend(['moderation' => 'all', 'links' => 'allow'], 'Обычный хороший текст');
[, , $stopped] = $stopSend($none, 'Обычное казино текст');
check('stop words: the answer of a waiting review', array_diff_key($control, ['html' => 1]), array_diff_key($stopped, ['html' => 1]));
check('stop words: the answer says nothing of them', [false, false], [(bool) preg_match('~stop|стоп~iu', json_encode($stopped, JSON_UNESCAPED_UNICODE)), str_contains((string) ($stopped['message'] ?? ''), 'казино')]);

// Without JavaScript: the same message on the page
rest();
$stopItem++;
$stopAuthor->request('POST', 'index.php?option=com_mucronixreviews&task=review.save', ['context' => 'com_test.item', 'item_id' => $stopItem, 'rating' => 3, 'text' => 'Форма казино', $stopAuthor->token => 1]);
$page = html_entity_decode($stopAuthor->get('index.php?option=com_users&view=profile'));
check('stop words, without JavaScript: waits, said as for any other', ['0', true, false], [(string) one("SELECT state FROM #__mucronixreviews_reviews WHERE item_id = $stopItem"), str_contains($page, 'Thank you, your review will appear after it has been checked.'), (bool) preg_match('~stop word|стоп-слов~iu', $page)]);

// ---------------------------------------------------------------- the email to the moderators
clearMail();
$stopSend($none, 'Новое казино тут');
$mails = mailbox();
check('stop words, mail: one, to the address', [1, ['stop@stand.invalid']], [count($mails), mailedTo($mails)]);
check('stop words, mail: the reason, without the word in it', true, str_contains($mails[0]['body'] ?? '', "A new review. The text holds a stop word.\n"));

clearMail();
$stopSend(['moderation' => 'none', 'links' => 'moderate'] + $stopList, 'Казино на shop.ua');
check('stop words, mail: with a link', true, str_contains(mailbox()[0]['body'] ?? '', 'A new review. The text holds a link. The text holds a stop word.'));

clearMail();
$stopSend(['moderation' => 'all', 'links' => 'allow'] + $stopList, 'Обычный хороший текст');
check('stop words, mail: no stop word, no such reason', [1, false], [count(mailbox()), str_contains(mailbox()[0]['body'] ?? '', 'stop word')]);

// ---------------------------------------------------------------- edits
$stopEdit = function (int $was, string $old, array $fields) use ($stopAuthor, $stopIds, $none, $stopMail): array {
    wipe();
    clearMail();
    options($none + $stopMail);
    $text = $old === '' ? 'NULL' : "'$old'";
    run("INSERT INTO #__mucronixreviews_reviews (context, item_id, user_id, username, rating, text, state, created) VALUES ('com_test.item', 700, {$stopIds['sanna']}, 'sanna', 5, $text, $was, '2026-01-01')");
    $stopAuthor->review($fields + ['item_id' => 700, 'rating' => 3, 'text' => $old]);

    // And whether a change of the published review waits apart (since 1.3.0)
    return [(string) one('SELECT state FROM #__mucronixreviews_reviews WHERE item_id = 700'), count(mailbox()), (string) one('SELECT pending_created IS NOT NULL FROM #__mucronixreviews_reviews WHERE item_id = 700')];
};

check('stop words, edit: the text gets one, the change waits, the review stays published', ['1', 1, '1'], $stopEdit(1, 'Обычный текст', ['text' => 'Теперь казино']));
check('stop words, edit: the reason of a changed one', true, str_contains(mailbox()[0]['body'] ?? '', 'The author has changed the text of a published review. The published version stays on the site until the change is accepted. The text holds a stop word.'));
check('stop words, edit: only the stars, the old text has one', ['1', 0, '0'], $stopEdit(1, 'Старое казино', []));
check('stop words, edit: spam stays spam', ['-3', 0, '0'], $stopEdit(-3, 'Обычный текст', ['text' => 'Теперь казино']));
check('stop words, edit: without one stays published', ['1', 0, '0'], $stopEdit(1, 'Обычный текст', ['text' => 'Другой текст']));

// A moderator's edit is not checked
wipe();
options($none + $stopMail);
run("INSERT INTO #__mucronixreviews_reviews (context, item_id, user_id, username, rating, text, state, created) VALUES ('com_test.item', 701, {$stopIds['sboris']}, 'sboris', 5, 'Текст', 1, '2026-01-01')");
$stopId = (int) one('SELECT id FROM #__mucronixreviews_reviews WHERE item_id = 701');
$stopAdmin = (new Client())->loginAdmin();
$stopAdmin->get("administrator/index.php?option=com_mucronixreviews&task=review.edit&id=$stopId");
$stopAdmin->request('POST', "administrator/index.php?option=com_mucronixreviews&layout=edit&id=$stopId", ['task' => 'review.save', 'jform' => ['id' => $stopId, 'rating' => '5', 'text' => 'Казино от модератора', 'state' => '1'], $stopAdmin->token => 1]);
check('stop words: a moderator saves one as it is', ['Казино от модератора', '1'], array_values(rows("SELECT text, state FROM #__mucronixreviews_reviews WHERE id = $stopId")[0] ?? []));

wipe();
clearMail();
options([]);
