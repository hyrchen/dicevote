<?php
/** 场次操作按 date + type 定位。游戏库管理与场次共用登录态。 */
require_once __DIR__ . '/lib.php';

$pdo = dicevote_db();
$body = dicevote_body();
$action = isset($body['action']) && is_string($body['action']) ? $body['action'] : '';
$page = isset($body['page']) && is_int($body['page']) ? $body['page'] : 1;
$date = isset($body['date']) && is_string($body['date']) ? trim($body['date']) : '';

if ($action === 'login') {
    dicevote_admin_rate_limit();
    $key = isset($body['key']) && is_string($body['key']) ? trim($body['key']) : '';
    if (!dicevote_admin_ok($key)) {
        dicevote_fail('FORBIDDEN', '口令不对。', 403);
    }
    dicevote_admin_rate_limit_clear();
    dicevote_admin_set_cookie();
    dicevote_respond(['ok' => true] + dicevote_admin_page($pdo, 1));
}

if ($action === 'logout') {
    dicevote_admin_set_cookie(true);
    dicevote_respond(['ok' => true]);
}

if (!dicevote_admin_cookie_ok()) {
    dicevote_fail('FORBIDDEN', '先登录。', 401);
}

if ($action === 'scores' || $action === 'save_scores') {
    if ($action === 'save_scores') {
        dicevote_save_scores($pdo, is_array($body['rules'] ?? null) ? $body['rules'] : []);
    }
    dicevote_respond(['ok' => true, 'defaults' => DICEVOTE_SCORE_DEFAULTS, 'rules' => dicevote_score_rules($pdo)]);
}

if ($action === 'list') {
    dicevote_respond(['ok' => true] + dicevote_admin_page($pdo, $page));
}

if (in_array($action, ['games', 'game_save', 'game_toggle'], true)) {
    dicevote_manage_games($pdo, $action, $body);
}

$type = is_string($body['type'] ?? null) ? $body['type'] : '';
if ($action === 'set_status') {
    $poll = dicevote_admin_poll($pdo, $date, $type);
    $status = $body['status'] ?? null;
    if (!in_array($status, ['open', 'closed'], true)) {
        dicevote_fail('BAD_STATUS', '请选择开启或关闭。');
    }
    $pdo->prepare('UPDATE rounds SET status = ? WHERE id = ?')->execute([$status, $poll['id']]);
    dicevote_respond(['ok' => true] + dicevote_admin_page($pdo, $page));
}

if ($action === 'create') {
    $poll = dicevote_poll_create($pdo, $date, $type, $body);
    // 新建的这一场按日期倒序排在第几页，就翻到那一页
    $page = dicevote_admin_page_of($pdo, $date, $type);
    dicevote_respond(['ok' => true] + dicevote_admin_page($pdo, $page) + ['created' => (string) $poll['poll_date']]);
}

if ($action === 'reset') {
    $poll = dicevote_admin_poll($pdo, $date, $type);
    dicevote_poll_reset($pdo, $poll);
    dicevote_respond(['ok' => true] + dicevote_admin_page($pdo, $page) + ['players' => dicevote_admin_players($pdo, $poll)]);
}

if ($action === 'delete_poll') {
    $poll = dicevote_admin_poll($pdo, $date, $type);
    dicevote_poll_delete($pdo, $poll);
    dicevote_respond(['ok' => true, 'deleted' => $date] + dicevote_admin_page($pdo, $page));
}

if ($action === 'players') {
    $poll = dicevote_admin_poll($pdo, $date, $type);
    dicevote_respond(['ok' => true, 'players' => dicevote_admin_players($pdo, $poll)]);
}

if ($action === 'remove_player') {
    $poll = dicevote_admin_poll($pdo, $date, $type);
    $seat = isset($body['seat']) && is_int($body['seat']) ? $body['seat'] : 0;
    if ($seat < 1) {
        dicevote_fail('BAD_SEAT', '这个人不在这一场里。', 404);
    }

    $stmt = $pdo->prepare('DELETE FROM players WHERE round_id = ? AND seat = ?');
    $stmt->execute([(int) $poll['id'], $seat]);
    if ($stmt->rowCount() === 0) {
        dicevote_fail('NO_PLAYER', '这个人不在这一场里。', 404);
    }

    dicevote_respond(['ok' => true, 'players' => dicevote_admin_players($pdo, $poll)] + dicevote_admin_page($pdo, $page));
}

