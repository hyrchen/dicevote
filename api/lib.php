<?php
/** 一天内按类型区分场次，每场领票时按成员身份确定票种。 */
require_once __DIR__ . '/catalog.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/price_lib.php';
require_once __DIR__ . '/scoring.php';
require_once __DIR__ . '/member_lib.php';

function dv_query(PDO $db, string $sql, array $params): PDOStatement
{
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    return $stmt;
}

const DICEVOTE_KIND_INVITE = 'invite';
const DICEVOTE_KIND_GUEST = 'guest';

/* ---------------- 投票 ---------------- */

const DICEVOTE_TYPES = ['both' => '游戏和时间', 'game' => '游戏投票', 'time' => '时间投票'];
const DICEVOTE_ROUTE = '#^/p/(\d{4}-\d{2}-\d{2})/(both|game|time)/?$#';

const DICEVOTE_QUESTIONS = ['time' => '几点玩？', 'game' => '玩什么？', 'both' => '玩什么？几点玩？'];

function dicevote_poll_title(array $poll): string
{
    $date = new DateTimeImmutable($poll['poll_date']);
    return $date->format('Y年n月j日') . DICEVOTE_QUESTIONS[$poll['type']];
}

function dicevote_public_path(array $poll): string
{
    return '/p/' . $poll['poll_date'] . '/' . $poll['type'] . '/';
}

function dicevote_poll_by_date(PDO $pdo, string $date, string $type): ?array
{
    if (!isset(DICEVOTE_TYPES[$type]) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $m)
        || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) return null;
    $stmt = $pdo->prepare('SELECT * FROM rounds WHERE poll_date = ? AND type = ?');
    $stmt->execute([$date, $type]);
    return $stmt->fetch() ?: null;
}

function dicevote_poll_create(PDO $pdo, string $date, string $type, array $body): array
{
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $m) || (int) $m[1] < 1000
        || !checkdate((int) $m[2], (int) $m[3], (int) $m[1]) || !isset(DICEVOTE_TYPES[$type])) {
        dicevote_fail('BAD_POLL', '请选择有效日期和投票类型。');
    }
    $title = dicevote_field($body['title'] ?? '', '标题', 80);
    $ids = [];
    if ($type !== 'time') {
        $selected = $body['game_ids'] ?? [];
        if (!is_array($selected) || count($selected) !== count(array_filter($selected, 'is_int'))) {
            dicevote_fail('BAD_GAMES', '游戏列表格式错误。');
        }
        $wanted = array_flip($selected);
        foreach (dicevote_games($pdo) as $id => $game) {
            if ($game['enabled'] && isset($wanted[$id])) $ids[] = $id;
        }
        if (count($ids) < DICEVOTE_POOL || count($ids) !== count($selected)) {
            dicevote_fail('BAD_GAMES', '请至少选择三个不同且已启用的游戏。');
        }
    }
    $stmt = $pdo->prepare('INSERT INTO rounds (poll_date, type, title, game_ids)
                           VALUES (?, ?, ?, ?)');
    try {
        $stmt->execute([$date, $type, $title, json_encode($ids)]);
    } catch (PDOException $e) {
        if (($e->errorInfo[1] ?? 0) != 1062) throw $e;
        dicevote_fail('POLL_EXISTS', $date . ' 已有同类型投票。', 409);
    }
    return dicevote_poll_by_date($pdo, $date, $type);
}

/** 清空这一场的票，投票本身和两条链接不变 */
function dicevote_poll_reset(PDO $pdo, array $poll): void
{
    $stmt = $pdo->prepare('DELETE FROM players WHERE round_id = ?');
    $stmt->execute([(int) $poll['id']]);
}

/** 连投票带票一起删掉，链接跟着失效，不可恢复 */
function dicevote_poll_delete(PDO $pdo, array $poll): void
{
    $id = (int) $poll['id'];
    $pdo->prepare('DELETE FROM players WHERE round_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM rounds WHERE id = ?')->execute([$id]);
}

function dicevote_poll_players(PDO $pdo, int $pollId): array
{
    $stmt = $pdo->prepare('SELECT * FROM players WHERE round_id = ? ORDER BY kind, seat, id');
    $stmt->execute([$pollId]);
    return $stmt->fetchAll();
}

