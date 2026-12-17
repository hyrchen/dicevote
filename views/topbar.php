<?php if (!isset($page, $title)) { http_response_code(404); exit; } ?>
<header class="topbar">
  <div class="topbar-inner">
    <a class="brand" href="/" title="回到首页">
      <span class="brand-mark" aria-hidden="true"></span>
      <span class="brand-word"><b id="brandWord"><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?></b></span>
    </a>
    <div class="topbar-right">
      <?php if ($page === 'home'): ?>
        <a href="/admin" class="admin-link">管理后台</a>
      <?php elseif ($page === 'admin'): ?>
        <button class="btn btn-quiet" type="button" id="logout" hidden>退出</button>
      <?php else: ?>
        <span class="seat-count" id="seatCount"><i>已交</i><b class="num" id="seatSubmitted">0</b><span class="num">票</span></span>
        <button class="user-pill" type="button" id="userPill" hidden>
          <span class="user-dot" aria-hidden="true"></span>
          <b id="userName"></b>
          <span class="user-edit" aria-hidden="true">改</span>
        </button>
      <?php endif; ?>
      <?php require __DIR__ . '/theme-button.php'; ?>
    </div>
  </div>
</header>
