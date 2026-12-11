<?php
/**
 * 受邀的人：抽三个候选，抽到的顺序就是名次。
 * 已经抽过就原样返回；带 again=1 才会重抽，并记一次重抽次数。
 */
require_once __DIR__ . '/lib.php';

$pdo = gn_db();
$poll = gn_require_poll($pdo);
$me = gn_require_player($pdo, $poll);

if ($me['kind'] !== GN_KIND_INVITE) {
    gn_fail('NOT_INVITED', '你不参与抽签。', 403);
}
$body = gn_body();
$again = !empty($body['again']);

if (count(gn_decode_list($me['drawn'])) === GN_POOL && !$again) {
    gn_respond(gn_state($pdo, $poll, $me, gn_token_kind($poll, gn_request_token())));
}

$excluded = gn_decode_list($me['excluded']);
$pool = [];
foreach (array_keys(gn_games()) as $gameId) {
    if (!in_array($gameId, $excluded, true)) {
        $pool[] = $gameId;
    }
}
if (count($pool) < GN_POOL) {
    gn_fail('POOL_TOO_SMALL', '剩下的游戏不够抽 ' . GN_POOL . ' 个。', 409);
}

$picked = [];
for ($i = 0; $i < GN_POOL; $i++) {
    $index = random_int(0, count($pool) - 1);
    $picked[] = $pool[$index];
    array_splice($pool, $index, 1);
}

$stmt = $pdo->prepare('UPDATE players SET drawn = ?, picks = ?, submitted_at = NOW(), draws = draws + 1 WHERE id = ?');
$stmt->execute([json_encode($picked), json_encode($picked), (int) $me['id']]);

$me = gn_find_player($pdo, (int) $poll['id'], gn_token());
gn_respond(gn_state($pdo, $poll, $me, gn_token_kind($poll, gn_request_token())));
