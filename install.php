<?php
/**
 * 初始化网页：设置后台口令，创建 SQLite 数据文件并建表。
 * 设置也保存在 SQLite 的 settings 表中，不需要手写配置文件。
 */
declare(strict_types=1);

require_once __DIR__ . '/api/db.php';
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');

$checks = [];
$errors = [];
$notice = '';
$installed = false;
$adminLoggedIn = false;
$pdo = null;
$cfg = dicevote_cfg();
$savedDir = rtrim((string) ($cfg['data_dir'] ?? ''), '/\\');
$submitted = $_SERVER['REQUEST_METHOD'] === 'POST';
$action = $submitted ? (string) ($_POST['action'] ?? '') : '';

$add = static function (string $label, bool $ok, string $detail = '') use (&$checks): void {
    $checks[] = ['label' => $label, 'ok' => $ok, 'detail' => $detail];
};

function install_valid_dir(string $dir): bool
{
    return $dir !== '' && (str_starts_with($dir, '/') || (bool) preg_match('#^[A-Za-z]:[\\\\/]#', $dir));
}

function install_save_data_dir(string $dir): bool
{
    $file = __DIR__ . '/api/config.local.php';
    $existing = [];
    if (is_file($file)) {
        $value = @include $file;
        if (is_array($value)) {
            $existing = $value;
        }
    }
    $existing['data_dir'] = $dir;
    $content = "<?php\n// 由初始化网页自动生成，只保存数据目录。不要提交到 Git。\nreturn "
        . var_export($existing, true) . ";\n";
    return @file_put_contents($file, $content, LOCK_EX) !== false;
}

function install_setting(PDO $pdo, string $key): ?string
{
    $stmt = $pdo->prepare('SELECT v FROM settings WHERE k = ?');
    $stmt->execute([$key]);
    $value = $stmt->fetchColumn();
    return $value === false ? null : (string) $value;
}

$phpOk = version_compare(PHP_VERSION, '8.0', '>=');
$sqliteOk = extension_loaded('pdo_sqlite');
$add('PHP 8.0 以上', $phpOk, PHP_VERSION . ($phpOk ? '' : '，太旧了，换成 8.2 或 8.3'));
$add('pdo_sqlite 扩展', $sqliteOk, $sqliteOk ? '已加载' : '没装：在运行环境的扩展里勾上 pdo_sqlite');

$dir = trim((string) ($_POST['data_dir'] ?? $savedDir));
if ($dir === '') {
    $dir = $savedDir;
}
$dirReady = false;
$dirDetail = '';
if (!install_valid_dir($dir)) {
    $dirDetail = '请填写绝对路径';
} elseif (!is_dir($dir) && !@mkdir($dir, 0700, true)) {
    $dirDetail = '无法创建目录，请让 PHP 进程对该路径有写权限';
} elseif (!is_writable($dir)) {
    $dirDetail = '目录不可写';
} else {
    $dirReady = true;
    $dirDetail = $dir;
}
$add('数据目录', $dirReady, $dirDetail);
$dbFile = $dirReady ? $dir . DIRECTORY_SEPARATOR . 'dicevote.sqlite' : '';

