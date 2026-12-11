<?php
/**
 * 领票。票种由链接里的令牌决定：受邀（invite）或普通（guest）。
 * 没带令牌的链接只能看结果，不能领票。
 */
require_once __DIR__ . '/lib.php';

$pdo = dicevote_db();
$poll = dicevote_require_poll($pdo);
$kind = dicevote_token_kind($poll, dicevote_request_token());

if ($kind === null) {
    dicevote_fail('NO_TOKEN', '这个链接只能看结果。', 403);
}

$existing = dicevote_find_player($pdo, (int) $poll['id'], dicevote_token());
if ($existing) {
    dicevote_respond(dicevote_state($pdo, $poll, $existing, $kind) + ['token' => (string) $existing['token']]);
}

$body = dicevote_body();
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
$inserted = false;

for ($try = 0; $try < 3 && !$inserted; $try++) {
    $stmt = $pdo->prepare('SELECT COALESCE(MAX(seat), 0) + 1 FROM players WHERE round_id = ?');
    $stmt->execute([(int) $poll['id']]);
    $seat = (int) $stmt->fetchColumn();

    if ($seat > DICEVOTE_PLAYERS_MAX) {
        dicevote_fail('FULL', '这一场的人已经满了。', 409);
    }

    try {
        $stmt = $pdo->prepare('INSERT INTO players (round_id, seat, name, token, kind) VALUES (?, ?, ?, ?, ?)');
        $stmt->execute([(int) $poll['id'], $seat, $name, $token, $kind]);
        $inserted = true;
    } catch (PDOException $e) {
        // 1062：两个人同时算到了同一个座位号，重算一次
        if (!str_contains($e->getMessage(), '1062')) {
            throw $e;
        }
    }
}

if (!$inserted) {
    dicevote_fail('BUSY', '有人比你快了一步，再点一次。', 409);
}

$player = dicevote_find_player($pdo, (int) $poll['id'], $token);
dicevote_respond(dicevote_state($pdo, $poll, $player, $kind) + ['token' => $token]);
