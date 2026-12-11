<?php
/**
 * 改名字。规则和领票时一样：1 到 12 个字，不含违禁词。
 */
require_once __DIR__ . '/lib.php';

$pdo = gn_db();
$poll = gn_require_poll($pdo);
$me = gn_require_player($pdo, $poll);

$body = gn_body();
$name = isset($body['name']) && is_string($body['name']) ? $body['name'] : '';
$name = trim((string) preg_replace('/[\x00-\x1F\x7F]/u', '', $name));

if ($name === '' || gn_len($name) > 12) {
    gn_fail('INVALID_NAME', '名字写 1 到 12 个字。');
}
if (gn_name_banned($name)) {
    gn_fail('NAME_BANNED', '这个名字不能用，换一个。');
}

// 和领票时一样，名字不能和同场的别人重
$wanted = gn_normalize_name($name);
foreach (gn_poll_players($pdo, (int) $poll['id']) as $other) {
    if ((int) $other['id'] !== (int) $me['id'] && gn_normalize_name((string) $other['name']) === $wanted) {
        gn_fail('NAME_TAKEN', '这一场已经有「' . $other['name'] . '」了，换一个。', 409);
    }
}

$stmt = $pdo->prepare('UPDATE players SET name = ? WHERE id = ?');
$stmt->execute([$name, (int) $me['id']]);

$me = gn_find_player($pdo, (int) $poll['id'], gn_token());
gn_respond(gn_state($pdo, $poll, $me, gn_token_kind($poll, gn_request_token())));
