<?php
/**
 * 投票页（/p/<日期>/）。
 * 取数、交互都在 /assets/js 里，这里只把日期、令牌、票种、标题交给前端。
 */

// 这个文件只能由入口分发过来，直接访问不算
$path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
if (!preg_match('#^/p/(\d{4}-\d{2}-\d{2})(?:/(?:inv|gst)-[a-z0-9]+)?/?$#', $path, $m)) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../api/lib.php';

header('Content-Type: text/html; charset=utf-8');

$pdo = gn_db();

// 这一场不存在时照常把页面发出去，由前端弹出提示；不直接回 JSON
$date = $m[1];
$poll = gn_poll_by_date($pdo, $date);
if (!$poll) {
    http_response_code(404);
    $token = '';
    $kind = null;
    $title = gn_title($date);
    define('GN_POLL_VIEW', true);
    require __DIR__ . '/poll-view.php';
    exit;
}

$date = (string) $poll['poll_date'];
$token = gn_request_token();
$kind = gn_token_kind($poll, $token);
$title = gn_title($date);

define('GN_POLL_VIEW', true);
require __DIR__ . '/poll-view.php';
