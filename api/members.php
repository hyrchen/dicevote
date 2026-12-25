<?php
require_once __DIR__ . '/lib.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0])) !== 'application/json') {
    dicevote_fail('BAD_REQUEST', '需要 JSON 请求。', 415);
}
$pdo = dicevote_db();
$body = dicevote_body();
$action = $body['action'] ?? 'state';
$admin = in_array($action, ['list','create','update','reset_pin','link','share_profiles'], true);
if ($admin && !dicevote_admin_cookie_ok()) dicevote_fail('FORBIDDEN', '请先登录后台。', 401);
if ($action === 'state') dicevote_respond(dv_member_state($pdo));
if ($action === 'list') dicevote_respond(dv_member_list($pdo));
if ($action === 'share_profiles') {
    $enabled = ($body['enabled'] ?? false) === true;
    $stmt = $pdo->prepare('INSERT INTO settings (k, v) VALUES (?, ?) ON CONFLICT(k) DO UPDATE SET v = excluded.v');
    $stmt->execute(['share_profiles', $enabled ? '1' : '0']);
    dicevote_respond(dv_member_list($pdo));
}
if ($action === 'logout') {
    $pdo->beginTransaction();
    dv_member_finish($pdo, null);
}

$ip = (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
try {
    if ($action === 'register' || $action === 'create') {
        $name = dv_member_name($body['name'] ?? null);
        $pin = dv_member_pin($body['pin'] ?? null);
        // 所有成员权限相同；enabled 不能由用户提交。
        if (!$admin) dv_member_limit($pdo, 'register:'.$ip, 20);
        $hash = password_hash($pin, PASSWORD_DEFAULT);
        $pdo->beginTransaction();
        dv_query($pdo, 'INSERT INTO members(code,name,registered,pin_hash) VALUES(?,?,?,?)',
            [bin2hex(random_bytes(8)),$name,(int)!$admin,$hash]);
        if (!$admin) dv_member_finish($pdo, (int)$pdo->lastInsertId());
    } elseif ($action === 'login' || $action === 'change_pin') {
        $pin = dv_member_pin($body['pin'] ?? null);
        $change = $action === 'change_pin';
        if ($change) {
            $newPin = dv_member_pin($body['newPin'] ?? null);
            $me = dv_account($pdo);
            if (!$me) dicevote_fail('LOGIN_REQUIRED', '请重新登录。', 401);
            $identity = $me['code'];
        } else {
            $identity = is_string($body['identity'] ?? null) ? trim($body['identity']) : '';
            if ($identity === '' || dicevote_len($identity)>16) dicevote_fail('BAD_IDENTITY', '请输入账号名或选择成员。');
        }
        dv_member_limit($pdo, 'login:'.$ip, 60);
        // 公开码长 16 位，账号名最多 12 字，查找范围互不重叠。
        $field = preg_match('/^[0-9a-f]{16}$/iD', $identity) ? 'code' : 'name';
        if ($field === 'code') $identity = strtolower($identity);
        $row = dv_query($pdo, "SELECT id,enabled,pin_hash FROM members WHERE $field=?", [$identity])->fetch();
        if ($row) dv_member_limit($pdo, 'pin:'.$row['id'], 8);
        if (!$row || !$row['enabled'] || !password_verify($pin, $row['pin_hash'])) {
            dicevote_fail('BAD_LOGIN', '账号或 PIN 不正确，或成员已禁用。', 401);
        }
        if ($change) {
            if ($newPin === $pin) dicevote_fail('SAME_PIN', '新 PIN 不能与原 PIN 相同。');
            $newHash = password_hash($newPin, PASSWORD_DEFAULT);
        }
        $id = (int)$row['id'];
        $pdo->beginTransaction();
        // 散列验证期间不占行锁；提交前复核成员、旧凭据和登录状态。
        $locked = dv_query($pdo, "SELECT pin_hash FROM members WHERE id=? AND $field=? AND enabled=1", [$id,$identity])->fetchColumn();
        if ($locked !== $row['pin_hash'] || ($change && (dv_account($pdo)['id'] ?? null) !== $id)) {
            dicevote_fail('CHANGED', '成员状态已改变，请重新登录。', 409);
        }
        if ($change) {
            dv_query($pdo, 'UPDATE members SET pin_hash=? WHERE id=?', [$newHash,$id]);
            dv_query($pdo, 'DELETE FROM member_sessions WHERE member_id=?', [$id]);
        } else {
            dv_query($pdo, 'UPDATE members SET registered=1 WHERE id=?', [$id]);
        }
        dv_member_clear_limit($pdo, $id);
        dv_member_finish($pdo, $id);
    } elseif ($admin) {
        $code = dv_member_code($body['code'] ?? null);
        $pdo->beginTransaction();
        if ($action === 'link') {
            dv_member_link($pdo, $code, dv_member_code($body['source'] ?? null));
        } else {
            $id = dv_query($pdo, 'SELECT id FROM members WHERE code=?', [$code])->fetchColumn();
            if (!$id) dicevote_fail('NOT_FOUND', '成员不存在。', 404);
            if ($action === 'update') {
                $name = dv_member_name($body['name'] ?? null);
                $enabled = $body['enabled'] ?? null;
                if (!in_array($enabled, [true,false,1,0], true)) dicevote_fail('BAD_STATUS', '请选择启用状态。');
                dv_query($pdo, 'UPDATE members SET name=?,enabled=? WHERE id=?', [$name,(int)$enabled,$id]);
            } else {
                $pin = dv_member_pin($body['pin'] ?? null);
                dv_query($pdo, 'UPDATE members SET pin_hash=? WHERE id=?', [password_hash($pin, PASSWORD_DEFAULT),$id]);
                dv_member_clear_limit($pdo, (int)$id);
            }
            if ($action === 'reset_pin' || !$enabled) {
                dv_query($pdo, 'DELETE FROM member_sessions WHERE member_id=?', [$id]);
            }
        }
    } else {
        dicevote_fail('UNKNOWN', '不支持这个操作。');
    }
    $pdo->commit();
    dicevote_respond(dv_member_list($pdo));
} catch (PDOException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    if (dicevote_is_unique($e)) {
        if ($action === 'link') dicevote_fail('LINK_CONFLICT', '双方记录冲突，未执行合并。', 409);
        dicevote_fail('NAME_TAKEN', '账号名已存在，请换一个。', 409);
    }
    throw $e;
}