/** 只读接口显式传 read，其他接口默认要求开启。 */
function dicevote_require_poll(PDO $pdo, string $operation = 'write'): array
{
    $date = is_string($_GET['d'] ?? null) ? $_GET['d'] : '';
    $type = is_string($_GET['k'] ?? null) ? $_GET['k'] : '';
    $poll = dicevote_poll_by_date($pdo, $date, $type);
    if (!$poll) dicevote_fail('NO_POLL', '找不到这场投票。', 404);
    if ($operation !== 'read' && $poll['status'] !== 'open') {
        dicevote_fail('POLL_CLOSED', '投票已关闭，只能查看结果。', 409);
    }
    if (($operation === 'game' && $type === 'time') || ($operation === 'time' && $type === 'game')) {
        dicevote_fail('WRONG_TYPE', '本场不支持这项操作。', 403);
    }
    return $poll;
}

// 成员票只能凭已验证的会话读取；游客令牌永远不能访问成员票。
function dicevote_find_player(PDO $pdo, int $pollId): ?array
{
    $account = dv_account($pdo);
    if ($account) {
        return dv_query($pdo,'SELECT * FROM players WHERE round_id=? AND member_id=?',[$pollId,$account['id']])->fetch() ?: null;
    }
    $token = dicevote_token();
    if (strlen($token)!==32) return null;
    return dv_query($pdo,'SELECT * FROM players WHERE round_id=? AND member_id IS NULL AND token=?',[$pollId,$token])->fetch() ?: null;
}

// 防止另一标签页切换账号后，旧表单覆盖新账号的票。
function dv_check_writer(?array $account): void
{
    if (($_SERVER['HTTP_X_DICEVOTE_MEMBER'] ?? '') !== ($account['code'] ?? 'guest')) {
        dicevote_fail('ACCOUNT_CHANGED','当前身份已变化，请刷新页面。',409);
    }
}

function dicevote_require_player(PDO $pdo, array $poll): array
{
    $account = dv_account($pdo);
    dv_check_writer($account);
    $player = dicevote_find_player($pdo, (int)$poll['id']);
    if (!$player) dicevote_fail('NOT_JOINED', '请先填写本场昵称。', 401);
    if ($player['kind'] === 'invite' && ($account['role'] ?? '') !== 'core') {
        dicevote_fail('ROLE_CHANGED','本场核心票已转为只读。',403);
    }
    return $player;
}

/* ---------------- 小工具 ---------------- */

/** 整数数组：请求体里是数组，数据库里是 JSON 字符串 */
function dicevote_decode_list($value): array
{
    if (is_array($value)) {
        $decoded = $value;
    } elseif (is_string($value) && $value !== '') {
        $decoded = json_decode($value, true);
    } else {
        return [];
    }
    if (!is_array($decoded)) {
        return [];
    }
    $out = [];
    foreach ($decoded as $item) {
        if (is_int($item) || (is_string($item) && ctype_digit($item))) {
            $out[] = (int) $item;
        }
    }
    return $out;
}

/** 时段 key 这种字符串数组：请求体里是数组，数据库里是 JSON 字符串 */
function dicevote_decode_str_list($value): array
{
    if (is_array($value)) {
        $decoded = $value;
    } elseif (is_string($value) && $value !== '') {
        $decoded = json_decode($value, true);
    } else {
        return [];
    }
    if (!is_array($decoded)) {
        return [];
    }
    $out = [];
    foreach ($decoded as $item) {
        if (is_string($item) && $item !== '') {
            $out[] = $item;
        }
    }
    return $out;
}

function dicevote_is_submitted(array $player): bool
{
    return $player['submitted_at'] !== null;
}

function dicevote_max_exclude(array $poll): int
{
    return max(0, count(dicevote_decode_list($poll['game_ids'])) - DICEVOTE_POOL);
}

/* ---------------- 时间表 ---------------- */

/**
 * 投票当天的 48 个半小时刻度，值就是开始时间（19:00 表示 19:00–19:30）。
 * 投票本来就是某一天，所以表里只有时间，不带日期。
 */
function dicevote_time_keys(): array
{
    static $times = null;
    if ($times !== null) {
        return $times;
    }
    $times = [];
    for ($h = 0; $h < 24; $h++) {
        $times[] = sprintf('%02d:00', $h);
        $times[] = sprintf('%02d:30', $h);
    }
    return $times;
}

