<?php
/**
 * 领票。票种由链接里的令牌决定：受邀（invite）或普通（guest）。
 * 没带令牌的链接只能看结果，不能领票。
 */
require_once __DIR__ . '/attendance_identity.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0])) !== 'application/json') {
    dicevote_fail('BAD_REQUEST', '需要 JSON 请求。', 415);
}
$pdo = dicevote_db();
$poll = dicevote_require_poll($pdo);
$body = dicevote_body();
// 领票和身份绑定必须一起生效。按场次串行，避免并发领到两张票。
$pdo->beginTransaction();
$poll = dv_identity_query($pdo, 'SELECT * FROM rounds WHERE id=? FOR UPDATE', [$poll['id']])->fetch();
if (!$poll) {
    dicevote_fail('NO_POLL', '这场投票已删除。', 404);
}
if ($poll['status'] !== 'open') dicevote_fail('POLL_CLOSED', '投票已关闭。', 409);
$kind = dicevote_token_kind($poll, dicevote_request_token());

if ($kind === null) {
    dicevote_fail('NO_TOKEN', '这个链接只能看结果。', 403);
}

$existing = dicevote_find_player($pdo, (int) $poll['id'], dicevote_token());
if ($existing) {
    $pdo->commit();
    dicevote_respond(dicevote_state($pdo, $poll, $existing, $kind) + ['token' => (string) $existing['token']]);
}

$name = isset($body['name']) && is_string($body['name']) ? $body['name'] : '';
$name = trim((string) preg_replace('/[\x00-\x1F\x7F]/u', '', $name));

if ($name === '' || dicevote_len($name) > 12) {
    dicevote_fail('INVALID_NAME', '名字写 1 到 12 个字。');
}
if (dicevote_name_banned($name)) {
    dicevote_fail('NAME_BANNED', '这个名字不能用，换一个。');
}

// 名字在这一场里必须唯一：同一个人换浏览器重开会重复领票，
// 后台会看到两张一模一样的票，也分不清谁是原主
$wanted = dicevote_normalize_name($name);
foreach (dicevote_poll_players($pdo, (int) $poll['id']) as $other) {
    if (dicevote_normalize_name((string) $other['name']) === $wanted) {
        dicevote_fail('NAME_TAKEN', '这一场已经有「' . $other['name'] . '」了，换个名字。', 409);
    }
}

$token = bin2hex(random_bytes(16));
$seat = (int) dv_identity_query($pdo, 'SELECT COALESCE(MAX(seat), 0) + 1 FROM players WHERE round_id = ?',
    [$poll['id']])->fetchColumn();
if ($seat > DICEVOTE_PLAYERS_MAX) {
    dicevote_fail('FULL', '这一场的人已经满了。', 409);
}
dv_identity_query($pdo, 'INSERT INTO players (round_id, seat, name, token, kind) VALUES (?, ?, ?, ?, ?)',
    [$poll['id'], $seat, $name, $token, $kind]);

$player = dicevote_find_player($pdo, (int) $poll['id'], $token);
if ($kind === DICEVOTE_KIND_INVITE && $poll['type'] !== 'game') {
    dv_bind_player($pdo, $player);
}
$pdo->commit();
dicevote_respond(dicevote_state($pdo, $poll, $player, $kind) + ['token' => $token]);
