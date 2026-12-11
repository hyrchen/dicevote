<?php
/**
 * 所有接口的公共前置：编码、时区、JSON 输出、入参工具、规则常量。
 */
declare(strict_types=1);

date_default_timezone_set('Asia/Shanghai');

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store, max-age=0');

require_once __DIR__ . '/games.php';

/** 字符数（UTF-8） */
function dicevote_len(string $text): int
{
    // 优先用 mbstring；没装也照样数得对，不把 mbstring 变成硬依赖
    if (function_exists('mb_strlen')) {
        return (int) mb_strlen($text, 'UTF-8');
    }
    return (int) preg_match_all('/./us', $text);
}

function dicevote_cfg(): array
{
    static $cfg = null;
    if ($cfg === null) {
        $cfg = require __DIR__ . '/config.php';
    }
    return $cfg;
}

function dicevote_respond(array $payload, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function dicevote_fail(string $code, string $message, int $status = 400): void
{
    dicevote_respond(['ok' => false, 'error' => $code, 'message' => $message], $status);
}

/** 读 JSON 请求体；不是 JSON 就当空 */
function dicevote_body(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || $raw === '') {
        return [];
    }
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}

/** 身份令牌，只从请求头取（放 URL 里会进日志和 Referer） */
function dicevote_token(): string
{
    $token = $_SERVER['HTTP_X_DICEVOTE_TOKEN'] ?? '';
    return is_string($token) ? strtolower(trim($token)) : '';
}

/* ---------------- 规则常量 ---------------- */

/** 每人从剩下的游戏里抽几个 */
const DICEVOTE_POOL = 3;
/** 一个人最多能挑几个心头好 */
const DICEVOTE_FAVORITES_MAX = 3;
/** 一场投票最多容纳多少人 */
const DICEVOTE_PLAYERS_MAX = 300;

/*
 * 计分只有五个加数，全部写在页面上，没有任何隐藏系数：
 *
 *   心头好  第 1 / 2 / 3 顺位   +12 / +8 / +5     ← 主动偏好，占大头
 *   抽签    第 1 / 2 / 3 名      +3 / +2 / +1     ← 只负责好玩，分量故意压得低
 *   划掉    每划一个             −10              ← 明确反对
 *   普通    第 1 / 2 / 3 顺位   +2 / +1 / +1     ← 单个游戏最多 +6，翻不了盘
 *   口碑    四个外部源合成       0 ~ +10          ← 见 dicevote_rating_bonus()
 *
 * 心头好的第一位（12 分）比「被抽中头名 + 口碑满分」还重，所以结果是这群人
 * 真想要的，不是抽签运气决定的。
 */

/** 心头好第 1 / 2 / 3 顺位 */
const DICEVOTE_FAVORITE_WEIGHTS = [12, 8, 5];
/** 抽到的第 1 / 2 / 3 名 */
const DICEVOTE_DRAW_WEIGHTS = [3, 2, 1];
/** 每划掉一个游戏扣的分 */
const DICEVOTE_VETO = -10;

/** 普通用户：第 1 / 2 / 3 个想看的分别加多少 */
const DICEVOTE_GUEST_WEIGHTS = [2, 1, 1];
/** 一个游戏收到的普通票，最多只算这么多分 */
const DICEVOTE_GUEST_CAP = 6;

/* 口碑分：四个源先归一到 0-10，再按覆盖到的源重新分配权重 */
const DICEVOTE_RATING_WEIGHTS = ['heybox' => 0.4, 'steam' => 0.35, 'ign' => 0.25];
/** 口碑分满分折成多少分 */
const DICEVOTE_RATING_SCALE = 8.0;
/** TGA 获奖 / 提名的额外加分 */
const DICEVOTE_TGA_WIN = 2.0;
const DICEVOTE_TGA_NOM = 0.5;

/** Steam 价格缓存多久刷新一次（秒） */
const DICEVOTE_PRICE_TTL = 21600;

/** 后台列表每页显示几场投票 */
const DICEVOTE_ADMIN_PAGE_SIZE = 10;

/** 站点图标：一颗骰子。内联 SVG，不依赖外部文件 */
function dicevote_favicon(): string
{
    return "data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E"
        . "%3Crect width='32' height='32' rx='8' fill='%23C9F75A'/%3E"
        . "%3Ccircle cx='9.5' cy='9.5' r='2.7' fill='%230A0C08'/%3E"
        . "%3Ccircle cx='16' cy='16' r='2.7' fill='%230A0C08'/%3E"
        . "%3Ccircle cx='22.5' cy='22.5' r='2.7' fill='%230A0C08'/%3E"
        . "%3C/svg%3E";
}

/**
 * 主题引导：必须在 <head> 里、样式表之前同步执行。
 * 放到 ui.js 里就晚了——HTML 先按默认主题画一遍，脚本跑完再翻色，
 * 深色用户每次进页面都会闪一下白。
 *
 * 写两个属性：
 *   data-theme-mode  light / dark / auto，用户选的档位
 *   data-theme       light / dark，解析后的实际主题，CSS 只认它
 * 默认跟随系统（auto）；本地存储读不到（隐私模式、被禁用）时也走默认值，不报错。
 */
