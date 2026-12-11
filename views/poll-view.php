<?php
// 这个文件是模板，只能由 views/poll.php 载入
if (!defined('DICEVOTE_POLL_VIEW')) {
    http_response_code(404);
    exit;
}
?>
<!doctype html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" id="themeColor" content="#F6F4EE">
<title><?php echo htmlspecialchars($title, ENT_QUOTES, 'UTF-8'); ?></title>
<link rel="icon" href="<?php echo dicevote_favicon(); ?>">
<script><?php echo dicevote_theme_boot(); ?></script>
<link rel="stylesheet" href="/assets/css/base.css">
<link rel="stylesheet" href="/assets/css/vote.css">
<link rel="stylesheet" href="/assets/css/time.css">
<link rel="stylesheet" href="/assets/css/result.css">
</head>
<body data-view="boot">

<a class="skip" href="#main">跳到正文</a>

<header class="topbar">
  <a class="brand" href="./" aria-label="回到这一场">
    <span class="brand-mark" aria-hidden="true"></span>
    <span class="brand-word"><b id="brandWord"><?php echo htmlspecialchars($title, ENT_QUOTES, 'UTF-8'); ?></b></span>
  </a>
  <div class="topbar-right">
    <span class="seat-count" id="seatCount"><i>已交</i><b class="num" id="seatSubmitted">0</b><span class="num">票</span></span>
    <button class="theme-btn" type="button" id="themeToggle" aria-label="切换配色：浅色">
      <svg class="ico-sun" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
           stroke-linecap="round" aria-hidden="true">
        <circle cx="12" cy="12" r="4.2"/>
        <path d="M12 2.6v2.2M12 19.2v2.2M2.6 12h2.2M19.2 12h2.2M5.3 5.3l1.6 1.6M17.1 17.1l1.6 1.6M18.7 5.3l-1.6 1.6M6.9 17.1l-1.6 1.6"/>
      </svg>
      <svg class="ico-moon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
           stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path d="M20.5 14.2A8.6 8.6 0 0 1 9.8 3.5 8.7 8.7 0 1 0 20.5 14.2z"/>
      </svg>
      <svg class="ico-auto" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
           stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <rect x="2.4" y="3.6" width="19.2" height="13.4" rx="2.2"/>
        <path d="M8.4 21h7.2M12 17v4"/>
      </svg>
      <span class="theme-btn-t"></span>
    </button>
    <button class="user-pill" type="button" id="userPill" hidden>
      <span class="user-dot" aria-hidden="true"></span>
      <b id="userName"></b>
      <span class="user-edit" aria-hidden="true">改</span>
    </button>
  </div>
</header>

