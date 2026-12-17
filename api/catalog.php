<?php
/** 游戏资料保持原有嵌套结构，启停和排序只决定新场次的可选列表。 */
function dicevote_games(PDO $pdo, ?array $ids = null): array
{
    if ($ids === []) {
        return [];
    }
    $sql = 'SELECT * FROM games';
    if ($ids !== null) {
        $sql .= ' WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')';
    }
    $stmt = $pdo->prepare($sql . ' ORDER BY sort, id');
    $stmt->execute($ids ?? []);
    $games = [];
    foreach ($stmt as $row) {
        $id = (int) $row['id'];
        $games[$id] = [
            'id' => $id, 'preset' => (bool) $row['preset'],
            'enabled' => (bool) $row['enabled'], 'sort' => (int) $row['sort'],
        ] + json_decode($row['details'], true, 512, JSON_THROW_ON_ERROR);
    }
    return $games;
}

function dicevote_field($value, string $label, int $limit, bool $required = false): string
{
    if (!is_string($value) || ($required && trim($value) === '') || dicevote_len($value) > $limit) {
        dicevote_fail('BAD_FIELD', $label . '请填写' . ($required ? ' 1 到 ' : '不超过 ') . $limit . ' 个字。');
    }
    return trim($value);
}

function dicevote_game_details(array $game): array
{
    $out = [
        'zh' => dicevote_field($game['zh'] ?? '', '游戏名', 120, true),
        'en' => dicevote_field($game['en'] ?? '', '英文名', 120),
        'lang' => dicevote_field($game['lang'] ?? '', '语言', 30),
        'dim' => $game['dim'] ?? '3D', 'appid' => $game['appid'] ?? 0,
        'genre' => [], 'art' => [], 'rating' => [], 'awards' => [],
    ];
    if (!in_array($out['dim'], ['2D', '3D'], true) || !is_int($out['appid'])
        || $out['appid'] < 0 || $out['appid'] > 4294967295) {
        dicevote_fail('BAD_GAME', '检查画面类型和 Steam AppID。');
    }
    foreach (['genre' => 8, 'art' => 2, 'awards' => 20, 'rating' => 4] as $key => $max) {
        if (!is_array($game[$key] ?? []) || count($game[$key] ?? []) > $max) {
            dicevote_fail('BAD_GAME', '游戏资料格式错误或数量超限：' . $key);
        }
    }
    foreach ($game['genre'] ?? [] as $tag) {
        $out['genre'][] = dicevote_field($tag, '标签', 30, true);
    }
    foreach ($game['art'] ?? [] as $src) {
        $src = dicevote_field($src, '截图地址', 2048, true);
        if (preg_match('~[\x00-\x1f\x7f\x22\x27\\\\]~', $src)
            || (!preg_match('~^/(?!/)~', $src) && !(preg_match('~^https?://~i', $src) && filter_var($src, FILTER_VALIDATE_URL)))) {
            dicevote_fail('BAD_ART', '截图请用 / 开头的站内路径或 HTTP(S) 地址。');
        }
        $out['art'][] = $src;
    }
    $ratings = $game['rating'] ?? [];
    foreach (['heybox' => 10, 'steam' => 100, 'ign' => 10] as $key => $max) {
        $value = $ratings[$key] ?? '';
        if ($value === '') continue;
        if (!is_numeric($value) || $value < 0 || $value > $max) {
            dicevote_fail('BAD_RATING', $key . ' 评分范围是 0 到 ' . $max . '。');
        }
        $out['rating'][$key] = (float) $value;
    }
    $out['rating']['votes'] = dicevote_field($ratings['votes'] ?? '', '评价人数', 30);
    foreach ($game['awards'] ?? [] as $award) {
        if (!in_array($award['body'] ?? null, ['tga', 'joystick'], true)
            || !is_int($award['year'] ?? null) || $award['year'] < 1900 || $award['year'] > 9999
            || !is_bool($award['won'] ?? null)) {
            dicevote_fail('BAD_AWARD', '请检查奖项来源、年份和获奖状态。');
        }
        $out['awards'][] = [
            'body' => $award['body'], 'year' => $award['year'], 'won' => $award['won'],
            'short' => dicevote_field($award['short'] ?? '', '奖项简称', 80, true),
            'full' => dicevote_field($award['full'] ?? '', '奖项全称', 240),
        ];
    }
    return $out;
}

function dicevote_manage_games(PDO $pdo, string $action, array $body): void
{
    if ($action === 'game_save') {
        $game = $body['game'] ?? null;
        if (!is_array($game) || !is_int($game['sort'] ?? null) || $game['sort'] < 0 || $game['sort'] > 99999) {
            dicevote_fail('BAD_GAME', '排序应为 0 到 99999 的整数。');
        }
        $details = json_encode(dicevote_game_details($game), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        if (!isset($game['id'])) {
            $pdo->prepare('INSERT INTO games (sort, details) VALUES (?, ?)')->execute([$game['sort'], $details]);
        } else {
            $id = $game['id'];
            if (!is_int($id) || !dicevote_games($pdo, [$id])) dicevote_fail('NO_GAME', '游戏不存在。', 404);
            $pdo->prepare('UPDATE games SET sort = ?, details = ? WHERE id = ?')->execute([$game['sort'], $details, $id]);
        }
    } elseif ($action === 'game_toggle') {
        $id = $body['id'] ?? null;
        if (!is_int($id) || !is_bool($body['enabled'] ?? null) || !dicevote_games($pdo, [$id])) {
            dicevote_fail('BAD_GAME', '请检查游戏和启用状态。');
        }
        $pdo->prepare('UPDATE games SET enabled = ? WHERE id = ?')->execute([(int) $body['enabled'], $id]);
    }
    dicevote_respond(['ok' => true, 'games' => array_values(dicevote_games($pdo))]);
}
