<?php
/**
 * 入口：三个路由都在这里分发。
 *
 *   /                      没有指定日期，跳到最近一场；一场都没有就去后台
 *   /admin                 后台
 *   /p/<日期>/             结果页（围观）
 *   /p/<日期>/<令牌>/      投票页，令牌决定你是受邀还是普通
 *
 * api/ 下的接口和 install.php 是独立入口，服务器会直接执行，不经过这里。
 * 接口自己用 ?d=&t= 传参，跟页面地址无关。
 */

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

// /p/<日期>、/p/<日期>/、/p/<日期>/<令牌>/ 都走这里
if (preg_match('#^/p/(\d{4}-\d{2}-\d{2})(?:/(?:inv|gst)-[a-z0-9]+)?/?$#', $path, $m)) {
    $_GET['d'] = $m[1];
    require __DIR__ . '/views/poll.php';
    exit;
}

// 根路径：跳到最近一场；一场都没有就去后台
if ($path === '/') {
    $poll = dicevote_poll_latest(dicevote_db());
    header('Location: ' . ($poll ? '/p/' . $poll['poll_date'] . '/' : '/admin'), true, 302);
    exit;
}

// 其它路径一律 404，不要偷偷跳到最近一场
http_response_code(404);
header('Content-Type: text/html; charset=utf-8');
echo '<!doctype html><meta charset="utf-8"><title>没有这个页面</title>'
    . '<p style="font:16px system-ui;padding:40px;color:#8E949E;background:#07080A">没有这个页面。</p>';
