<?php
declare(strict_types=1);

/** 只统计已结算的有效记录；私有档案在查询时即隔离。 */
function dv_history(PDO $pdo, int $me, bool $all, string $period): array
{
    $sql = "SELECT r.member_id, r.name, r.status, r.expected, r.arrived, r.eta, r.delays,
                   s.start_at, s.grace, s.game
            FROM attendance_records r JOIN attendance_sessions s ON s.id = r.session_id
            WHERE s.status = 'closed' AND r.status IN ('arrived','absent','leave')
              AND r.member_id > 0";
    if (!$all) {
        $sql .= ' AND r.member_id = ?';
    }
    $stmt = $pdo->prepare($sql . ' ORDER BY s.start_at DESC, s.id DESC, r.member_id');
    $stmt->execute($all ? [] : [$me]);
    $rows = (static function () use ($stmt) {
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            yield $row;
        }
    })();
    return dv_history_data($rows, $me, $all, $period, time());
}

/** 按开玩时间倒序。档案始终是全部历史，排行按开玩时间筛选，近期时段按实际到场时间筛选。 */
function dv_history_data(iterable $rows, int $me, bool $all, string $period, int $now): array
{
    $zone = new DateTimeZone('Asia/Shanghai');
    $today = (new DateTimeImmutable('@' . $now))->setTimezone($zone)->setTime(0, 0);
    $recent = $today->modify('-29 days')->getTimestamp();
    $period = in_array($period, ['month', '30'], true) ? $period : 'all';
    $since = match ($period) {
        'month' => $today->modify('first day of this month')->getTimestamp(),
        '30' => $recent,
        default => 0,
    };
    $format = static function (int $time, string $pattern) use ($zone): string {
        return (new DateTimeImmutable('@' . $time))->setTimezone($zone)->format($pattern);
    };
    $people = [];
    foreach ($rows as $r) {
        $id = (int)$r['member_id'];
        $status = $r['status'];
        if ($id <= 0 || (!$all && $id !== $me) || !in_array($status, ['arrived', 'leave', 'absent'], true)) {
            continue;
        }
        $start = (int)$r['start_at'];
        $expected = (int)$r['expected'];
        $arrived = $status === 'arrived' ? (int)$r['arrived'] : 0;
        if ($status === 'arrived' && (!$arrived || !$expected)) {
            continue;
        }
        $people[$id] ??= ['id' => $id, 'name' => $r['name'], 'slots' => [], 'history' => []];
        $late = 0;
        if ($arrived) {
            // 宽限期只决定是否迟到，迟到时长从原约定时间起算，延期不重置。
            $delta = $arrived - $expected;
            $status = $delta > (int)$r['grace'] * 60 ? 'late' : 'onTime';
            $late = $status === 'late' ? max(1, intdiv($delta, 60)) : 0;
            if ($arrived >= $recent && $arrived <= $now) {
                $slot = $arrived - $arrived % 1800;
                $key = $format($slot, 'H:i') . '–' . $format($slot + 1800, 'H:i');
                $people[$id]['slots'][$key] = ($people[$id]['slots'][$key] ?? 0) + 1;
            }
        }
        $day = $format($start, 'Y-m-d');
        $clock = static function (int $ts) use ($day, $format): string {
            if (!$ts) {
                return '—';
            }
            return $format($ts, $format($ts, 'Y-m-d') === $day ? 'H:i' : 'm-d H:i');
        };
        $people[$id]['history'][] = [
            'start' => $start, 'date' => $day, 'game' => $r['game'], 'status' => $status,
            'expected' => $clock($expected), 'arrived' => $clock($arrived),
            'eta' => $clock((int)$r['eta']), 'delays' => (int)$r['delays'],
            'lateMinutes' => $late, 'early' => $arrived && $arrived < $expected,
        ];
    }
    foreach ($people as &$person) {
        arsort($person['slots'], SORT_NUMERIC);
        $person['stats'] = dv_history_summary($person['history'], 0);
        if ($all) {
            $person['rank'] = $since ? dv_history_summary($person['history'], $since) : $person['stats'];
        }
    }
    unset($person);
    $boards = [];
    if ($all) {
        foreach (['streak', 'punctuality', 'attendance', 'early', 'absent', 'average', 'minutes', 'gain'] as $metric) {
            $scores = [];
            foreach ($people as $id => $person) {
                $rank = $person['rank'];
                $rate = $metric === 'attendance' || $metric === 'punctuality';
                if ($rate ? $rank['valid'] >= 5 : $rank[$metric] > 0) {
                    $scores[$id] = $rank[$metric];
                }
            }
            arsort($scores, SORT_NUMERIC);
            $boards[$metric] = array_keys($scores);
        }
        foreach ($people as &$person) {
            if (!$since) {
                unset($person['rank']); // 全时期直接复用 stats。
            }
        }
        unset($person);
    }
    return ['me' => $me, 'all' => $all, 'period' => $period, 'people' => array_values($people), 'boards' => $boards];
}

function dv_history_summary(array $history, int $since): array
{
    $s = ['onTime' => 0, 'late' => 0, 'absent' => 0, 'leave' => 0, 'early' => 0,
          'minutes' => 0, 'longest' => 0, 'streak' => 0, 'delays' => 0];
    $run = 0;
    $lastTen = [];
    foreach ($history as $item) {
        if ($item['start'] < $since) {
            break;
        }
        $status = $item['status'];
        $s[$status]++;
        $s['delays'] += $item['delays'];
        if ($status === 'leave') {
            continue;
        }
        $s['early'] += (int)$item['early'];
        $s['minutes'] += $item['lateMinutes'];
        $s['longest'] = max($s['longest'], $item['lateMinutes']);
        $run = $status === 'absent' ? 0 : $run + 1;
        $s['streak'] = max($s['streak'], $run);
        if (count($lastTen) < 10) {
            $lastTen[] = (int)($status === 'onTime');
        }
    }
    $s['attended'] = $s['onTime'] + $s['late'];
    $s['valid'] = $s['attended'] + $s['absent'];
    $s['total'] = $s['valid'] + $s['leave'];
    $s['attendance'] = $s['valid'] ? round(100 * $s['attended'] / $s['valid'], 1) : null;
    $s['punctuality'] = $s['valid'] ? round(100 * $s['onTime'] / $s['valid'], 1) : null;
    $s['average'] = $s['late'] ? round($s['minutes'] / $s['late'], 1) : null;
    $s['gain'] = count($lastTen) === 10
        ? 20 * (array_sum(array_slice($lastTen, 0, 5)) - array_sum(array_slice($lastTen, 5))) : null;
    return $s;
}
