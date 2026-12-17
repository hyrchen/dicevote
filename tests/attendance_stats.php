<?php
declare(strict_types=1);
require_once __DIR__ . '/../api/attendance_stats.php';

// 纯函数回归测试：php tests/attendance_stats.php，无需数据库。
$now = strtotime('2026-03-05 21:00:00 +0800');
$rows = [];
foreach ([300, 301, 'absent', 'leave', 'waiting', 0, -5, 0] as $i => $delta) {
    $start = $now - 3600 - ($i === 7 ? 30 : $i) * 86400;
    $rows[] = [
        'member_id' => 1, 'name' => '甲', 'status' => is_int($delta) ? 'arrived' : $delta,
        'start_at' => $start, 'expected' => $start, 'arrived' => is_int($delta) ? $start + $delta : null,
        'eta' => $start + 1800, 'delays' => 1, 'grace' => 5, 'game' => '测试',
    ];
}
$rows[] = array_replace($rows[7], ['member_id' => 2, 'name' => '乙']);
$all = dv_history_data($rows, 1, true, 'all', $now);
$month = dv_history_data($rows, 1, true, 'month', $now);
$private = dv_history_data($rows, 1, false, '30', $now);
$person = $all['people'][0];
$stats = $person['stats'];
$checks = [
    '宽限期边界、延期不重置' => $stats['onTime'] === 4 && $stats['late'] === 1 && $stats['minutes'] === 5,
    '排除等待和请假' => $stats['total'] === 7 && $stats['valid'] === 6 && $stats['attendance'] === 83.3,
    '上海自然月' => $month['people'][0]['rank']['valid'] === 3,
    '比率榜门槛' => $all['boards']['punctuality'] === [1] && !$month['boards']['punctuality'],
    '近 30 天实际到场时段' => $person['slots'] === ['20:00–20:30' => 3, '19:30–20:00' => 1],
    '档案不随榜单变化' => $person['slots'] === $month['people'][0]['slots'] && $stats === $month['people'][0]['stats'],
    '私有档案' => count($private['people']) === 1 && !$private['boards'],
];
foreach ($checks as $case => $passed) {
    if (!$passed) {
        throw new RuntimeException($case);
    }
}
echo "attendance_stats OK\n";
