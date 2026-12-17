<?php
/** 成员认证。公开成员码只用于选择账号，不代表登录权限。 */
const DV_MEMBER_COOKIE = 'dicevote_member';
const DV_MEMBER_TTL = 90 * 86400;

function dv_session_digest(): ?string
{
    $token = $_COOKIE[DV_MEMBER_COOKIE] ?? '';
    return is_string($token) && preg_match('/^[0-9a-f]{64}$/D', $token) ? hash('sha256', $token, true) : null;
}

function dv_account(PDO $pdo): ?array
{
    $digest = dv_session_digest();
    if ($digest === null) return null;
    $sql = 'SELECT m.id,m.code,m.name,m.role,m.last_name,m.registered FROM member_sessions s
            JOIN members m ON m.id=s.member_id WHERE s.token_hash=? AND s.expires_at>? AND m.enabled=1';
    $me = dv_query($pdo, $sql . ($pdo->inTransaction() ? ' FOR UPDATE' : ''), [$digest,time()])->fetch();
    if (!$me) return null;
    $me['id'] = (int)$me['id'];
    $me['registered'] = (bool)$me['registered'];
    return $me;
}

function dv_member_state(PDO $pdo): array
{
    $cores = $pdo->query("SELECT code,name,registered FROM members WHERE enabled=1 AND role='core' ORDER BY id")->fetchAll();
    foreach ($cores as &$core) $core['registered'] = (bool)$core['registered'];
    unset($core);
    return ['me'=>dv_account($pdo), 'cores'=>$cores];
}

