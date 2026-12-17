<?php
/**
 * 受邀的人：保存有空的时间段。普通用户不参与时间表。
 */
require_once __DIR__ . '/lib.php';

$pdo = dicevote_db();
$poll = dicevote_require_poll($pdo, 'time');
$me = dicevote_require_player($pdo, $poll);

if ($me['kind'] !== DICEVOTE_KIND_INVITE) {
    dicevote_fail('NOT_INVITED', '你不参与约时间。', 403);
}
$known = array_flip(dicevote_time_keys());
$body = dicevote_body();

$slots = [];
foreach (dicevote_decode_str_list($body['slots'] ?? null) as $key) {
    if (isset($known[$key]) && !in_array($key, $slots, true)) {
        $slots[] = $key;
    }
}

if ($poll['type'] === 'time' && !$slots) {
    dicevote_fail('EMPTY_TIME', '至少选择一个有空的时段。');
}
$stmt = $pdo->prepare($poll['type'] === 'time'
    ? 'UPDATE players SET free = ?, submitted_at = NOW() WHERE id = ?'
    : 'UPDATE players SET free = ? WHERE id = ?');
$stmt->execute([json_encode($slots), (int) $me['id']]);

$me = dicevote_find_player($pdo, (int) $poll['id'], dicevote_token());
dicevote_respond(dicevote_state($pdo, $poll, $me, dicevote_token_kind($poll, dicevote_request_token())));
