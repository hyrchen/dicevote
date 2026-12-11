<?php
/**
 * 受邀的人：保存有空的时间段。普通用户不参与时间表。
 */
require_once __DIR__ . '/lib.php';

$pdo = gn_db();
$poll = gn_require_poll($pdo);
$me = gn_require_player($pdo, $poll);

if ($me['kind'] !== GN_KIND_INVITE) {
    gn_fail('NOT_INVITED', '你不参与约时间。', 403);
}
$known = array_flip(gn_time_keys());
$body = gn_body();

$slots = [];
foreach (gn_decode_str_list($body['slots'] ?? null) as $key) {
    if (isset($known[$key]) && !in_array($key, $slots, true)) {
        $slots[] = $key;
    }
}

$stmt = $pdo->prepare('UPDATE players SET free = ? WHERE id = ?');
$stmt->execute([json_encode($slots), (int) $me['id']]);

$me = gn_find_player($pdo, (int) $poll['id'], gn_token());
gn_respond(gn_state($pdo, $poll, $me, gn_token_kind($poll, gn_request_token())));