if ($action === 'rotate_token') {
    $poll = dicevote_admin_poll($pdo, $date, $type);
    $kind = isset($body['kind']) && is_string($body['kind']) ? $body['kind'] : '';
    if ($kind !== 'invite' && ($kind !== 'guest' || $type === 'time')) {
        dicevote_fail('BAD_KIND', '本场没有这种链接。', 400);
    }

    // 只换链接令牌，不动已经领过票的人：他们的身份在自己的浏览器里
    $column = $kind === 'invite' ? 'invite_token' : 'guest_token';
    $token = ($kind === 'invite' ? 'inv-' : 'gst-') . bin2hex(random_bytes(9));
    $stmt = $pdo->prepare("UPDATE rounds SET {$column} = ? WHERE id = ?");
    $stmt->execute([$token, (int) $poll['id']]);

    dicevote_respond(['ok' => true] + dicevote_admin_page($pdo, $page));
}

dicevote_fail('UNKNOWN_ACTION', '没这个操作。');

/* ---------------- 列表 ---------------- */

/** 取某一场，没有就 404 */
function dicevote_admin_poll(PDO $pdo, string $date, string $type): array
{
    $poll = $date !== '' ? dicevote_poll_by_date($pdo, $date, $type) : null;
    if (!$poll) {
        dicevote_fail('NO_POLL', ($date !== '' ? $date : '这一天') . ' 没有投票。', 404);
    }
    return $poll;
}

/** 某一天的投票按日期倒序排在哪一页 */
function dicevote_admin_page_of(PDO $pdo, string $date, string $type): int
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM rounds WHERE poll_date > ? OR (poll_date = ? AND type > ?)');
    $stmt->execute([$date, $date, $type]);
    return intdiv((int) $stmt->fetchColumn(), DICEVOTE_ADMIN_PAGE_SIZE) + 1;
}

/** 取一页投票，按日期倒序 */
function dicevote_admin_page(PDO $pdo, int $page): array
{
    $total = (int) $pdo->query('SELECT COUNT(*) FROM rounds')->fetchColumn();
    $pages = max(1, (int) ceil($total / DICEVOTE_ADMIN_PAGE_SIZE));
    $page = min(max(1, $page), $pages);

    $stmt = $pdo->prepare('SELECT * FROM rounds ORDER BY poll_date DESC, type DESC LIMIT ? OFFSET ?');
    $stmt->bindValue(1, DICEVOTE_ADMIN_PAGE_SIZE, PDO::PARAM_INT);
    $stmt->bindValue(2, ($page - 1) * DICEVOTE_ADMIN_PAGE_SIZE, PDO::PARAM_INT);
    $stmt->execute();
    $rows = $stmt->fetchAll();

    // 这一页每场的人数，一次查完
    $counts = [];
    if ($rows) {
        $ids = array_map(static function (array $row): int { return (int) $row['id']; }, $rows);
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $pdo->prepare(
            "SELECT round_id,
                    SUM(kind = 'invite') AS invite,
                    SUM(kind = 'guest') AS guest,
                    SUM(submitted_at IS NOT NULL) AS submitted
             FROM players WHERE round_id IN ($marks) GROUP BY round_id"
        );
        $stmt->execute($ids);
        foreach ($stmt->fetchAll() as $row) {
            $counts[(int) $row['round_id']] = $row;
        }
    }

    $polls = [];
    foreach ($rows as $row) {
        $polls[] = dicevote_admin_poll_row($row, $counts[(int) $row['id']] ?? []);
    }

    return ['polls' => $polls, 'page' => $page, 'pages' => $pages, 'total' => $total];
}

function dicevote_admin_poll_row(array $poll, array $counts): array
{
    $date = (string) $poll['poll_date'];
    $base = dicevote_base_url() . dicevote_public_path($poll);

    return [
        'date'      => $date,
        'type'      => $poll['type'],
        'title'     => $poll['title'],
        'status'    => $poll['status'],
        'game_ids'  => dicevote_decode_list($poll['game_ids']),
        'invite'    => (int) ($counts['invite'] ?? 0),
        'guest'     => (int) ($counts['guest'] ?? 0),
        'submitted' => (int) ($counts['submitted'] ?? 0),
        'links'     => [
            'invite' => $base . $poll['invite_token'] . '/',
            'guest'  => $poll['type'] === 'time' ? null : $base . $poll['guest_token'] . '/',
            'public' => $base,
        ],
    ];
}

/** 这一场的投票人，按受邀、普通分组，座位号从小到大 */
function dicevote_admin_players(PDO $pdo, array $poll): array
{
    $out = [];
    foreach (dicevote_poll_players($pdo, (int) $poll['id']) as $player) {
        $out[] = [
            'seat'      => (int) $player['seat'],
            'name'      => (string) $player['name'],
            'kind'      => (string) $player['kind'],
            'submitted' => dicevote_is_submitted($player),
            'picks'     => count(dicevote_decode_list($player['picks'])),
            'favorites' => count(dicevote_decode_list($player['favorites'])),
            'vetoes'    => count(dicevote_decode_list($player['excluded'])),
            'free'      => count(dicevote_decode_str_list($player['free'])),
            'draws'     => (int) $player['draws'],
        ];
    }
    return $out;
}