<main id="main" class="shell">

  <!-- 领票 -->
  <section class="view" data-view="join" hidden>
    <div class="join-wrap">
      <h1 class="join-title" id="joinTitle">领票</h1>
      <p class="join-lede" id="joinLede"></p>

      <form class="join-form" id="joinForm" autocomplete="off" novalidate>
        <label class="field">
          <span class="field-label">你的名字</span>
          <input id="joinName" name="name" type="text" maxlength="12" placeholder="填个名字" required
                 autocomplete="nickname" enterkeyhint="go" spellcheck="false">
        </label>
        <button class="btn btn-primary" type="submit" id="joinBtn">领票</button>
      </form>

      <p class="join-foot"><button class="btn btn-quiet" type="button" id="joinCopy">复制围观链接</button></p>
    </div>
  </section>

  <!-- 01 划掉 -->
  <section class="view" data-view="exclude" hidden>
    <ol class="rail" data-rail aria-label="进度"></ol>

    <header class="view-head">
      <h2 class="view-title">划掉不想玩的</h2>
    </header>

    <div class="exclude-meta">
      <p class="counter"><b class="num" id="exCount">0</b>/ <span id="exMax">15</span> 已划掉</p>
    </div>

    <div class="game-grid" id="gameGrid" role="group" aria-label="游戏清单"></div>
  </section>

  <!-- 02 心头好 -->
  <section class="view" data-view="favorite" hidden>
    <ol class="rail" data-rail aria-label="进度"></ol>

    <header class="view-head">
      <h2 class="view-title" id="favTitle">挑心头好</h2>
    </header>

    <div class="fav-grid" id="favGrid" role="group" aria-label="可选的游戏"></div>
  </section>

  <!-- 03 抽签 -->
  <section class="view" data-view="draw" hidden>
    <ol class="rail" data-rail aria-label="进度"></ol>

    <header class="view-head">
      <h2 class="view-title">抽三个</h2>
      <p class="view-note" id="drawProgress"></p>
    </header>

    <div class="draw-stage" id="drawStage">
      <div class="wall" id="drawWall" hidden></div>
      <div class="draw-cards" id="drawCards"></div>
      <span class="draw-flash" id="drawFlash" aria-hidden="true"></span>
    </div>
    <p class="vh" id="drawAnnounce" role="status" aria-live="polite"></p>
  </section>

  <!-- 04 时间 -->
  <section class="view" data-view="time" hidden>
    <ol class="rail" data-rail aria-label="进度"></ol>

    <header class="view-head">
      <h2 class="view-title">什么时间有空</h2>
      <p class="view-note">一格半小时，比如 19:00–19:30。点一下选中，按住拖动可以连着选一片。只算受邀的人。</p>
    </header>

    <div class="tt-tools">
      <span class="tt-tools-note" id="slotScopeNote">默认只看晚上</span>
      <button class="tt-scope" type="button" id="slotScope">显示全天</button>
    </div>

    <div class="tt" id="slotGrid" role="group" aria-label="我那天有空的时段"></div>
  </section>

  <!-- 05 结果 -->
  <section class="view" data-view="done" hidden>
    <ol class="rail" data-rail aria-label="进度"></ol>

    <article class="winner-card" id="winnerCard">
      <span class="winner-art" id="winnerArt" aria-hidden="true"></span>
      <div class="winner-body">
        <p class="winner-label" id="winnerLabel">现在的第一</p>
        <h1 class="winner-name" id="winnerName">—</h1>
        <p class="winner-meta" id="winnerMeta"></p>
      </div>
      <div class="winner-score" id="winnerScoreBox">
        <b class="num" id="winnerScore">0</b>
        <i>分</i>
      </div>
    </article>

    <section class="panel">
      <div class="panel-head">
        <h2>时间表</h2>
        <p class="panel-note" id="timeNote"></p>
      </div>
      <p class="time-summary" id="timeSummary" hidden></p>
      <div class="tt-tools">
        <span class="tt-tools-note" id="timeScopeNote">默认只看晚上</span>
        <button class="tt-scope" type="button" id="timeScope">显示全天</button>
      </div>
      <div class="tt tt-result" id="timeTable" role="group" aria-label="所有人都有空的时段"></div>
      <p class="tt-legend" id="timeLegend">
        <span class="lg lg-full" aria-hidden="true"></span>全员有空
        <span class="lg lg-part" aria-hidden="true"></span>有人没空
      </p>
      <p class="empty" id="timeEmpty" hidden>受邀的人还没填时间。</p>
    </section>

    <section class="panel">
      <div class="panel-head">
        <h2>排名</h2>
        <p class="panel-note" id="boardNote"></p>
      </div>
      <ol class="rows" id="rows"></ol>
      <p class="empty" id="boardEmpty" hidden>还没有人投票。</p>
    </section>

    <section class="panel">
      <div class="panel-head">
        <h2>大家的票</h2>
        <p class="panel-note" id="ballotNote"></p>
      </div>
      <div class="ballot-grid" id="ballots"></div>
      <p class="empty" id="ballotEmpty" hidden>还没有人交票。</p>
    </section>
  </section>

</main>

<div class="dock" id="dock" hidden>
  <div class="dock-inner">
    <p class="dock-note" id="dockNote"></p>
    <div class="dock-actions">
      <button class="btn btn-quiet dock-back" type="button" id="dockBack" hidden>
        <span aria-hidden="true">←</span><span class="dock-back-t">上一步</span>
      </button>
      <button class="btn btn-quiet" type="button" id="dockAlt" hidden></button>
      <button class="btn btn-primary" type="button" id="dockBtn"><span id="dockLabel">继续</span><span class="btn-ico" aria-hidden="true">→</span></button>
    </div>
  </div>
</div>

<div class="toast" id="toast" role="status" aria-live="polite"></div>

<dialog class="sheet" id="renameDialog">
  <form id="renameForm" class="sheet-form" novalidate>
    <h2 class="sheet-title">改个名字</h2>
    <label class="field">
      <span class="field-label">名字</span>
      <input id="renameInput" type="text" maxlength="12" placeholder="1 到 12 个字" autocomplete="nickname" spellcheck="false">
    </label>
    <div class="sheet-actions">
      <button class="btn btn-quiet" type="button" id="renameCancel">取消</button>
      <button class="btn" type="submit" id="renameSubmit">保存</button>
    </div>
  </form>
</dialog>

<noscript>
  <p style="padding:24px;text-align:center;color:var(--fg-2)">这个页面要开着 JavaScript 才能投票。</p>
</noscript>

<script>
window.DICEVOTE_BOOT = {
  date: <?php echo json_encode($date, JSON_UNESCAPED_UNICODE); ?>,
  token: <?php echo json_encode($token, JSON_UNESCAPED_UNICODE); ?>
};
</script>
<script src="/assets/js/api.js"></script>
<script src="/assets/js/ui.js"></script>
<script src="/assets/js/vote.js"></script>
</body>
</html>
