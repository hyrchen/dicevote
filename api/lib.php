<?php
/**
 * 业务逻辑：按天的一场投票、身份、计分、时间表。
 *
 * 一场投票是 rounds 里的一行（poll_date 唯一，一天一场），票在 players 里，
 * kind 区分受邀（invite）和普通（guest）。游戏清单写死在 games.php。
 */
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/price_lib.php';

const DICEVOTE_KIND_INVITE = 'invite';
const DICEVOTE_KIND_GUEST = 'guest';

/* ---------------- 投票 ---------------- */

function dicevote_poll_by_date(PDO $pdo, string $date): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM rounds WHERE poll_date = ? LIMIT 1');
    $stmt->execute([$date]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function dicevote_poll_latest(PDO $pdo): ?array
{
    $row = $pdo->query('SELECT * FROM rounds ORDER BY poll_date DESC LIMIT 1')->fetch();
    return $row ?: null;
}

function dicevote_poll_create(PDO $pdo, string $date): array
{
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m)
        || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
        dicevote_fail('BAD_DATE', '日期填得不对。');
    }
    if (dicevote_poll_by_date($pdo, $date)) {
        dicevote_fail('POLL_EXISTS', $date . ' 已经有一场了，一天只能开一场。', 409);
    }

    $stmt = $pdo->prepare('INSERT INTO rounds (poll_date, invite_token, guest_token) VALUES (?, ?, ?)');
    $stmt->execute([$date, 'inv-' . bin2hex(random_bytes(9)), 'gst-' . bin2hex(random_bytes(9))]);

    return dicevote_poll_by_date($pdo, $date);
}

/** 清空这一天的票，投票本身和两条链接不变 */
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

/** 链接里的令牌决定票种；对不上就是围观 */
function dicevote_token_kind(array $poll, string $token): ?string
{
    if ($token === '') {
        return null;
    }
    if (hash_equals((string) $poll['invite_token'], $token)) {
        return DICEVOTE_KIND_INVITE;
    }
    if (hash_equals((string) $poll['guest_token'], $token)) {
        return DICEVOTE_KIND_GUEST;
    }
    return null;
}

/**
 * 链接里的令牌。
 * 页面地址里它是路径的一段：/p/2026-12-12/inv-xxxx/
 * 接口请求没有这一段，用 ?t= 传。
 */
function dicevote_request_token(): string
{
    $path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);

    if (preg_match('#/p/\d{4}-\d{2}-\d{2}/((?:inv|gst)-[a-z0-9]+)/?#', $path, $m)) {
        return $m[1];
    }

    if (str_starts_with($path, '/api/')) {
        $t = $_GET['t'] ?? '';
        return is_string($t) ? trim($t) : '';
    }

    return '';
}

/** 日期：页面走 /p/2026-12-12/，接口用 ?d=2026-12-12 */
function dicevote_request_date(): string
{
    $path = (string) ($_SERVER['REQUEST_URI'] ?? '');
    if (preg_match('#/p/(\d{4}-\d{2}-\d{2})(?:/|$)#', $path, $m)) {
        return $m[1];
    }
    $d = $_GET['d'] ?? '';
    return is_string($d) ? trim($d) : '';
}

function dicevote_require_poll(PDO $pdo): array
{
    $date = dicevote_request_date();
    $poll = $date !== '' ? dicevote_poll_by_date($pdo, $date) : dicevote_poll_latest($pdo);
    if (!$poll) {
        dicevote_fail('NO_POLL', $date !== '' ? $date . ' 没有投票。' : '还没有投票。', 404);
    }
    return $poll;
}

