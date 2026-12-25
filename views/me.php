<?php
if (!isset($path) || !in_array($path, ['/me','/me/'], true)) { http_response_code(404); exit; }
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
$page = 'me';
$title = 'dicevote';
?>
<!doctype html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>个人中心 · dicevote</title>
<link rel="icon" href="<?= dicevote_favicon() ?>">
<script><?= dicevote_theme_boot() ?></script>
<link rel="stylesheet" href="/assets/css/base.css?v=2">
<link rel="stylesheet" href="/assets/css/result.css">
<link rel="stylesheet" href="/assets/css/profiles.css">
<link rel="stylesheet" href="/assets/css/members.css">
</head>
<body data-dock="0">
<?php require __DIR__ . '/topbar.php'; ?>
<main class="shell member-center" id="memberCenter">
  <h1 id="memberName">个人中心</h1>
  <p id="memberInfo" class="member-note" role="status">正在读取账号…</p>
  <p id="memberShare" class="member-note" hidden></p>
  <div class="member-actions" id="memberGuest" hidden>
    <button class="btn btn-primary" data-member="choose">选择成员</button>
    <button class="btn btn-quiet" data-member="register">注册账号</button>
    <button class="btn btn-quiet" data-member="login">账号登录</button>
  </div>
  <button class="member-text" id="memberRetry" hidden>重新加载</button>
  <div id="memberPrivate" hidden>
    <div class="member-actions">
      <button class="member-text" data-member="change_pin">修改 PIN</button>
      <button class="member-text" data-member="login">切换账号</button>
      <button class="member-text" data-member="logout">退出登录</button>
    </div>
    <div id="profiles" hidden></div>
    <section class="panel">
      <div class="panel-head"><h2>我的投票</h2><a href="/" class="member-text">回首页参与 →</a></div>
      <div id="memberVotes"></div>
    </section>
  </div>
</main>
<div class="toast" id="toast" role="status"></div>
<script src="/assets/js/ui.js"></script>
<script src="/assets/js/profiles.js"></script>
<script src="/assets/js/members.js"></script>
</body>
</html>