/** 受邀的人里，每个人勾了哪些时段 */
function dicevote_availability(array $players): array
{
    $filled = 0;
    $counts = [];

    foreach ($players as $player) {
        if ($player['kind'] !== DICEVOTE_KIND_INVITE) {
            continue;
        }
        $slots = dicevote_decode_str_list($player['free']);
        if (!$slots) {
            continue;
        }
        $filled++;
        foreach ($slots as $key) {
            $counts[$key] = ($counts[$key] ?? 0) + 1;
        }
    }

    $out = [];
    foreach ($counts as $key => $count) {
        $out[] = ['key' => $key, 'count' => $count];
    }

    return ['filled' => $filled, 'list' => $out];
}

/* ---------------- 计分 ---------------- */

/**
 * 把一串半小时刻度合并成连续区间，前后挨着的写在一起：
 *   ['19:00','19:30','20:00','20:30','22:00'] → ['19:00–21:00', '22:00–22:30']
 */
function dicevote_ranges(array $slots): array
{
    $times = dicevote_time_keys();
    $index = array_flip($times);

    $picked = [];
    foreach ($slots as $slot) {
        if (isset($index[$slot])) {
            $picked[$index[$slot]] = true;
        }
    }
    if (!$picked) {
        return [];
    }

    $keys = array_keys($picked);
    sort($keys);

    $out = [];
    $from = $keys[0];
    $to = $keys[0];
    $flush = static function (int $a, int $b) use ($times, &$out): void {
        $end = $b + 1 < count($times) ? $times[$b + 1] : '24:00';
        $out[] = $times[$a] . '–' . $end;
    };

    $count = count($keys);
    for ($i = 1; $i < $count; $i++) {
        if ($keys[$i] === $to + 1) {
            $to = $keys[$i];
            continue;
        }
        $flush($from, $to);
        $from = $keys[$i];
        $to = $keys[$i];
    }
    $flush($from, $to);

    return $out;
}

/**
 * 口碑分：把三个 0-10 的源加权平均，再折成 设置的口碑满分，TGA 另算。
 * 缺哪个源就不占那个权重，按剩下的重新分配，所以《我的世界》只有 IGN 也不会被拉低。
 * Steam 用全语言好评率：50% 记 0 分、100% 记 10 分，压测过的差评轰炸才看得出来。
 */
function dicevote_rating_parts(array $game, array $rules): array
{
    $rating = $game['rating'] ?? [];
    $sources = [];

    if (isset($rating['heybox']) && is_numeric($rating['heybox'])) {
        $sources['heybox'] = max(0.0, min(10.0, (float) $rating['heybox']));
    }
    if (isset($rating['steam']) && is_numeric($rating['steam'])) {
        $sources['steam'] = max(0.0, min(10.0, ((float) $rating['steam'] - 50) / 5));
    }
    if (isset($rating['ign']) && is_numeric($rating['ign'])) {
        $sources['ign'] = max(0.0, min(10.0, (float) $rating['ign']));
    }

    $weighted = 0.0;
    $weight = 0.0;
    foreach ($sources as $key => $value) {
        $w = $rules['ratingWeights'][$key] ?? 0.0;
        $weighted += $value * $w;
        $weight += $w;
    }
    $composite = $weight > 0 ? $weighted / $weight : 0.0;

    $tga = 0.0;
    // 每款游戏只取一次 TGA 奖励；获奖优先于提名。
    foreach ($game['awards'] ?? [] as $award) {
        if ($award['body'] !== 'tga') continue;
        $tga = $award['won'] ? $rules['tgaWin'] : $rules['tgaNom'];
        if ($award['won']) break;
    }

    return [
        'composite' => round($composite, 2),
        'tga'       => $tga,
        'bonus'     => round($composite / 10 * $rules['ratingScale'] + $tga, 1),
    ];
}