function dicevote_find_player(PDO $pdo, int $pollId, string $token): ?array
{
    if (strlen($token) !== 32) {
        return null;
    }
    $stmt = $pdo->prepare('SELECT * FROM players WHERE round_id = ? AND token = ? LIMIT 1');
    $stmt->execute([$pollId, $token]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function dicevote_require_player(PDO $pdo, array $poll): array
{
    $player = dicevote_find_player($pdo, (int) $poll['id'], dicevote_token());
    if (!$player) {
        dicevote_fail('NOT_JOINED', '先填个名字。', 401);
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

function dicevote_max_exclude(): int
{
    return count(dicevote_games()) - DICEVOTE_POOL;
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
 * 口碑分：把三个 0-10 的源加权平均，再折成 DICEVOTE_RATING_SCALE 分，TGA 另算。
 * 缺哪个源就不占那个权重，按剩下的重新分配，所以《我的世界》只有 IGN 也不会被拉低。
 * Steam 用全语言好评率：50% 记 0 分、100% 记 10 分，压测过的差评轰炸才看得出来。
 */
function dicevote_rating_parts(array $game): array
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
        $w = DICEVOTE_RATING_WEIGHTS[$key] ?? 0.0;
        $weighted += $value * $w;
        $weight += $w;
    }
    $composite = $weight > 0 ? $weighted / $weight : 0.0;

    $tga = 0.0;
    if (isset($game['tga']['won'])) {
        $tga = $game['tga']['won'] ? DICEVOTE_TGA_WIN : DICEVOTE_TGA_NOM;
    }

    return [
        'composite' => round($composite, 2),
        'tga'       => $tga,
        'bonus'     => round($composite / 10 * DICEVOTE_RATING_SCALE + $tga, 1),
    ];
}

/**
 * 五个加数相加，没有隐藏系数：
 *   心头好 12/8/5 + 抽签 3/2/1 + 普通 2/1/1（上限 6）+ 口碑 0~10 − 划掉 10
 * 心头好按顺位计分，跟有没有抽到无关——抽签只是好玩，不该决定结果。
 */
function dicevote_tally(array $players): array
{
    $slots = count(DICEVOTE_DRAW_WEIGHTS);
    $games = dicevote_games();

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
                    $weight = DICEVOTE_GUEST_WEIGHTS[$index] ?? 0;
                    if ($weight <= 0) {
                        continue;
                    }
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
            $weight = DICEVOTE_FAVORITE_WEIGHTS[$index] ?? 0;
            if ($weight <= 0) {
                continue;
            }
            $touch($gameId);
            $per[$gameId]['favorites'] += $weight;
            $ballot['favPicks'][] = ['gameId' => $gameId, 'weight' => $weight];
        }

        foreach (dicevote_decode_list($player['excluded']) as $gameId) {
            $touch($gameId);
            $per[$gameId]['vetoes'] += DICEVOTE_VETO;
            $ballot['vetoes'][] = ['gameId' => $gameId, 'weight' => DICEVOTE_VETO];
        }

        $picks = dicevote_decode_list($player['picks']);
        if ($submitted && count($picks) === $slots) {
            foreach ($picks as $index => $gameId) {
                $weight = DICEVOTE_DRAW_WEIGHTS[$index] ?? 0;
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
        $rating = dicevote_rating_parts($game);
        $part = $per[$gameId];
        $part['guests'] = min($part['guests'], DICEVOTE_GUEST_CAP);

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
        'rules'     => [
            'favorites' => DICEVOTE_FAVORITE_WEIGHTS,
            'draws'     => DICEVOTE_DRAW_WEIGHTS,
            'veto'      => DICEVOTE_VETO,
            'guests'    => DICEVOTE_GUEST_WEIGHTS,
            'guestCap'  => DICEVOTE_GUEST_CAP,
        ],
    ];
}

/* ---------------- 状态快照 ---------------- */

/** 投票页和结果页共用的一份数据 */
function dicevote_state(PDO $pdo, array $poll, ?array $me, ?string $kind): array
{
    $players = dicevote_poll_players($pdo, (int) $poll['id']);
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
        'round'  => [
            'date'      => (string) $poll['poll_date'],
            'kind'      => $kind,
            'invite'    => $invite,
            'guest'     => $guest,
            'joined'    => count($players),
            'submitted' => $submitted,
        ],
        'config' => [
            'title'        => dicevote_title((string) $poll['poll_date']),
            'pool'         => DICEVOTE_POOL,
            'maxExclude'   => dicevote_max_exclude(),
            'gamesCount'   => count(dicevote_games()),
            'favoritesMax' => DICEVOTE_FAVORITES_MAX,
        ],
        'games'  => dicevote_games_list(),
        'me'     => $mine,
        'result' => dicevote_tally($players),
        'prices' => dicevote_price_map($pdo),
        'time'   => [
            'times'     => dicevote_time_keys(),
            'filled'    => $availability['filled'],
            'available' => $availability['list'],
        ],
    ];
}
