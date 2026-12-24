<?php
/**
 * Steam 国区价格：抓一次存进 cache 表，六小时内不再联网。
 * 抓不到就继续用上一次的；一次都没抓到就返回空，前端不显示价格。
 */

function dicevote_http_get(string $url, int $timeout = 8): ?string
{
    $context = stream_context_create([
        'http' => [
            'method'        => 'GET',
            'timeout'       => $timeout,
            'ignore_errors' => true,
            'header'        => "User-Agent: dicevote/1.0\r\nAccept: application/json\r\n",
        ],
    ]);

    $raw = @file_get_contents($url, false, $context);
    if ($raw === false || $raw === '') {
        return null;
    }

    $status = 0;
    foreach ($http_response_header ?? [] as $line) {
        if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) {
            $status = (int) $m[1];
        }
    }
    if ($status >= 400) {
        return null;
    }

    return $raw;
}

/** Steam 支持一次问一批 appid */
function dicevote_fetch_prices(array $appids): array
{
    $out = [];
    foreach (array_chunk($appids, 10) as $chunk) {
        $url = 'https://store.steampowered.com/api/appdetails?appids=' . implode(',', $chunk)
             . '&cc=cn&l=zh&filters=price_overview';
        $raw = dicevote_http_get($url);
        if ($raw === null) {
            continue;
        }
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            continue;
        }

        foreach ($chunk as $appid) {
            $entry = $data[(string) $appid] ?? null;
            if (!is_array($entry) || empty($entry['success'])) {
                continue;
            }
            $info = $entry['data'] ?? [];
            $price = $info['price_overview'] ?? null;

            if (is_array($price)) {
                $out[(string) $appid] = [
                    'discount' => (int) ($price['discount_percent'] ?? 0),
                    'text'     => (string) ($price['final_formatted'] ?? ''),
                    'original' => (string) ($price['initial_formatted'] ?? ''),
                    'free'     => false,
                ];
            } elseif (!empty($info['is_free'])) {
                $out[(string) $appid] = ['discount' => 0, 'text' => '免费', 'original' => '', 'free' => true];
            }
        }
    }
    return $out;
}

function dicevote_price_cache(PDO $pdo): array
{
    $row = $pdo->query("SELECT v, updated_at FROM cache WHERE k = 'steam_prices'")->fetch();
    if (!$row) {
        return ['fetchedAt' => 0, 'prices' => []];
    }
    $prices = json_decode((string) $row['v'], true);
    return [
        'fetchedAt' => (int) strtotime((string) $row['updated_at']),
        'prices'    => is_array($prices) ? $prices : [],
    ];
}

/** 缓存过期了才去抓；抓不到就返回手上这份 */
function dicevote_price_snapshot(PDO $pdo, bool $force = false): array
{
    $cache = dicevote_price_cache($pdo);
    if (!$force && $cache['prices'] && time() - $cache['fetchedAt'] < DICEVOTE_PRICE_TTL) {
        return $cache;
    }

    $appids = [];
    foreach (dicevote_games($pdo) as $game) {
        if (!empty($game['appid'])) {
            $appids[] = (int) $game['appid'];
        }
    }
    $appids = array_values(array_unique($appids));
    if (!$appids) {
        return $cache;
    }

    $fetched = dicevote_fetch_prices($appids);
    if (!$fetched) {
        return $cache;
    }

    $merged = array_replace($cache['prices'], $fetched);

    $stmt = $pdo->prepare(
        "INSERT INTO cache (k, v, updated_at) VALUES ('steam_prices', ?, ?)
         ON CONFLICT(k) DO UPDATE SET v = excluded.v, updated_at = excluded.updated_at"
    );
    $stmt->execute([json_encode($merged, JSON_UNESCAPED_UNICODE), date('Y-m-d H:i:s')]);

    return ['fetchedAt' => time(), 'prices' => $merged];
}

/** 给前端用的：只回价格，不触发联网 */
function dicevote_price_map(PDO $pdo): array
{
    return dicevote_price_cache($pdo)['prices'];
}
