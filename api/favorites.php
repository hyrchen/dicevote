<?php
/**
 * 普通用户：挑想看的游戏，保存就算交票。
 */
require_once __DIR__ . '/lib.php';

$pdo = gn_db();
$poll = gn_require_poll($pdo);
$me = gn_require_player($pdo, $poll);

if ($me['kind'] !== GN_KIND_GUEST) {
    gn_fail('NOT_GUEST', '这个接口只给普通票用。', 403);
}
$known = array_keys(gn_games());
$body = gn_body();

$favorites = [];
foreach (gn_decode_list($body['favorites'] ?? null) as $id) {
    if (in_array($id, $known, true) && !in_array($id, $favorites, true)) {
        $favorites[] = $id;
    }
}

if (!$favorites) {
    gn_fail('EMPTY_FAVORITES', '先挑一个想看的。');
}
if (count($favorites) > GN_FAVORITES_MAX) {
    gn_fail('TOO_MANY_FAVORITES', '最多挑 ' . GN_FAVORITES_MAX . ' 个。');
}

$stmt = $pdo->prepare('UPDATE players SET favorites = ?, submitted_at = NOW() WHERE id = ?');
$stmt->execute([json_encode($favorites), (int) $me['id']]);

$me = gn_find_player($pdo, (int) $poll['id'], gn_token());
gn_respond(gn_state($pdo, $poll, $me, gn_token_kind($poll, gn_request_token())));
