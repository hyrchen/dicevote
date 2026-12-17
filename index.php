<?php
/** 首页、后台、按日期和类型定位的投票页。 */
// 本地 php -S 时让已有文件直接返回；线上由 nginx 的 try_files 负责。
if (PHP_SAPI === 'cli-server') {
    $file = __DIR__ . parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    if (is_file($file)) {
        return false;
    }
}

require_once __DIR__ . '/api/lib.php';

$path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);

if (preg_match('#^/admin/?$#', $path)) {
    require __DIR__ . '/views/admin.php';
    exit;
}

if ($path === '/me' || $path === '/me/') {
    require __DIR__ . '/views/me.php';
    exit;
}

if (preg_match(DICEVOTE_ROUTE, $path, $m)) {
    require __DIR__ . '/views/poll.php';
    exit;
}

if ($path === '/') {
    require __DIR__ . '/views/home.php';
    exit;
}

// 其它路径一律 404，不要偷偷跳到最近一场
http_response_code(404);
header('Content-Type: text/html; charset=utf-8');
echo '<!doctype html><meta charset="utf-8"><title>没有这个页面</title>'
    . '<p style="font:16px system-ui;padding:40px;color:#8E949E;background:#07080A">没有这个页面。</p>';
