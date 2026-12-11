<?php
/**
 * 受邀的人：保存划掉的游戏和心头好。
 * 划掉的名单没变就保住已经抽好的签，来回翻步骤不会把票弄丢。
 */
require_once __DIR__ . '/lib.php';

$pdo = gn_db();
$poll = gn_require_poll($pdo);
$me = gn_require_player($pdo, $poll);

if ($me['kind'] !== GN_KIND_INVITE) {
    gn_fail('NOT_INVITED', '你不能划掉游戏。', 403);
}
$known = array_keys(gn_games());
$body = gn_body();

$excluded = [];
foreach (gn_decode_list($body['excluded'] ?? null) as $id) {
    if (in_array($id, $known, true) && !in_array($id, $excluded, true)) {
        $excluded[] = $id;
    }
}
if (count($excluded) > gn_max_exclude()) {
    gn_fail('TOO_MANY_EXCLUDED', '最多划 ' . gn_max_exclude() . ' 个。');
}

$favorites = [];
foreach (gn_decode_list($body['favorites'] ?? null) as $id) {
    if (in_array($id, $known, true)
        && !in_array($id, $excluded, true)
        && !in_array($id, $favorites, true)) {
        $favorites[] = $id;
    }
}
if (count($favorites) > GN_FAVORITES_MAX) {
    gn_fail('TOO_MANY_FAVORITES', '心头好最多 ' . GN_FAVORITES_MAX . ' 个。');
}

$before = gn_decode_list($me['excluded']);
sort($before);
$after = $excluded;
sort($after);

$sql = $before === $after
    ? 'UPDATE players SET excluded = ?, favorites = ? WHERE id = ?'
    : 'UPDATE players SET excluded = ?, favorites = ?, drawn = NULL, picks = NULL, submitted_at = NULL WHERE id = ?';

$stmt = $pdo->prepare($sql);
$stmt->execute([json_encode($excluded), json_encode($favorites), (int) $me['id']]);

$me = gn_find_player($pdo, (int) $poll['id'], gn_token());
gn_respond(gn_state($pdo, $poll, $me, gn_token_kind($poll, gn_request_token())));
