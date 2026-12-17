<?php
require_once __DIR__ . '/lib.php';
require_once __DIR__ . '/attendance_stats.php';

$db = dicevote_db();
$me = dv_account($db);
if (!$me) dicevote_fail('LOGIN_REQUIRED','请先登录。',401);
$votes = [];
$rows = dv_query($db, 'SELECT r.poll_date,r.title,r.type,p.name,p.submitted_at FROM players p
    JOIN rounds r ON r.id=p.round_id WHERE p.member_id=? ORDER BY p.id DESC', [$me['id']]);
foreach ($rows as $row) {
    $votes[] = ['date'=>$row['poll_date'], 'type'=>$row['type'], 'name'=>$row['name'],
        'title'=>$row['title'] ?: dicevote_poll_title($row), 'url'=>dicevote_public_path($row),
        'submitted'=>$row['submitted_at'] !== null];
}
$history = null;
if ($me['role'] === 'core' || dicevote_admin_cookie_ok()) {
    // 全员共享只授予参与过开放共享场次的核心成员。
    $all = dicevote_admin_cookie_ok() || dv_query($db, "SELECT 1 FROM attendance_sessions s
        JOIN players p ON p.round_id=s.round_id WHERE s.shared=1 AND s.status<>'cancelled'
        AND p.kind='invite' AND p.member_id=? LIMIT 1",[$me['id']])->fetchColumn();
    $period = dicevote_body()['period'] ?? 'all';
    $history = dv_history($db,$me['id'],$all,is_string($period) ? $period : 'all');
}
dicevote_respond(compact('me','votes','history'));
