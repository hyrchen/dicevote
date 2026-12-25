<?php
/**
 * SQLite 连接。单文件数据库，不需要 MySQL 服务；第一次访问时自动建表。
 */
require_once __DIR__ . '/bootstrap.php';

function dicevote_data_dir(): string
{
    return rtrim((string) (dicevote_cfg()['data_dir'] ?? ''), '/\\');
}

function dicevote_db_path(): string
{
    $dir = dicevote_data_dir();
    if ($dir === '') {
        dicevote_fail('DB_UNAVAILABLE', '没有配置数据目录，请检查 api/config.local.php。', 500);
    }
    if (!is_dir($dir) && !@mkdir($dir, 0700, true)) {
        dicevote_fail('DB_UNAVAILABLE', '数据目录无法创建：' . $dir . '。请在 api/config.local.php 设置一个 PHP 可写的绝对路径。', 500);
    }
    if (!is_writable($dir)) {
        dicevote_fail('DB_UNAVAILABLE', '数据目录不可写：' . $dir . '。', 500);
    }
    return $dir . DIRECTORY_SEPARATOR . 'dicevote.sqlite';
}

function dicevote_db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    if (!extension_loaded('pdo_sqlite')) {
        dicevote_fail('DB_UNAVAILABLE', 'PHP 缺少 pdo_sqlite 扩展。', 500);
    }

    try {
        $pdo = new PDO('sqlite:' . dicevote_db_path(), null, null, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->exec('PRAGMA busy_timeout = 5000');
    } catch (PDOException $e) {
        dicevote_fail('DB_UNAVAILABLE', '数据库文件无法打开，请检查 api/config.local.php 里的 data_dir。', 500);
    }

    dicevote_ensure_schema($pdo);
    return $pdo;
}

/** 首次安装时建表并写入预设，不覆盖后台修改 */
function dicevote_ensure_schema(PDO $pdo): void
{
    $tables = ['rounds', 'players', 'cache', 'games', 'scoring',
        'members', 'member_sessions', 'member_limits',
        'attendance_sessions', 'attendance_records', 'attendance_events', 'settings'];
    $marks = implode(',', array_fill(0, count($tables), '?'));
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name IN ($marks)");
    $stmt->execute($tables);
    $complete = (int) $stmt->fetchColumn() === count($tables);
    if (!$complete) {
        foreach (require __DIR__ . '/schema.php' as $sql) {
            $pdo->exec($sql);
        }
    }

    $seed = $pdo->prepare('INSERT OR IGNORE INTO games (id, preset, sort, details) VALUES (?, 1, ?, ?)');
    if (!$pdo->query('SELECT 1 FROM games LIMIT 1')->fetchColumn()) {
        $pdo->beginTransaction();
        foreach (dicevote_presets() as $id => $game) {
            $seed->execute([$id, $id, json_encode($game, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
        }
        $pdo->commit();
    }

    // 预设清单版本升级：补充新预设、删除已下架的预设，已存在的游戏和后台改动不覆盖。
    $version = (int) (dicevote_setting($pdo, 'presets_version') ?? 0);
    if ($version < 4) {
        $pdo->beginTransaction();
        if ($version < 2) {
            $pdo->exec('DELETE FROM games WHERE preset = 1 AND id IN (17, 18)');
        }
        if ($version < 3) {
            $pdo->exec('DELETE FROM games WHERE preset = 1 AND id = 101');
        }
        foreach (dicevote_presets() as $id => $game) {
            $seed->execute([$id, $id, json_encode($game, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
        }
        $pdo->prepare('INSERT INTO settings (k, v) VALUES (?, ?) ON CONFLICT(k) DO UPDATE SET v = excluded.v')
            ->execute(['presets_version', '4']);
        $pdo->commit();
    }
}
