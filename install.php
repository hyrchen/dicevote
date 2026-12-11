<?php
/**
 * 安装自检：建库、建表、列一下环境。刷新可以重复跑。
 * 部署完可以删掉。
 */
declare(strict_types=1);

require_once __DIR__ . '/api/bootstrap.php';

header('Content-Type: text/html; charset=utf-8');

$cfg = dicevote_cfg();
$db = $cfg['db'];
$checks = [];
$fatal = null;

$add = static function (string $label, bool $ok, string $detail = '') use (&$checks) {
    $checks[] = ['label' => $label, 'ok' => $ok, 'detail' => $detail];
};

$phpOk = version_compare(PHP_VERSION, '8.0', '>=');
$add('PHP 8.0 以上', $phpOk, PHP_VERSION . ($phpOk ? '' : '，太旧了，换成 8.2 或 8.3'));
$add('pdo_mysql 扩展', extension_loaded('pdo_mysql'),
    extension_loaded('pdo_mysql') ? '已加载' : '没装：在运行环境的扩展里勾上 pdo_mysql');

if ($phpOk && extension_loaded('pdo_mysql')) {
    try {
        $options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC];

        $server = new PDO(
            sprintf('mysql:host=%s;port=%d;charset=%s', $db['host'], (int) $db['port'], $db['charset']),
            $db['user'],
            $db['pass'],
            $options
        );
        $add('连上 MySQL', true, $db['host'] . ':' . $db['port']);

        if (!preg_match('/^[A-Za-z0-9_]+$/', (string) $db['name'])) {
            throw new RuntimeException('库名只能有字母、数字和下划线');
        }
        $server->exec(sprintf(
            'CREATE DATABASE IF NOT EXISTS `%s` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci',
            $db['name']
        ));
        $add('库 ' . $db['name'], true, '已就绪');

        $pdo = new PDO(
            sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $db['host'], (int) $db['port'], $db['name'], $db['charset']),
            $db['user'],
            $db['pass'],
            $options
        );
        foreach (require __DIR__ . '/api/schema.php' as $sql) {
            $pdo->exec($sql);
        }
        $add('三张表', true, 'rounds / players / cache');

        $poll = $pdo->query('SELECT poll_date FROM rounds ORDER BY poll_date DESC LIMIT 1')->fetch();
        if ($poll) {
            $add('最近一场', true, $poll['poll_date']);
        } else {
            $add('最近一场', true, '还没有，去 /admin 建一场');
        }
    } catch (Throwable $e) {
        $fatal = $e->getMessage();
        $add('数据库初始化', false, $e->getMessage());
    }
}

$allOk = !in_array(false, array_column($checks, 'ok'), true);
?>
<!doctype html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" id="themeColor" content="#F6F4EE">
<title>安装自检 · 我们玩什么？</title>
<link rel="icon" href="<?php echo dicevote_favicon(); ?>">
<script><?php echo dicevote_theme_boot(); ?></script>
<link rel="stylesheet" href="/assets/css/base.css">
<style>
  body { display: grid; place-items: center; padding: 40px 20px; }
  main { width: min(660px, 100%); }
  h1 { margin: 0 0 6px; font-size: 28px; font-weight: 800; letter-spacing: -.02em; }
  p.lede { margin: 0 0 28px; color: var(--fg-2); }
  ul { list-style: none; margin: 0 0 28px; padding: 0; border-top: 1px solid var(--line); }
  li { display: grid; grid-template-columns: 22px 1fr; gap: 12px; padding: 13px 2px;
    border-bottom: 1px solid var(--line); }
  .dot { width: 20px; height: 20px; border-radius: 50%; display: grid; place-items: center;
    font-size: 12px; margin-top: 3px; }
  .ok .dot { background: rgba(var(--acid-rgb), .16); color: var(--acid-text); }
  .no .dot { background: rgba(var(--danger-bright-rgb), .16); color: var(--danger-fg); }
  .detail { color: var(--fg-2); font-size: 14px; word-break: break-all; }
  .actions { display: flex; gap: 12px; flex-wrap: wrap; }
  code { padding: 1px 6px; border-radius: 5px; background: rgba(var(--lift-rgb), .07); font-size: 14px; }
</style>
</head>
<body>
<main>
  <h1><?= $allOk ? '装好了' : '还差几步' ?></h1>
  <p class="lede">库 <code><?= htmlspecialchars((string) $db['name'], ENT_QUOTES, 'UTF-8') ?></code>。
    <?= $allOk ? '去后台建一场投票就能用了。' : '按上面的提示改完再刷新。' ?></p>

  <ul>
    <?php foreach ($checks as $check): ?>
    <li class="<?= $check['ok'] ? 'ok' : 'no' ?>">
      <span class="dot"><?= $check['ok'] ? '✓' : '!' ?></span>
      <div>
        <div><?= htmlspecialchars($check['label'], ENT_QUOTES, 'UTF-8') ?></div>
        <?php if ($check['detail'] !== ''): ?>
        <div class="detail"><?= htmlspecialchars($check['detail'], ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>
      </div>
    </li>
    <?php endforeach; ?>
  </ul>

  <?php if ($fatal !== null): ?>
  <p class="detail" style="margin-bottom:24px">
    连的是 <code><?= htmlspecialchars($db['host'] . ':' . $db['port'], ENT_QUOTES, 'UTF-8') ?></code>，
    用户 <code><?= htmlspecialchars((string) $db['user'], ENT_QUOTES, 'UTF-8') ?></code>。
    改 <code>api/config.php</code> 或环境变量，然后刷新。
  </p>
  <?php endif; ?>

  <div class="actions">
    <a class="btn" href="/admin">去后台</a>
    <a class="btn btn-quiet" href="/">看最近一场</a>
  </div>
</main>
</body>
</html>
