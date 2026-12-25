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
// 档案共享是后台全局开关；管理员始终可以查看全员档案。
$shared = dicevote_setting($db, 'share_profiles') === '1';
$adminView = dicevote_admin_cookie_ok();
$period = dicevote_body()['period'] ?? 'all';
$history = dv_history($db,$me['id'],$adminView || $shared,is_string($period) ? $period : 'all');
dicevote_respond(compact('me','votes','history') + ['shared'=>$shared, 'admin_view'=>$adminView]);
