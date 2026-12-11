<?php
/**
 * 部署配置：只放数据库连接和后台口令，都可以用同名环境变量覆盖。
 * 标题、计分、游戏清单这些都写在代码里（见 api/bootstrap.php、api/games.php），要改直接改代码。
 * 数据库不存在时，先跑一次 install.php。
 */

$env = static function (string $key, string $fallback): string {
    $v = getenv($key);
    return ($v === false || $v === '') ? $fallback : $v;
};

return [
    'db' => [
        'host'    => $env('GN_DB_HOST', '127.0.0.1'),
        'port'    => (int) $env('GN_DB_PORT', '3306'),
        'name'    => $env('GN_DB_NAME', 'game_night'),
        'user'    => $env('GN_DB_USER', 'root'),
        'pass'    => $env('GN_DB_PASS', ''),
        'charset' => 'utf8mb4',
    ],

    // 后台口令：登录 /admin 用，上线前务必改掉
    'admin_token' => $env('GN_ADMIN_TOKEN', 'gn-admin-2026'),
];