if ($dirReady) {
    if (is_file($dbFile)) {
        try {
            $pdo = new PDO('sqlite:' . $dbFile, null, null, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
            $pdo->exec('PRAGMA foreign_keys = ON');
            $pdo->exec('PRAGMA busy_timeout = 5000');
            $hasSettings = (bool) $pdo->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name='settings'")->fetchColumn();
            if ($hasSettings) {
                $hash = install_setting($pdo, 'admin_hash');
                $installed = $hash !== null && $hash !== '';
                $secret = install_setting($pdo, 'cookie_secret') ?? '';
                $cookie = $_COOKIE['dicevote_admin'] ?? '';
                $adminLoggedIn = $installed && $secret !== '' && is_string($cookie) && $cookie !== ''
                    && hash_equals(hash_hmac('sha256', 'dicevote-admin', $secret), $cookie);
            }
        } catch (Throwable $e) {
            $pdo = null;
            $errors[] = '无法打开已有数据库：' . $e->getMessage();
        }
    }
    $add('SQLite 数据文件', true, is_file($dbFile) ? $dbFile : '还没有，初始化时创建');
}

if ($submitted && $action === 'install' && !$installed) {
    $password = (string) ($_POST['password'] ?? '');
    $confirm = (string) ($_POST['password_confirm'] ?? '');
    if (!$phpOk || !$sqliteOk) {
        $errors[] = '请先满足上面的 PHP / SQLite 环境要求。';
    }
    if (!$dirReady) {
        $errors[] = '数据目录不可用：' . $dirDetail;
    }
    if (strlen($password) < 8 || strlen($password) > 72) {
        $errors[] = '管理员口令至少 8 位，最多 72 个字节。';
    } elseif (!hash_equals($password, $confirm)) {
        $errors[] = '两次输入的管理员口令不一致。';
    }
    if ($dir !== $savedDir && !install_save_data_dir($dir)) {
        $errors[] = '无法保存数据目录到 api/config.local.php，请让 PHP 对该文件所在目录有写权限，或使用默认目录。';
    }

    if (!$errors) {
        try {
            if (!$pdo) {
                $pdo = new PDO('sqlite:' . $dbFile, null, null, [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                ]);
                $pdo->exec('PRAGMA foreign_keys = ON');
                $pdo->exec('PRAGMA busy_timeout = 5000');
            }
            dicevote_ensure_schema($pdo);
            $pdo->beginTransaction();
            if (install_setting($pdo, 'admin_hash') !== null) {
                $pdo->rollBack();
                $installed = true;
                $errors[] = '这个数据文件已经初始化过了，不能再次设置口令。';
            } else {
                $stmt = $pdo->prepare('INSERT INTO settings (k, v) VALUES (?, ?)');
                $stmt->execute(['admin_hash', password_hash($password, PASSWORD_DEFAULT)]);
                $stmt->execute(['cookie_secret', bin2hex(random_bytes(32))]);
                $stmt->execute(['installed_at', date('Y-m-d H:i:s')]);
                $pdo->commit();
                $installed = true;
                $notice = '初始化完成。请用刚才设置的管理员口令登录后台。';
            }
        } catch (Throwable $e) {
            if ($pdo && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = '初始化失败：' . $e->getMessage();
        }
    }
}

if ($submitted && $action === 'change_password' && $installed && $pdo) {
    $password = (string) ($_POST['password'] ?? '');
    $confirm = (string) ($_POST['password_confirm'] ?? '');
    if (!$adminLoggedIn) {
        $errors[] = '请先登录后台，再修改管理员口令。';
    } elseif (strlen($password) < 8 || strlen($password) > 72) {
        $errors[] = '管理员口令至少 8 位，最多 72 个字节。';
    } elseif (!hash_equals($password, $confirm)) {
        $errors[] = '两次输入的管理员口令不一致。';
    } else {
        try {
            $stmt = $pdo->prepare('INSERT INTO settings (k, v) VALUES (?, ?)
                ON CONFLICT(k) DO UPDATE SET v = excluded.v');
            $stmt->execute(['admin_hash', password_hash($password, PASSWORD_DEFAULT)]);
            $stmt->execute(['cookie_secret', bin2hex(random_bytes(32))]);
            $notice = '管理员口令已更新，请重新登录后台。';
            $adminLoggedIn = false;
        } catch (Throwable $e) {
            $errors[] = '修改失败：' . $e->getMessage();
        }
    }
}

$allOk = !in_array(false, array_column($checks, 'ok'), true);
function h(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
}
?>
<!doctype html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" id="themeColor" content="#F6F4EE">
<title>初始化 · 我们玩什么？</title>
<link rel="icon" href="<?php echo dicevote_favicon(); ?>">
<script><?php echo dicevote_theme_boot(); ?></script>
<link rel="stylesheet" href="/assets/css/base.css">
<style>
  body { display: grid; place-items: center; padding: 40px 20px; }
  main { width: min(660px, 100%); }
  h1 { margin: 0 0 6px; font-size: 28px; font-weight: 800; letter-spacing: -.02em; }
  p.lede { margin: 0 0 24px; color: var(--fg-2); line-height: 1.7; }
  ul.checks { list-style: none; margin: 0 0 24px; padding: 0; border-top: 1px solid var(--line); }
  ul.checks li { display: grid; grid-template-columns: 22px 1fr; gap: 12px; padding: 12px 2px; border-bottom: 1px solid var(--line); }
  .dot { width: 20px; height: 20px; border-radius: 50%; display: grid; place-items: center; font-size: 12px; margin-top: 3px; }
  .ok .dot { background: rgba(var(--acid-rgb), .16); color: var(--acid-text); }
  .no .dot { background: rgba(var(--danger-bright-rgb), .16); color: var(--danger-fg); }
  .detail { color: var(--fg-2); font-size: 14px; word-break: break-all; }
  .actions { display: flex; gap: 12px; flex-wrap: wrap; margin-top: 20px; }
  code { padding: 1px 6px; border-radius: 5px; background: rgba(var(--lift-rgb), .07); font-size: 14px; }
  form.init { display: grid; gap: 14px; margin-top: 24px; }
  .field { display: grid; gap: 6px; color: var(--fg-2); font-size: 14px; }
  .field input { width: 100%; min-height: 44px; padding: 9px 12px; font: inherit; font-size: 16px; color: var(--fg); background: var(--panel-2); border: 1px solid var(--line-2); border-radius: var(--r-sm); }
  .errors { border: 1px solid rgba(var(--danger-bright-rgb), .4); border-radius: var(--r-sm); padding: 10px 14px; color: var(--danger-fg); }
  .notice { border: 1px solid rgba(var(--acid-rgb), .4); border-radius: var(--r-sm); padding: 10px 14px; color: var(--acid-text); }
  details { margin-top: 4px; }
  summary { cursor: pointer; color: var(--fg-2); font-size: 14px; }
  .hint { color: var(--fg-2); font-size: 13px; line-height: 1.6; }
</style>
</head>
<body>
<main>
  <h1><?= $installed ? ($notice !== '' && $action === 'install' ? '初始化完成' : '站点设置') : '初始化 DiceVote' ?></h1>

  <?php if ($errors): ?>
  <div class="errors" role="alert">
    <?php foreach ($errors as $error): ?><div><?= h($error) ?></div><?php endforeach; ?>
  </div>
  <?php endif; ?>
  <?php if ($notice !== ''): ?>
  <p class="notice"><?= h($notice) ?></p>
  <?php endif; ?>

  <?php if ($installed && $notice === ''): ?>
    <p class="lede">这个站点已经初始化完成，数据保存在下面的 SQLite 文件中。</p>
    <p class="detail">数据文件：<code><?= h($dbFile) ?></code></p>
    <div class="actions">
      <a class="btn btn-primary" href="/admin">去后台</a>
      <a class="btn btn-quiet" href="/">回首页</a>
    </div>
    <?php if ($adminLoggedIn): ?>
      <h2 style="margin-top:28px">修改管理员口令</h2>
      <form class="init" method="post" autocomplete="off">
        <input type="hidden" name="action" value="change_password">
        <label class="field">新管理员口令（至少 8 位）
          <input type="password" name="password" minlength="8" maxlength="72" required autocomplete="new-password">
        </label>
        <label class="field">再次输入新口令
          <input type="password" name="password_confirm" minlength="8" maxlength="72" required autocomplete="new-password">
        </label>
        <div class="actions"><button class="btn btn-primary" type="submit">更新口令</button></div>
      </form>
    <?php endif; ?>
  <?php elseif (!$installed): ?>
    <p class="lede">填写管理员口令并创建站点；账号、口令和数据都会保存在一个 SQLite 文件里，不需要 MySQL，也不需要手写配置文件。</p>

    <ul class="checks">
      <?php foreach ($checks as $check): ?>
      <li class="<?= $check['ok'] ? 'ok' : 'no' ?>">
        <span class="dot"><?= $check['ok'] ? '✓' : '!' ?></span>
        <div>
          <div><?= h($check['label']) ?></div>
          <?php if ($check['detail'] !== ''): ?><div class="detail"><?= h($check['detail']) ?></div><?php endif; ?>
        </div>
      </li>
      <?php endforeach; ?>
    </ul>

    <?php if (!$allOk): ?>
      <p class="hint">先修复标红的检查项，再刷新本页。数据目录需要 PHP 进程可写，默认是站点目录下的 data/。</p>
    <?php endif; ?>

    <form class="init" method="post" autocomplete="off">
      <input type="hidden" name="action" value="install">
      <label class="field">管理员口令（至少 8 位）
        <input type="password" name="password" minlength="8" maxlength="72" required autocomplete="new-password">
      </label>
      <label class="field">再次输入管理员口令
        <input type="password" name="password_confirm" minlength="8" maxlength="72" required autocomplete="new-password">
      </label>
      <details<?= $dirReady ? '' : ' open' ?>>
        <summary>数据库存放位置（默认即可）</summary>
        <label class="field" style="margin-top:10px">数据目录（绝对路径，默认是站点下的 data/）
          <input type="text" name="data_dir" value="<?= h($dir) ?>" spellcheck="false">
        </label>
        <p class="hint">修改目录时，初始化网页会自动写入 <code>api/config.local.php</code>，不需要你手动编辑。</p>
      </details>
      <div class="actions">
        <button class="btn btn-primary" type="submit"<?= $phpOk && $sqliteOk ? '' : ' disabled' ?>>创建并进入后台</button>
      </div>
    </form>
  <?php else: ?>
    <p class="lede">站点已就绪，可以开始使用。</p>
    <div class="actions">
      <a class="btn btn-primary" href="/admin">去后台登录</a>
      <a class="btn btn-quiet" href="/">回首页</a>
    </div>
  <?php endif; ?>
</main>
</body>
</html>
