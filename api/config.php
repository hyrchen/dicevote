<?php
/**
 * 公开默认配置：可以随仓库覆盖，不放任何秘密。
 * 本地部署配置写在 api/config.local.php（已被 git 忽略，上传代码不会覆盖），
 * 例如：return ['admin_token' => '你的后台口令', 'data_dir' => '/绝对路径/dicevote-data'];
 * 同名环境变量 DICEVOTE_ADMIN_TOKEN / DICEVOTE_DATA_DIR 也可覆盖。
 */

$env = static function (string $key, string $fallback): string {
    $v = getenv($key);
    return ($v === false || $v === '') ? $fallback : $v;
};

$config = [
    // 后台登录口令。正式部署请改成自己的，并只写在 config.local.php 或环境变量里。
    'admin_token' => $env('DICEVOTE_ADMIN_TOKEN', 'dicevote'),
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
