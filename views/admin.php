<?php
/**
 * 后台（/admin）：管理投票场次和游戏库。
 */
// 这个文件只能由 /admin 这个地址进来，直接访问不算
if (!preg_match('#^/admin/?$#', (string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH))) {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../api/lib.php';

header('Content-Type: text/html; charset=utf-8');

$defaultDate = (new DateTimeImmutable('next saturday', new DateTimeZone('Asia/Shanghai')))->format('Y-m-d');

// 已经登录过就直接把列表渲染出来，没登录才显示登录框（省一次 401）
$loggedIn = dicevote_admin_cookie_ok();
$page = 'admin';
$title = 'dicevote · 后台';
?>
<!doctype html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" id="themeColor" content="#F6F4EE">
<title><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?></title>
<link rel="icon" href="<?php echo dicevote_favicon(); ?>">
<script><?php echo dicevote_theme_boot(); ?></script>
<link rel="stylesheet" href="/assets/css/base.css?v=2">
<link rel="stylesheet" href="/assets/css/admin.css?v=2">
<link rel="stylesheet" href="/assets/css/admin-members.css">
</head>
<body data-dock="0">
<?php require __DIR__ . '/topbar.php'; ?>
<main class="shell">
  <h1 class="vh">dicevote · 后台</h1>
  <div class="card login" id="loginCard"<?php echo $loggedIn ? ' hidden' : ''; ?>>
    <h2>登录</h2>
    <form id="loginForm" class="row">
      <label class="vh" for="key">口令</label>
      <input id="key" type="password" placeholder="口令" autocomplete="current-password">
      <button class="btn btn-primary" type="submit" id="loginBtn">进入</button>
    </form>
    <p class="hint">口令是 <code>api/config.php</code> 里的 <code>admin_token</code>，登录后 7 天内不用再输。</p>
  </div>

  <div id="panel"<?php echo $loggedIn ? '' : ' hidden'; ?>>
    <nav class="tabs" aria-label="后台管理">
      <button type="button" aria-controls="pollPanel" aria-pressed="true" id="pollTab">投票</button>
      <button type="button" aria-controls="memberPanel" aria-pressed="false" id="memberTab">成员管理</button>
      <button type="button" aria-controls="gamePanel" aria-pressed="false" id="gameTab">游戏库</button>
      <button type="button" aria-controls="scorePanel" aria-pressed="false" id="scoreTab">计分规则</button>
    </nav>
    <section id="pollPanel">
      <div class="card">
        <div class="card-head"><h2>新建一场</h2><span class="count">同一天每种类型最多一场</span></div>
        <form id="createForm">
          <div class="create-fields">
            <label>日期<input id="newDate" type="date" value="<?php echo htmlspecialchars($defaultDate, ENT_QUOTES, 'UTF-8'); ?>" required></label>
            <label>投票类型<select id="newType"><option value="both">游戏 + 时间</option><option value="time">仅时间</option><option value="game">仅游戏</option></select></label>
            <label>标题<input id="newTitle" maxlength="80" placeholder="选填，最多 80 字"></label>
          </div>
          <details id="choices">
            <summary>候选游戏 · <span id="selectedCount">加载中…</span></summary>
            <div class="row"><button type="button" class="btn btn-quiet" id="selectAll">全选</button><button type="button" class="btn btn-quiet" id="clearAll">清空</button></div>
            <div id="gameChoices"></div>
          </details>
          <button class="btn btn-primary" type="submit" id="createBtn">生成投票</button>
        </form>
      </div>

      <div class="card">
        <div class="card-head">
          <h2>所有投票</h2>
          <span class="count" id="pollCount"></span>
        </div>
        <div id="polls"></div>
        <div class="pager" id="pager" hidden>
          <button class="btn btn-quiet" type="button" id="prevPage">上一页</button>
          <span class="pager-info" id="pageInfo"></span>
          <button class="btn btn-quiet" type="button" id="nextPage">下一页</button>
        </div>
      </div>
    </section>
    <section class="card" id="memberPanel" hidden>
      <div class="card-head">
        <h2>成员管理 <span class="count" id="memberCount"></span></h2>
        <button class="btn btn-primary" type="button" id="addMember" disabled>新增成员</button>
      </div>
      <div class="fields member-filters">
        <input type="search" id="memberSearch" aria-label="搜索账号名、编号或最近昵称" placeholder="搜索账号名、编号或最近昵称">
        <select id="memberFilter" aria-label="筛选成员">
          <option value="all">全部成员</option><option value="core">核心成员</option><option value="normal">普通成员</option><option value="disabled">已禁用</option>
        </select>
      </div>
      <p class="hint" id="memberStatus" role="status"></p>
      <button type="button" class="btn btn-quiet" id="retryMembers" hidden>重新加载</button>
      <div id="memberRows"></div>
    </section>
    <section class="card" id="gamePanel" hidden>
      <div class="card-head"><h2>游戏库 <span id="gameCount" class="count"></span></h2><button class="btn btn-primary" type="button" id="addGame">新增游戏</button></div>
      <div id="games">加载中…</div>
    </section>
    <section class="card" id="scorePanel" hidden>
      <h2>计分规则</h2>
      <p class="hint">保存后，所有游戏投票都按新规则重新计分，包括已停票的场次。原始选票不变。</p>
      <p id="scoreStatus" class="hint" role="status"></p>
      <button type="button" class="btn btn-quiet" id="retryScores" hidden>重新加载</button>
      <form id="scoreForm" hidden>
        <div id="scoreFields"></div>
        <div class="score-actions">
          <button type="button" id="resetScores" class="btn btn-quiet" hidden>全部恢复默认</button>
          <button type="submit" id="saveScores" class="btn btn-primary" disabled>保存规则</button>
        </div>
      </form>
    </section>
  </div>
</main>

<dialog class="players-sheet editor" id="memberDialog" aria-labelledby="memberTitle">
  <div class="players-top"><h2 class="players-title" id="memberTitle"></h2></div>
  <form id="memberForm" class="players-body">
    <div class="fields">
      <label class="wide">账号名<input id="memberName" autocomplete="off" required placeholder="1 到 12 个字"></label>
      <label>身份<select id="memberRole"><option value="normal">普通成员</option><option value="core">核心成员</option></select></label>
      <label>状态<select id="memberEnabled"><option value="yes">启用</option><option value="no">禁用</option></select></label>
      <label>新 PIN<input type="password" id="memberPin" autocomplete="new-password" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" placeholder="6 位数字" required></label>
      <label class="wide">选择注册账号<select id="memberSource" required></select></label>
    </div>
    <p id="memberHint" class="hint"></p>
    <p id="memberError" role="alert"></p>
  </form>
  <div class="confirm-actions">
    <button type="button" class="btn btn-quiet" id="cancelMember">取消</button>
    <button type="submit" form="memberForm" class="btn btn-primary" id="saveMember">保存</button>
  </div>
</dialog>

<dialog class="players-sheet editor" id="gameDialog" aria-labelledby="gameTitle">
  <div class="players-top"><h2 class="players-title" id="gameTitle">新增游戏</h2></div>
  <form id="gameForm" class="players-body">
    <div class="fields">
      <label>中文名<input name="zh" maxlength="120" required></label>
      <label>英文名<input name="en" maxlength="120"></label>
      <label class="wide">类型标签（逗号分隔，最多 8 个，每个 30 字）<input name="genre"></label>
      <label>语言<input name="lang" value="中文" maxlength="30"></label>
      <label>画面<select name="dim"><option>2D</option><option>3D</option></select></label>
      <label>Steam App ID<input type="number" min="0" max="4294967295" name="appid"></label>
      <label>排序（小的在前）<input type="number" name="sort" min="0" max="99999" required></label>
      <label>小黑盒评分<input type="number" min="0" max="10" step="any" name="heybox"></label>
      <label>小黑盒评价数<input name="votes" maxlength="30" placeholder="如 2.5万"></label>
      <label>Steam 好评率（%）<input type="number" min="0" max="100" step="any" name="steam"></label>
      <label>IGN 评分<input type="number" min="0" max="10" step="any" name="ign"></label>
      <label class="wide">截图 1<input name="art1" maxlength="2048" placeholder="以 / 开头的路径或 HTTP(S) 地址"></label>
      <label class="wide">截图 2<input name="art2" maxlength="2048" placeholder="以 / 开头的路径或 HTTP(S) 地址"></label>
    </div>
    <div class="card-head"><strong>奖项</strong><button type="button" id="addAward" class="btn btn-quiet">添加奖项</button></div>
    <div id="awards"></div>
  </form>
  <div class="confirm-actions">
    <button type="button" class="btn btn-quiet" id="cancelGame">取消</button>
    <button type="submit" form="gameForm" class="btn btn-primary" id="saveGame">保存游戏</button>
  </div>
</dialog>
<template id="awardTemplate">
  <div class="fields award">
    <label>颁奖机构<select class="body"><option value="tga">The Game Awards</option><option value="joystick">金摇杆奖</option></select></label>
    <label>年份<input class="year" type="number" min="1900" max="9999" required></label>
    <label>奖项简称<input class="short" maxlength="80" required></label>
    <label>结果<select class="won"><option value="yes">获奖</option><option value="no">提名</option></select></label>
    <label class="wide">奖项全称<input class="full" maxlength="240"></label>
    <button type="button" class="btn btn-danger">移除奖项</button>
  </div>
</template>

<div class="toast" id="toast" role="status" aria-live="polite"></div>

<dialog class="confirm" id="confirmDialog" tabindex="-1">
  <form class="confirm-form" method="dialog">
    <p class="confirm-text" id="confirmText"></p>
    <div class="confirm-actions">
      <button class="btn btn-quiet" type="submit" value="cancel">取消</button>
      <button class="btn btn-danger" type="submit" value="ok" id="confirmOk">确定</button>
    </div>
  </form>
</dialog>

<dialog class="players-sheet" id="playersDialog" tabindex="-1" aria-labelledby="playersTitle">
  <div class="players-top">
    <div>
      <h2 class="players-title" id="playersTitle">投票人</h2>
      <p class="players-meta" id="playersMeta"></p>
    </div>
    <button class="btn btn-quiet" type="button" id="playersClose">关闭</button>
  </div>
  <div class="players-body" id="playersBody"></div>
</dialog>

<script src="/assets/js/ui.js"></script>
<script src="/assets/js/admin-members.js"></script>
<script src="/assets/js/admin.js?v=3"></script>
</body>
</html>
