<?php
/** 身份写入由调用方开启事务并锁定当前 rounds 行。Cookie 不替代票令牌。 */
require_once __DIR__ . '/lib.php';

function dv_identity_query(PDO $pdo, string $sql, array $params): PDOStatement
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt;
}

function dv_device(PDO $pdo): ?array
{
    $token = $_COOKIE['dicevote_device'] ?? '';
    if (!is_string($token) || !preg_match('/^[a-f0-9]{64}$/D', $token)) {
        return null;
    }
    return dv_identity_query($pdo, 'SELECT id,member_id FROM attendance_devices WHERE token_hash=? FOR UPDATE',
        [hash('sha256', $token, true)])->fetch() ?: null;
}

function dv_issue_device(PDO $pdo, int $memberId): int
{
    // 未识别的客户端值不能直接登记为新凭据。
    $token = bin2hex(random_bytes(32));
    dv_identity_query($pdo, 'INSERT INTO attendance_devices (token_hash,member_id) VALUES (?,?)',
        [hash('sha256', $token, true), $memberId]);
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    if (!setcookie('dicevote_device', $token, [
        'expires' => time() + 365 * 86400, 'path' => '/', 'secure' => $https,
        'httponly' => true, 'samesite' => 'Lax',
    ])) {
        throw new RuntimeException('无法设置设备凭据。');
    }
    $_COOKIE['dicevote_device'] = $token;
    return (int) $pdo->lastInsertId();
}

function dv_check_member_seat(PDO $pdo, int $roundId, int $playerId, int $memberId): void
{
    $other = dv_identity_query($pdo, 'SELECT player_id FROM attendance_players WHERE round_id=? AND member_id=? FOR UPDATE',
        [$roundId, $memberId])->fetchColumn();
    if ($other !== false && (int) $other !== $playerId) {
        dicevote_fail('MEMBER_TAKEN', '这个成员在本场已经有受邀票了。', 409);
    }
}

function dv_bind_player(PDO $pdo, array $player): int
{
    $device = dv_device($pdo);
    if ($device) {
        $memberId = (int) $device['member_id'];
        dv_check_member_seat($pdo, (int) $player['round_id'], (int) $player['id'], $memberId);
    } else {
        dv_identity_query($pdo, 'INSERT INTO attendance_members (name) VALUES (?)', [$player['name']]);
        $memberId = (int) $pdo->lastInsertId();
        $device = ['id' => dv_issue_device($pdo, $memberId)];
    }
    dv_identity_query($pdo, 'INSERT INTO attendance_players (player_id,round_id,member_id,device_id) VALUES (?,?,?,?)',
        [$player['id'], $player['round_id'], $memberId, $device['id']]);
    return $memberId;
}

/** 仅供已通过票令牌验证的本人调用。已有映射优先，不能用 Cookie 或昵称改绑。 */
function dv_member(PDO $pdo, array $player): int
{
    if ($player['kind'] !== DICEVOTE_KIND_INVITE) {
        dicevote_fail('INVITE_ONLY', '只有受邀者可以参与赴约。', 403);
    }
    $id = dv_identity_query($pdo, 'SELECT member_id FROM attendance_players WHERE player_id=? AND round_id=?',
        [$player['id'], $player['round_id']])->fetchColumn();
    if (!$id) dicevote_fail('NOT_JOINED', '未找到受邀成员。', 401);
    return (int) $id;
}

function dv_candidates(PDO $pdo, int $roundId): array
{
    $rows = dv_identity_query($pdo, 'SELECT p.id,p.round_id,p.name,p.free,a.member_id FROM players p
        JOIN attendance_players a ON a.player_id=p.id
        WHERE p.round_id=? AND p.kind=? ORDER BY p.seat FOR UPDATE', [$roundId, DICEVOTE_KIND_INVITE])->fetchAll();
    $out = [];
    foreach ($rows as $row) {
        $out[] = [
            'name' => $row['name'], 'slots' => dicevote_decode_str_list($row['free']),
            'memberId' => (int) $row['member_id'],
            'playerId' => (int) $row['id'],
        ];
    }
    return $out;
}

function dv_members(PDO $pdo): array
{
    $rows = $pdo->query('SELECT m.id, COALESCE((SELECT p.name FROM attendance_players a
        JOIN players p ON p.id=a.player_id WHERE a.member_id=m.id ORDER BY p.id DESC LIMIT 1),m.name) AS name
        FROM attendance_members m WHERE EXISTS (SELECT 1 FROM attendance_players a WHERE a.member_id=m.id)
        OR EXISTS (SELECT 1 FROM attendance_records r WHERE r.member_id=m.id) ORDER BY name,m.id');
    $out = [];
    foreach ($rows as $row) {
        $out[] = ['id' => (int) $row['id'], 'name' => $row['name']];
    }
    return $out;
}

/** 管理员只改当前票和此票登记的设备；其他票及历史记录不迁移。 */
function dv_link(PDO $pdo, int $roundId, int $playerId, int $memberId): void
{
    $row = dv_identity_query($pdo, 'SELECT p.id,a.member_id,a.device_id FROM players p
        JOIN attendance_players a ON a.player_id=p.id
        WHERE p.round_id=? AND p.id=? AND p.kind=? FOR UPDATE', [$roundId, $playerId, DICEVOTE_KIND_INVITE])->fetch();
    if (!$row || !dv_identity_query($pdo, 'SELECT id FROM attendance_members WHERE id=?', [$memberId])->fetchColumn()) {
        dicevote_fail('BAD_LINK', '受邀票或成员不存在。', 404);
    }
    dv_check_member_seat($pdo, $roundId, $playerId, $memberId);
    if ((int) $row['member_id'] === $memberId) {
        return;
    }
    dv_identity_query($pdo, 'UPDATE attendance_players SET member_id=? WHERE player_id=?', [$memberId, $playerId]);
    dv_identity_query($pdo, 'UPDATE attendance_devices SET member_id=? WHERE id=? AND member_id=?',
            [$memberId, $row['device_id'], $row['member_id']]);
}
