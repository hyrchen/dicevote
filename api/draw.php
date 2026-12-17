<?php
/**
 * 受邀的人：抽三个候选，抽到的顺序就是名次。
 * 已经抽过就原样返回；带 again=1 才会重抽，并记一次重抽次数。
 */
require_once __DIR__ . '/lib.php';

$pdo = dicevote_db();
$poll = dicevote_require_poll($pdo, 'game');
$me = dicevote_require_player($pdo, $poll);

if ($me['kind'] !== DICEVOTE_KIND_INVITE) {
    dicevote_fail('NOT_INVITED', '你不参与抽签。', 403);
}
$body = dicevote_body();
$again = !empty($body['again']);

if (count(dicevote_decode_list($me['drawn'])) === DICEVOTE_POOL && !$again) {
    dicevote_respond(dicevote_state($pdo, $poll, $me, dicevote_token_kind($poll, dicevote_request_token())));
}

$excluded = dicevote_decode_list($me['excluded']);
$pool = [];
foreach (dicevote_decode_list($poll['game_ids']) as $gameId) {
    if (!in_array($gameId, $excluded, true)) {
        $pool[] = $gameId;
    }
}
if (count($pool) < DICEVOTE_POOL) {
    dicevote_fail('POOL_TOO_SMALL', '剩下的游戏不够抽 ' . DICEVOTE_POOL . ' 个。', 409);
}

$picked = [];
for ($i = 0; $i < DICEVOTE_POOL; $i++) {
    $index = random_int(0, count($pool) - 1);
    $picked[] = $pool[$index];
    array_splice($pool, $index, 1);
}

$stmt = $pdo->prepare('UPDATE players SET drawn = ?, picks = ?, submitted_at = NOW(), draws = draws + 1 WHERE id = ?');
$stmt->execute([json_encode($picked), json_encode($picked), (int) $me['id']]);

$me = dicevote_find_player($pdo, (int) $poll['id'], dicevote_token());
dicevote_respond(dicevote_state($pdo, $poll, $me, dicevote_token_kind($poll, dicevote_request_token())));