/** 顺位分、普通票上限、划掉扣分和口碑奖励使用同一份规则。 */
function dicevote_tally(array $players, array $games, array $rules): array
{
    $slots = count($rules['draws']);

    $per = [];
    $firsts = [];
    $ballots = [];

    $touch = static function (int $gameId) use (&$per): void {
        if (!isset($per[$gameId])) {
            $per[$gameId] = ['favorites' => 0.0, 'draws' => 0.0, 'guests' => 0.0, 'vetoes' => 0.0];
        }
    };

    foreach ($players as $player) {
        $seat = (int) $player['seat'];
        $name = (string) $player['name'];
        $kind = (string) $player['kind'];
        $favorites = dicevote_decode_list($player['favorites']);
        $submitted = dicevote_is_submitted($player);

        $ballot = [
            'seat'       => $seat,
            'name'       => $name,
            'kind'       => $kind,
            'favorites'  => $favorites,
            'draws'      => (int) $player['draws'],
            // 这个人有空的时段，已经合并成连续区间
            'free'       => dicevote_ranges(dicevote_decode_str_list($player['free'])),
            'favPicks'   => [],
            'picks'      => [],
            'vetoes'     => [],
            'guestPicks' => [],
        ];

        if ($kind === DICEVOTE_KIND_GUEST) {
            if ($submitted) {
                foreach ($favorites as $index => $gameId) {
                    $weight = $rules['guests'][$index] ?? 0;
                    $touch($gameId);
                    $per[$gameId]['guests'] += $weight;
                    $ballot['guestPicks'][] = ['gameId' => $gameId, 'weight' => $weight];
                }
            }
            if ($ballot['guestPicks']) {
                $ballots[] = $ballot;
            }
            continue;
        }

        // 心头好：按顺位给分，不管后来有没有抽到
        foreach ($favorites as $index => $gameId) {
            $weight = $rules['favorites'][$index] ?? 0;
            $touch($gameId);
            $per[$gameId]['favorites'] += $weight;
            $ballot['favPicks'][] = ['gameId' => $gameId, 'weight' => $weight];
        }

        foreach (dicevote_decode_list($player['excluded']) as $gameId) {
            $touch($gameId);
            $per[$gameId]['vetoes'] += $rules['veto'];
            $ballot['vetoes'][] = ['gameId' => $gameId, 'weight' => $rules['veto']];
        }

        $picks = dicevote_decode_list($player['picks']);
        if ($submitted && count($picks) === $slots) {
            foreach ($picks as $index => $gameId) {
                $weight = $rules['draws'][$index] ?? 0;
                $touch($gameId);
                $per[$gameId]['draws'] += $weight;
                if ($index === 0) {
                    $firsts[$gameId] = ($firsts[$gameId] ?? 0) + 1;
                }
                $ballot['picks'][] = ['gameId' => $gameId, 'weight' => $weight];
            }
        }

        if ($ballot['favPicks'] || $ballot['picks'] || $ballot['vetoes']) {
            $ballots[] = $ballot;
        }
    }

    $gameIds = array_keys($per);
    sort($gameIds);

    $rows = [];
    foreach ($gameIds as $gameId) {
        $game = $games[$gameId] ?? [];
        $rating = dicevote_rating_parts($game, $rules);
        $part = $per[$gameId];
        $part['guests'] = min($part['guests'], $rules['guestCap']);

        $total = $part['favorites'] + $part['draws'] + $part['guests'] + $rating['bonus'] + $part['vetoes'];

        $votes = [];
        foreach ($ballots as $ballot) {
            foreach ($ballot['vetoes'] as $v) {
                if ($v['gameId'] === $gameId) {
                    $votes[] = ['seat' => $ballot['seat'], 'name' => $ballot['name'], 'weight' => $v['weight'], 'kind' => 'veto'];
                }
            }
            foreach ($ballot['favPicks'] as $p) {
                if ($p['gameId'] === $gameId) {
                    $votes[] = ['seat' => $ballot['seat'], 'name' => $ballot['name'], 'weight' => $p['weight'], 'kind' => 'fav'];
                }
            }
            foreach ($ballot['picks'] as $p) {
                if ($p['gameId'] === $gameId) {
                    $votes[] = ['seat' => $ballot['seat'], 'name' => $ballot['name'], 'weight' => $p['weight'], 'kind' => 'pick'];
                }
            }
            foreach ($ballot['guestPicks'] as $p) {
                if ($p['gameId'] === $gameId) {
                    $votes[] = ['seat' => $ballot['seat'], 'name' => $ballot['name'], 'weight' => $p['weight'], 'kind' => 'guest'];
                }
            }
        }

        $rows[] = [
            'gameId'  => (int) $gameId,
            'total'   => round($total, 1),
            'parts'   => [
                'favorites' => round($part['favorites'], 1),
                'draws'     => round($part['draws'], 1),
                'guests'    => round($part['guests'], 1),
                'rating'    => $rating['bonus'],
                'vetoes'    => round($part['vetoes'], 1),
            ],
            'votes'   => $votes,
            '_firsts' => (int) ($firsts[$gameId] ?? 0),
        ];
    }

    usort($rows, static function (array $a, array $b): int {
        return $b['total'] <=> $a['total']
            ?: $b['parts']['favorites'] <=> $a['parts']['favorites']
            ?: $b['_firsts'] <=> $a['_firsts']
            ?: $b['parts']['rating'] <=> $a['parts']['rating']
            ?: $a['gameId'] <=> $b['gameId'];
    });

    $winnerIds = [];
    if ($rows) {
        $best = $rows[0];
        foreach ($rows as $row) {
            if ($row['total'] === $best['total']
                && $row['parts']['favorites'] === $best['parts']['favorites']
                && $row['_firsts'] === $best['_firsts']) {
                $winnerIds[] = $row['gameId'];
            }
        }
    }

    foreach ($rows as $i => $row) {
        unset($rows[$i]['_firsts']);
    }

    return [
        'ballots'   => $ballots,
        'rows'      => $rows,
        'winnerIds' => $winnerIds,
        'tie'       => count($winnerIds) > 1,
        'rules'     => $rules,
    ];
}

