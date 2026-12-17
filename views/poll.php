<?php
// 只有站点入口按路由匹配后才载入此文件。
if (!isset($m[2])) {
    http_response_code(404);
    exit;
}
header('Content-Type: text/html; charset=utf-8');
$date = $m[1];
$type = $m[2];
$token = $m[3] ?? '';
$poll = dicevote_poll_by_date(dicevote_db(), $date, $type);
if (!$poll) http_response_code(404);
$title = $poll ? dicevote_poll_title($poll) : '找不到投票';
define('DICEVOTE_POLL_VIEW', true);
require __DIR__ . '/poll-view.php';