function dv_member_list(PDO $pdo): array
{
    $rows = $pdo->query('SELECT m.code,m.name,m.role,m.enabled,m.registered,m.last_name,
        (SELECT COUNT(*) FROM players p WHERE p.member_id=m.id) AS `count` FROM members m ORDER BY m.id DESC')->fetchAll();
    foreach ($rows as &$row) {
        $row['count'] = (int)$row['count'];
        $row['enabled'] = (bool)$row['enabled'];
        $row['registered'] = (bool)$row['registered'];
    }
    unset($row);
    return ['members'=>$rows];
}

function dv_member_pin($pin): string
{
    if (!is_string($pin) || !preg_match('/^[0-9]{6}$/D', $pin)) {
        dicevote_fail('BAD_PIN', 'PIN 需要 6 位数字。');
    }
    return $pin;
}

function dv_member_code($code): string
{
    if (!is_string($code) || !preg_match('/^[0-9a-f]{16}$/D', $code)) {
        dicevote_fail('BAD_CODE', '请选择有效的成员。');
    }
    return $code;
}

function dv_member_role($role): string
{
    if (!in_array($role, ['normal','core'], true)) dicevote_fail('BAD_ROLE', '请选择有效的成员身份。');
    return $role;
}

function dv_member_name($value): string
{
    $name = is_string($value) ? trim($value) : '';
    if ($name === '' || dicevote_len($name) > 12 || preg_match('/[\p{Cc}\p{Cf}]/u', $name) || dicevote_name_banned($name)) {
        dicevote_fail('BAD_NAME', '账号名需要 1 到 12 个有效字符。');
    }
    return $name;
}

// 在身份事务之前独立计数，失败回滚不会清除尝试次数。账号名与公开码共用成员 ID 桶。
function dv_member_limit(PDO $pdo, string $bucket, int $limit): void
{
    $key = hash('sha256', $bucket, true);
    $now = time();
    dv_query($pdo, 'INSERT INTO member_limits(bucket,attempts,expires_at) VALUES (?,1,?)
        ON DUPLICATE KEY UPDATE attempts=IF(expires_at<=?,1,attempts+1), expires_at=IF(expires_at<=?,?,expires_at)',
        [$key,$now+600,$now,$now,$now+600]);
    $row = dv_query($pdo, 'SELECT attempts,expires_at FROM member_limits WHERE bucket=?', [$key])->fetch();
    if ($row && $row['attempts'] > $limit) {
        header('Retry-After: ' . max(1,$row['expires_at']-$now));
        dicevote_fail('TOO_MANY_TRIES', '尝试次数太多，请稍后重试。', 429);
    }
    if (random_int(1,64) === 1) {
        dv_query($pdo, 'DELETE FROM member_limits WHERE expires_at<=? LIMIT 256', [$now]);
        dv_query($pdo, 'DELETE FROM member_sessions WHERE expires_at<=? LIMIT 256', [$now]);
    }
}

function dv_member_clear_limit(PDO $pdo, int $id): void
{
    dv_query($pdo, 'DELETE FROM member_limits WHERE bucket=?', [hash('sha256', 'pin:'.$id, true)]);
}

/** 注册、登录、改 PIN 都轮换当前凭据；退出只撤销当前设备。调用方已开启事务。 */
function dv_member_finish(PDO $pdo, ?int $id): void
{
    $old = dv_session_digest();
    if ($old !== null) dv_query($pdo, 'DELETE FROM member_sessions WHERE token_hash=?', [$old]);
    $expires = $id === null ? time()-3600 : time()+DV_MEMBER_TTL;
    $token = '';
    if ($id !== null) {
        $token = bin2hex(random_bytes(32));
        dv_query($pdo, 'INSERT INTO member_sessions(token_hash,member_id,expires_at) VALUES(?,?,?)',
            [hash('sha256', $token, true),$id,$expires]);
    }
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    if (!setcookie(DV_MEMBER_COOKIE, $token, ['path'=>'/', 'httponly'=>true, 'secure'=>$https,
        'samesite'=>'Lax', 'expires'=>$expires])) {
        throw new RuntimeException('无法设置成员凭据。');
    }
    $pdo->commit();
    $_COOKIE[DV_MEMBER_COOKIE] = $token;
    dicevote_respond(dv_member_state($pdo));
}

/** 只允许把已注册的普通账号并入未认领的预建身份；绝不覆盖已有选票或档案。 */
function dv_member_link(PDO $pdo, string $code, string $source): void
{
    if ($code === $source) dicevote_fail('BAD_LINK', '不能关联同一成员。');
    $rows = dv_query($pdo, 'SELECT id,code,role,registered,enabled,pin_hash,last_name FROM members
        WHERE code IN (?,?) ORDER BY id FOR UPDATE', [$code,$source])->fetchAll();
    $map = array_column($rows, null, 'code');
    $from = $map[$source] ?? null;
    $to = $map[$code] ?? null;
    if (!$to || !$from || !$from['enabled'] || !$to['enabled'] || $to['registered'] || !$from['registered'] || $from['role'] !== 'normal') {
        dicevote_fail('BAD_LINK', '只能将已注册的普通账号关联至未认领的预建成员，且两者均须启用。', 409);
    }
    $ids = [(int)$to['id'], (int)$from['id']];
    foreach (['players'=>'round_id', 'attendance_records'=>'session_id'] as $table=>$scope) {
        if (dv_query($pdo, "SELECT 1 FROM $table a JOIN $table b ON a.$scope=b.$scope
            WHERE a.member_id=? AND b.member_id=? LIMIT 1 FOR UPDATE", $ids)->fetchColumn()) {
            dicevote_fail('LINK_CONFLICT', '两人有同场投票或赴约记录，不能自动合并。', 409);
        }
    }
    dv_query($pdo, 'UPDATE players SET member_id=? WHERE member_id=?', $ids);
    dv_query($pdo, 'UPDATE attendance_records SET member_id=? WHERE member_id=?', $ids);
    dv_query($pdo, 'DELETE FROM member_sessions WHERE member_id IN (?,?)', $ids);
    dv_query($pdo, 'UPDATE members SET pin_hash=?,registered=1,last_name=COALESCE(last_name,?) WHERE id=?',
        [$from['pin_hash'],$from['last_name'],$ids[0]]);
    dv_query($pdo, 'DELETE FROM members WHERE id=?', [$ids[1]]);
    dv_member_clear_limit($pdo, $ids[0]);
}