/* ---------------- 状态快照 ---------------- */

/** 投票页和结果页共用的一份数据 */
function dicevote_state(PDO $pdo, array $poll, ?array $me): array
{
    $account = dv_account($pdo);
    $kind = ($account['role'] ?? null) === 'core' ? 'invite' : 'guest';
    $players = dicevote_poll_players($pdo, (int) $poll['id']);
    $games = dicevote_games($pdo, dicevote_decode_list($poll['game_ids']));
    $availability = dicevote_availability($players);

    $invite = 0;
    $guest = 0;
    $submitted = 0;
    foreach ($players as $player) {
        if ($player['kind'] === DICEVOTE_KIND_GUEST) {
            $guest++;
        } else {
            $invite++;
        }
        if (dicevote_is_submitted($player)) {
            $submitted++;
        }
    }

    $mine = null;
    if ($me !== null) {
        $mine = [
            'seat'      => (int) $me['seat'],
            'name'      => (string) $me['name'],
            'kind'      => (string) $me['kind'],
            'excluded'  => dicevote_decode_list($me['excluded']),
            'drawn'     => dicevote_decode_list($me['drawn']),
            'picks'     => dicevote_decode_list($me['picks']),
            'free'      => dicevote_decode_str_list($me['free']),
            'favorites' => dicevote_decode_list($me['favorites']),
            'draws'     => (int) $me['draws'],
            'submitted' => dicevote_is_submitted($me),
        ];
    }

    return [
        'ok'     => true,
        'account' => $account,
        'cores' => !$me && !$account && $poll['status'] === 'open'
            ? $pdo->query("SELECT code,name FROM members WHERE enabled=1 AND role='core' ORDER BY id")->fetchAll() : [],
        'round'  => [
            'date'      => (string) $poll['poll_date'],
            'type'      => $poll['type'],
            'status'    => $poll['status'],
            'kind'      => $kind,
            'invite'    => $invite,
            'guest'     => $guest,
            'joined'    => count($players),
            'submitted' => $submitted,
        ],
        'config' => [
            'title'        => dicevote_poll_title($poll),
            'pool'         => DICEVOTE_POOL,
            'maxExclude'   => dicevote_max_exclude($poll),
            'gamesCount'   => count($games),
            'favoritesMax' => DICEVOTE_FAVORITES_MAX,
        ],
        'games'  => array_values($games),
        'me'     => $mine,
        'result' => dicevote_tally($players, $games, dicevote_score_rules($pdo)),
        'prices' => $games ? dicevote_price_map($pdo) : [],
        'time'   => [
            'times'     => dicevote_time_keys(),
            'filled'    => $availability['filled'],
            'available' => $availability['list'],
        ],
    ];
}