function dicevote_theme_boot(): string
{
    return <<<'JS'
(function () {
  var MODES = ['light', 'dark', 'auto'];
  var mode = 'auto';
  try {
    var saved = localStorage.getItem('dicevote-theme');
    if (MODES.indexOf(saved) > -1) mode = saved;
  } catch (e) { /* 读不到就用默认的跟随系统 */ }

  var mq = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)');
  var dark = mode === 'dark' || (mode === 'auto' && !!mq && mq.matches);

  var root = document.documentElement;
  root.setAttribute('data-theme-mode', mode);
  root.setAttribute('data-theme', dark ? 'dark' : 'light');

  // 移动端地址栏的配色跟着实际主题走
  var meta = document.querySelector('meta[name="theme-color"]');
  if (meta) meta.setAttribute('content', dark ? '#07080A' : '#F6F4EE');
})();
JS;
}

/** 页面标题：给了日期就是「2026年12月11日玩什么？」，否则是「我们玩什么？」 */
function dicevote_title(string $date = ''): string
{
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m)
        && checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
        return (int) $m[1] . '年' . (int) $m[2] . '月' . (int) $m[3] . '日玩什么？';
    }
    return '我们玩什么？';
}

/** 昵称过滤用：抹掉空格、标点、符号和零宽字符，英文转小写 */
function dicevote_normalize_name(string $name): string
{
    $name = (string) preg_replace('/[\s\p{P}\p{S}\x{200B}-\x{200F}\x{FEFF}]+/u', '', $name);
    return strtolower($name);
}

/** 违禁词集合：api/sensitive_words.txt，一行一个，# 开头是注释 */
function dicevote_sensitive_set(): array
{
    static $set = null;
    if ($set !== null) {
        return $set;
    }

    $set = [];
    $path = __DIR__ . '/sensitive_words.txt';
    if (!is_file($path)) {
        return $set;
    }
    $fh = fopen($path, 'rb');
    if (!$fh) {
        return $set;
    }
    while (($line = fgets($fh)) !== false) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#') {
            continue;
        }
        $word = dicevote_normalize_name($line);
        if (dicevote_len($word) >= 2) {
            $set[$word] = true;
        }
    }
    fclose($fh);

    return $set;
}

/** 昵称里有没有违禁词；全是符号也算 */
function dicevote_name_banned(string $name): bool
{
    $plain = dicevote_normalize_name($name);
    if ($plain === '') {
        return true;
    }

    $set = dicevote_sensitive_set();
    $chars = preg_split('//u', $plain, -1, PREG_SPLIT_NO_EMPTY);
    if (!$set || !$chars) {
        return false;
    }

    // 昵称最多 12 个字，把所有子串丢进哈希表里查就够了
    $count = count($chars);
    for ($start = 0; $start < $count; $start++) {
        $piece = '';
        for ($end = $start; $end < $count; $end++) {
            $piece .= $chars[$end];
            if (isset($set[$piece])) {
                return true;
            }
        }
    }

    return false;
}

/** 后台口令校验 */
function dicevote_admin_ok(string $given): bool
{
    $expected = (string) dicevote_cfg()['admin_token'];
    return $expected !== '' && hash_equals($expected, $given);
}

/** 后台 cookie 的值。改口令等于让所有登录失效 */
function dicevote_admin_cookie_value(): string
{
    return hash_hmac('sha256', 'dicevote-admin', (string) dicevote_cfg()['admin_token']);
}

function dicevote_admin_cookie_ok(): bool
{
    $value = $_COOKIE['dicevote_admin'] ?? '';
    return is_string($value) && $value !== '' && hash_equals(dicevote_admin_cookie_value(), $value);
}

function dicevote_admin_set_cookie(bool $clear = false): void
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

    setcookie('dicevote_admin', $clear ? '' : dicevote_admin_cookie_value(), [
        'expires'  => $clear ? time() - 3600 : time() + 7 * 86400,
        'path'     => '/',
        'secure'   => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

/** 站点地址，用来拼后台那三条链接 */
function dicevote_base_url(): string
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
    return ($https ? 'https://' : 'http://') . $host;
}

/** 后台登录失败得太多就锁一会儿 */
function dicevote_admin_rate_limit(): void
{
    $dir = sys_get_temp_dir() . '/dicevote-login';
    if (!is_dir($dir)) {
        @mkdir($dir, 0700, true);
    }
    $file = $dir . '/' . md5((string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown')) . '.json';

    $now = time();
    $tries = [];
    if (is_file($file)) {
        $decoded = json_decode((string) @file_get_contents($file), true);
        if (is_array($decoded)) {
            $tries = array_values(array_filter($decoded, static function ($t) use ($now) {
                return is_int($t) && $now - $t < 600;
            }));
        }
    }

    if (count($tries) >= 8) {
        dicevote_fail('TOO_MANY_TRIES', '试太多次了，10 分钟后再来。', 429);
    }

    $tries[] = $now;
    @file_put_contents($file, json_encode($tries), LOCK_EX);
}

function dicevote_admin_rate_limit_clear(): void
{
    $file = sys_get_temp_dir() . '/dicevote-login/'
        . md5((string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown')) . '.json';
    @unlink($file);
}
