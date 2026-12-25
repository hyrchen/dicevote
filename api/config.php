<?php
/**
 * 公开默认配置：可以随仓库覆盖，不放任何秘密。
 * 管理员口令保存在 SQLite 中，由 install.php 初始化网页设置。
 * 数据目录默认在站点目录之外；如服务器不可写，可通过初始化网页选择目录，
 * 自动写入 api/config.local.php（已被 git 忽略，上传代码不会覆盖）。
 * 也可用环境变量 DICEVOTE_DATA_DIR 覆盖。
 */

$env = static function (string $key, string $fallback): string {
    $v = getenv($key);
    return ($v === false || $v === '') ? $fallback : $v;
};

$config = [
    // SQLite 数据目录，放站点根目录之外，避免数据库文件被直接下载。
    'data_dir' => $env('DICEVOTE_DATA_DIR', dirname(__DIR__, 2) . '/dicevote-data'),
];

$local = __DIR__ . '/config.local.php';
if (is_file($local)) {
    $override = require $local;
    if (is_array($override)) {
        $config = array_replace($config, $override);
    }
}

return $config;
