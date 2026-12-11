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
        'host'    => $env('DICEVOTE_DB_HOST', '127.0.0.1'),
        'port'    => (int) $env('DICEVOTE_DB_PORT', '3306'),
        'name'    => $env('DICEVOTE_DB_NAME', 'dicevote'),
        'user'    => $env('DICEVOTE_DB_USER', 'dicevote'),
        'pass'    => $env('DICEVOTE_DB_PASS', ''),
        'charset' => 'utf8mb4',
    ],

    'admin_token' => $env('DICEVOTE_ADMIN_TOKEN', 'dicevote'),
];
