<?php
/**
 * 价格：返回缓存里的 Steam 国区价格。带后台登录态可以强制刷新。
 */
require_once __DIR__ . '/lib.php';

$pdo = gn_db();

$force = ($_GET['force'] ?? '') === '1';
if ($force && !gn_admin_cookie_ok()) {
    gn_fail('FORBIDDEN', '强制刷新要先登录后台。', 403);
}

gn_respond([
    'ok'     => true,
    'prices' => gn_price_snapshot($pdo, $force)['prices'],
]);
