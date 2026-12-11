<?php
/**
 * 数据库连接。表不存在时自动建，所以第一次访问接口就能跑起来。
 */
require_once __DIR__ . '/bootstrap.php';

function dicevote_db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $db = dicevote_cfg()['db'];
    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=%s',
        $db['host'],
        (int) $db['port'],
        $db['name'],
        $db['charset']
    );

    try {
        $pdo = new PDO($dsn, $db['user'], $db['pass'], [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    } catch (PDOException $e) {
        $hint = str_contains($e->getMessage(), '1049')
            ? '库 "' . $db['name'] . '" 不存在，先打开 install.php。'
            : '检查 api/config.php 里的 host / name / user / pass。';
        dicevote_fail('DB_UNAVAILABLE', '连不上数据库。' . $hint, 500);
    }

    dicevote_ensure_schema($pdo);
    return $pdo;
}

/** 三张表都在就什么都不做；缺哪张建哪张 */
function dicevote_ensure_schema(PDO $pdo): void
{
    $stmt = $pdo->query(
        "SELECT COUNT(*) AS n FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('rounds', 'players', 'cache')"
    );
    if ((int) $stmt->fetch()['n'] === 3) {
        return;
    }

    foreach (require __DIR__ . '/schema.php' as $sql) {
        $pdo->exec($sql);
    }
}
