<?php
/**
 * 受邀的人：保存划掉的游戏和心头好。
 * 划掉的名单没变就保住已经抽好的签，来回翻步骤不会把票弄丢。
 */
require_once __DIR__ . '/lib.php';

$pdo = dicevote_db();
$poll = dicevote_require_poll($pdo, 'game');
$me = dicevote_require_player($pdo, $poll);

if ($me['kind'] !== DICEVOTE_KIND_INVITE) {
    dicevote_fail('NOT_INVITED', '你不能划掉游戏。', 403);
}
$known = dicevote_decode_list($poll['game_ids']);
$body = dicevote_body();

$excluded = [];
foreach (dicevote_decode_list($body['excluded'] ?? null) as $id) {
    if (in_array($id, $known, true) && !in_array($id, $excluded, true)) {
        $excluded[] = $id;
    }
}
if (count($excluded) > dicevote_max_exclude($poll)) {
    dicevote_fail('TOO_MANY_EXCLUDED', '最多划 ' . dicevote_max_exclude($poll) . ' 个。');
}

$favorites = [];
foreach (dicevote_decode_list($body['favorites'] ?? null) as $id) {
    if (in_array($id, $known, true)
        && !in_array($id, $excluded, true)
        && !in_array($id, $favorites, true)) {
        $favorites[] = $id;
    }
}
if (count($favorites) > DICEVOTE_FAVORITES_MAX) {
    dicevote_fail('TOO_MANY_FAVORITES', '心头好最多 ' . DICEVOTE_FAVORITES_MAX . ' 个。');
}

$before = dicevote_decode_list($me['excluded']);
sort($before);
$after = $excluded;
sort($after);

$sql = $before === $after
    ? 'UPDATE players SET excluded = ?, favorites = ? WHERE id = ?'
    : 'UPDATE players SET excluded = ?, favorites = ?, drawn = NULL, picks = NULL, submitted_at = NULL WHERE id = ?';

$stmt = $pdo->prepare($sql);
$stmt->execute([json_encode($excluded), json_encode($favorites), (int) $me['id']]);

$me = dicevote_find_player($pdo, (int) $poll['id'], dicevote_token());
dicevote_respond(dicevote_state($pdo, $poll, $me, dicevote_token_kind($poll, dicevote_request_token())));
