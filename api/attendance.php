<?php
require_once __DIR__ . '/attendance_lib.php';
require_once __DIR__ . '/attendance_stats.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0])) !== 'application/json') {
    dicevote_fail('BAD_REQUEST','需要 JSON 请求。',415);
}
$db = dicevote_db();
// 停票只冻结选票，集合的签到和结算有独立生命周期。
$poll = dicevote_require_poll($db, 'read');
if ($poll['type'] === 'game') dicevote_fail('WRONG_TYPE','仅游戏投票没有集合。',403);
$round = (int)$poll['id'];
$date = $poll['poll_date'];
$b = dicevote_body();
$action = $b['action'] ?? 'view';
$admin = dicevote_admin_cookie_ok();
$now = time();

// 同一场的批量签到、结算、改约按顺序提交；失败退出时 PDO 回滚整个事务。
$db->beginTransaction();
if (!dv_query($db,'SELECT id FROM rounds WHERE id=? FOR UPDATE',[$round])->fetchColumn()) {
    dicevote_fail('NO_POLL','投票已删除。',404);
}
$player = dicevote_find_player($db,$round,dicevote_token());
$me = ($player['kind'] ?? '') === 'invite' ? dv_member($db,$player) : 0;
$s = dv_session($db,$round);
if ($action === 'recent') {
    $db->commit();
    if (!$me) dicevote_fail('FORBIDDEN','需要受邀票。',403);
    $rows = dv_query($db,"SELECT r.member_id,r.name,r.status,r.expected,r.arrived,r.eta,r.delays,s.start_at,s.grace,s.game
        FROM attendance_records r JOIN attendance_sessions s ON s.id=r.session_id
        WHERE r.member_id=? AND s.status='closed' AND r.status='arrived' AND r.arrived>=?",[$me,strtotime('today -29 days')]);
    $recent = dv_history_data($rows,$me,false,'30',$now);
    dicevote_respond(['slots'=>$recent['people'][0]['slots'] ?? []]);
}
if ($action === 'history') {
    $db->commit();
    if (!$admin && !$me) dicevote_fail('FORBIDDEN','需要受邀票。',403);
    $all = $admin || (!empty($s['public']) && $s['status'] !== 'cancelled');
    dicevote_respond(dv_history($db,$me,$all,(string)($b['period'] ?? 'all')));
}
if ($action !== 'view') {
    if (!$admin && (!$me || !in_array($action,['arrive','leave','delay'],true))) {
        dicevote_fail('FORBIDDEN','没有操作权限。',403);
    }
    if (($b['sessionId'] ?? 0) !== ($s['id'] ?? 0) || ($b['revision'] ?? 0) !== ($s['revision'] ?? 0)) {
        dicevote_fail('STALE','名单已更新，请核对后重试。',409);
    }
    if ($action === 'link' || $action === 'start') {
        if ($s && $s['status'] !== 'cancelled') dicevote_fail('EXISTS','已安排集合。',409);
        if ($action === 'link') {
            dv_link($db,$round,(int)($b['playerId'] ?? 0),(int)($b['memberId'] ?? 0));
        } else {
            $args = dv_settings($b,$date);
            dv_query($db,'INSERT INTO attendance_sessions(start_at,game,grace,early,nudge,urgent,shared,round_id) VALUES(?,?,?,?,?,?,?,?)',[...$args,$round]);
            $s = dv_session($db,$round);
            dv_event($db,$s['id'],0,'管理员','start','开玩 '.date('H:i',$s['start']));
            dv_sync($db,$round,$s,false);
        }
    } else {
        if (!$s || $s['status']==='cancelled' || ($s['status']==='closed' && (!$admin || !in_array($action,['arrive','leave','absent','reset','adjust','exclude','share'],true)))) {
            dicevote_fail('INACTIVE','当前场次不支持此操作。',409);
        }
        $sid = $s['id'];
        dv_query($db,'UPDATE attendance_sessions SET revision=revision+1 WHERE id=?',[$sid]);
        if ($action === 'schedule') {
            $args = dv_settings($b,$date);
            dv_query($db,'UPDATE attendance_sessions SET start_at=?,game=?,grace=?,early=?,nudge=?,urgent=?,shared=? WHERE id=?',[...$args,$sid]);
            dv_event($db,$sid,0,'管理员','schedule',date('H:i',$s['start']).' → '.date('H:i',$args[0]).'，宽限 '.$args[2].' 分钟');
            dv_sync($db,$round,dv_session($db,$round),$s['start'] !== $args[0]);
        } elseif ($action === 'share') {
            $shared = ($b['public'] ?? false) === true;
            dv_query($db,'UPDATE attendance_sessions SET shared=? WHERE id=?',[(int)$shared,$sid]);
            dv_event($db,$sid,0,'管理员','share',$shared?'开放档案':'关闭共享');
        } elseif ($action === 'sync') {
            dv_sync($db,$round,$s,false);
        } elseif ($action === 'cancel' || $action === 'close') {
            if ($action === 'close') {
                foreach (dv_records($db,$sid) as $r) {
                    if ($r['status'] !== 'waiting') continue;
                    if ($r['expected'] > $now) dicevote_fail('EARLY','还有未到约定时间的成员，请稍后结算或先排除。');
                    dv_change($db,$s,$r,['action'=>'absent'],true,$now);
                }
            }
            dv_query($db,'UPDATE attendance_sessions SET status=?,closed_at=? WHERE id=?',[$action==='close'?'closed':'cancelled',$now,$sid]);
            dv_event($db,$sid,0,'管理员',$action,$action==='close'?'已结算':'已取消');
        } else {
            $records = array_column(dv_records($db,$sid),null,'id');
            $ids = $b['ids'] ?? [];
            if (!is_array($ids) || !$ids || count($ids)!==count(array_unique($ids))) dicevote_fail('NO_TARGET','请重新选择成员。');
            foreach ($ids as $id) {
                $r = is_int($id) ? ($records[$id] ?? null) : null;
                if (!$r || (!$admin && ($r['memberId'] !== $me || $r['status'] !== 'waiting'))) dicevote_fail('FORBIDDEN','只能操作自己的待到记录。',403);
                if (in_array($action,['delay','nudge'],true) && $r['status'] !== 'waiting') dicevote_fail('CHANGED','成员状态已经改变。',409);
                dv_change($db,$s,$r,$b,$admin,$now);
            }
        }
    }
    $s = dv_session($db,$round);
}
$candidates = $admin ? dv_candidates($db,$round) : [];
$members = $admin && (!$s || $s['status']==='cancelled') ? dv_members($db) : [];
$rows = $s ? dv_records($db,$s['id']) : [];
$excluded = $admin ? array_values(array_filter($rows,fn($r)=>$r['status']==='excluded')) : [];
$records = array_values(array_filter($rows,fn($r)=>$r['status']!=='excluded'));
foreach ($records as &$row) {
    if (!$admin && $row['memberId'] !== $me) $row['reason'] = '';
}
unset($row);
$events = $admin && $s ? dv_query($db,'SELECT record_id AS recordId,at_time AS `at`,actor,action,detail FROM attendance_events WHERE session_id=? ORDER BY id DESC',[$s['id']])->fetchAll() : [];
$db->commit();
dicevote_respond(compact('admin','now','date','me','candidates','members','records','events','excluded') + ['session'=>$s]);
