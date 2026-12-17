<?php
require_once __DIR__ . '/lib.php';
require_once __DIR__ . '/attendance_identity.php';

function dv_query(PDO $db, string $sql, array $params): PDOStatement
{
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    return $stmt;
}

function dv_session(PDO $db, int $round): ?array
{
    $s = dv_query($db, 'SELECT * FROM attendance_sessions WHERE round_id=? ORDER BY id DESC LIMIT 1', [$round])->fetch();
    if (!$s) return null;
    return ['id'=>(int)$s['id'], 'start'=>(int)$s['start_at'], 'status'=>$s['status'], 'game'=>$s['game'],
        'public'=>(bool)$s['shared'], 'grace'=>(int)$s['grace'], 'early'=>(int)$s['early'],
        'nudge'=>(int)$s['nudge'], 'urgent'=>(int)$s['urgent'], 'revision'=>(int)$s['revision']];
}

function dv_records(PDO $db, int $session): array
{
    $rows = dv_query($db, 'SELECT id,member_id AS memberId,name,expected,eta,arrived,status,reason,nudges,last_nudge AS lastNudge,delays,version FROM attendance_records WHERE session_id=? ORDER BY id', [$session]);
    return $rows->fetchAll();
}

function dv_event(PDO $db, int $sid, int $rid, string $actor, string $action, string $detail): void
{
    dv_query($db, 'INSERT INTO attendance_events(session_id,record_id,at_time,actor,action,detail) VALUES(?,?,?,?,?,?)',
        [$sid,$rid,time(),$actor,$action,$detail]);
}

function dv_time(string $date, $value): int
{
    if (!is_string($value) || !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D', $value)) {
        dicevote_fail('BAD_TIME', '请填写有效时间。');
    }
    return strtotime($date . ' ' . $value);
}

// 半小时格表示 [起点, 终点)，例如 20:15 仍命中 20:00 这一格。
function dv_expected(int $start, array $slots): ?int
{
    sort($slots, SORT_STRING);
    foreach ($slots as $slot) {
        $from = dv_time(date('Y-m-d', $start), $slot);
        if ($from + 1800 > $start) return max($start, $from);
    }
    return null;
}

function dv_sync(PDO $db, int $round, array $s, bool $reschedule): void
{
    $known = array_column(dv_records($db, $s['id']), null, 'memberId');
    foreach (dv_candidates($db, $round) as $p) {
        $expected = dv_expected($s['start'], $p['slots']);
        $r = $known[$p['memberId']] ?? null;
        if (!$r && $expected !== null) {
            dv_query($db, 'INSERT INTO attendance_records(session_id,member_id,name,expected) VALUES(?,?,?,?)',
                [$s['id'],$p['memberId'],$p['name'],$expected]);
            dv_event($db,$s['id'],(int)$db->lastInsertId(),'管理员','sync',$p['name'].' · 应到 '.date('H:i',$expected));
        } elseif ($r && $reschedule && $r['status'] === 'waiting') {
            // 整场改约时不再重叠的人不算缺席，已签到或请假的记录不改写。
            dv_query($db, 'UPDATE attendance_records SET expected=?,status=?,eta=NULL,version=version+1 WHERE id=?',
                [$expected ?? $r['expected'],$expected === null ? 'excluded' : 'waiting',$r['id']]);
            dv_event($db,$s['id'],$r['id'],'管理员','adjust',date('H:i',$r['expected']).' → '.($expected ? date('H:i',$expected) : '不再参与'));
        }
    }
}

function dv_settings(array $b, string $date): array
{
    $args = [dv_time($date,$b['time'] ?? null)];
    $game = is_string($b['game'] ?? null) ? trim($b['game']) : '';
    if (dicevote_len($game)>80) dicevote_fail('BAD_GAME','游戏名称最多 80 字。');
    $args[] = $game;
    foreach (['grace'=>5,'early'=>15,'nudge'=>15,'urgent'=>30] as $key=>$default) {
        $n = $b[$key] ?? $default;
        if (!is_int($n) || $n<0 || $n>1440) dicevote_fail('BAD_RULE','分钟数应为 0 至 1440 之间的整数。');
        $args[] = $n;
    }
    $args[] = (int)(($b['public'] ?? false) === true);
    return $args;
}

function dv_change(PDO $db, array $s, array $r, array $b, bool $admin, int $now): void
{
    $action = $b['action'];
    $value = $b['time'] ?? '';
    $at = $value === '' ? $now : dv_time(date('Y-m-d',$s['start']),$value);
    // 深夜场的次日凌晨补签。
    if ($value !== '' && $action !== 'adjust' && $at < $r['expected']-43200) $at += 86400;
    $reason = is_string($b['reason'] ?? null) ? trim($b['reason']) : '';
    if (dicevote_len($reason)>160) dicevote_fail('BAD_REASON','备注最多 160 字。');
    $before = dv_summary($r);
    switch ($action) {
        case 'arrive':
            if (!$admin) {
                $at = $now;
                if ($at < $r['expected']-$s['early']*60) dicevote_fail('EARLY','还没开放签到。');
            }
            if ($at > $now || $at < strtotime(date('Y-m-d',$s['start']))-$s['early']*60 || $at >= strtotime(date('Y-m-d',$s['start']))+172800) {
                dicevote_fail('BAD_ARRIVAL','到场时间应在活动当天或次日，且不能在未来。');
            }
            $r['arrived'] = $at;
            $r['status'] = 'arrived';
            $r['reason'] = '';
            break;
        case 'delay':
            if ($at <= max($now,$r['expected']) || $at > $r['expected']+86400) dicevote_fail('BAD_ETA','预计时间应晚于现在和原约定时间。');
            $r['reason'] = $reason;
            $r['eta'] = $at;
            $r['delays']++;
            break;
        case 'leave':
        case 'absent':
        case 'exclude':
        case 'reset':
            $r['status'] = ['leave'=>'leave','absent'=>'absent','reset'=>'waiting','exclude'=>'excluded'][$action];
            $r['arrived'] = $r['eta'] = null;
            $r['reason'] = $reason;
            break;
        case 'nudge':
            if ($now < $r['expected']+$s['nudge']*60) dicevote_fail('TOO_SOON','还没到提醒时间。');
            $r['nudges']++;
            $r['lastNudge'] = $now;
            break;
        case 'adjust':
            $r['expected'] = dv_time(date('Y-m-d',$s['start']),$value);
            break;
        default: dicevote_fail('UNKNOWN','不支持这个操作。');
    }
    dv_query($db,'UPDATE attendance_records SET expected=?,eta=?,arrived=?,status=?,reason=?,nudges=?,last_nudge=?,delays=?,version=version+1 WHERE id=?',
        [$r['expected'],$r['eta'],$r['arrived'],$r['status'],$r['reason'],$r['nudges'],$r['lastNudge'],$r['delays'],$r['id']]);
    dv_event($db,$s['id'],$r['id'],$admin?'管理员':$r['name'],$action,$r['name'].' · '.$before.' → '.dv_summary($r));
}

function dv_summary(array $r): string
{
    $label = ['waiting'=>'待到','arrived'=>'到场','absent'=>'缺席','leave'=>'请假','excluded'=>'不参与'][$r['status']];
    return date('H:i',$r['expected']).' '.$label.($r['arrived'] ? date('m-d H:i',$r['arrived']) : '')
        .($r['eta'] ? ' 预计'.date('m-d H:i',$r['eta']) : '').($r['nudges'] ? ' 已催'.$r['nudges'].'次' : '').' '.$r['reason'];
}
