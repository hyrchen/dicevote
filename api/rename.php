<?php
/**
 * 改名字。规则和领票时一样：1 到 12 个字，不含违禁词。
 */
require_once __DIR__ . '/lib.php';

$pdo = dicevote_db();
$poll = dicevote_require_poll($pdo);
$pdo->beginTransaction();
dv_query($pdo,'SELECT id FROM rounds WHERE id=? FOR UPDATE',[$poll['id']]);
$me = dicevote_require_player($pdo, $poll);

$body = dicevote_body();
$name = isset($body['name']) && is_string($body['name']) ? $body['name'] : '';
$name = trim((string) preg_replace('/[\x00-\x1F\x7F]/u', '', $name));

if ($name === '' || dicevote_len($name) > 12) {
    dicevote_fail('INVALID_NAME', '名字写 1 到 12 个字。');
}
if (dicevote_name_banned($name)) {
    dicevote_fail('NAME_BANNED', '这个名字不能用，换一个。');
}

// 和领票时一样，名字不能和同场的别人重
$wanted = dicevote_normalize_name($name);
foreach (dicevote_poll_players($pdo, (int) $poll['id']) as $other) {
    if ((int) $other['id'] !== (int) $me['id'] && dicevote_normalize_name((string) $other['name']) === $wanted) {
        dicevote_fail('NAME_TAKEN', '这一场已经有「' . $other['name'] . '」了，换一个。', 409);
    }
}

$stmt = $pdo->prepare('UPDATE players SET name = ? WHERE id = ?');
$stmt->execute([$name, (int) $me['id']]);

if ($me['member_id']) {
    dv_query($pdo,'UPDATE members SET last_name=? WHERE id=?',[$name,$me['member_id']]);
    dv_query($pdo,"UPDATE attendance_records r JOIN attendance_sessions s ON s.id=r.session_id
        SET r.name=? WHERE s.round_id=? AND s.status='active' AND r.member_id=?",[$name,$poll['id'],$me['member_id']]);
}
$pdo->commit();
$me = dicevote_find_player($pdo, (int) $poll['id']);
dicevote_respond(dicevote_state($pdo, $poll, $me));
