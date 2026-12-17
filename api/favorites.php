<?php
/**
 * 普通用户：挑想看的游戏，保存就算交票。
 */
require_once __DIR__ . '/lib.php';

$pdo = dicevote_db();
$poll = dicevote_require_poll($pdo, 'game');
$me = dicevote_require_player($pdo, $poll);

if ($me['kind'] !== DICEVOTE_KIND_GUEST) {
    dicevote_fail('NOT_GUEST', '这个接口只给普通票用。', 403);
}
$known = dicevote_decode_list($poll['game_ids']);
$body = dicevote_body();

$favorites = [];
foreach (dicevote_decode_list($body['favorites'] ?? null) as $id) {
    if (in_array($id, $known, true) && !in_array($id, $favorites, true)) {
        $favorites[] = $id;
    }
}

if (!$favorites) {
    dicevote_fail('EMPTY_FAVORITES', '先挑一个想看的。');
}
if (count($favorites) > DICEVOTE_FAVORITES_MAX) {
    dicevote_fail('TOO_MANY_FAVORITES', '最多挑 ' . DICEVOTE_FAVORITES_MAX . ' 个。');
}

$stmt = $pdo->prepare('UPDATE players SET favorites = ?, submitted_at = NOW() WHERE id = ?');
$stmt->execute([json_encode($favorites), (int) $me['id']]);

$me = dicevote_find_player($pdo, (int) $poll['id'], dicevote_token());
dicevote_respond(dicevote_state($pdo, $poll, $me, dicevote_token_kind($poll, dicevote_request_token())));
