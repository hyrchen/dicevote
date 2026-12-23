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
      <?php elseif ($page === 'poll'): ?>
        <span class="seat-count" id="seatCount"><i>已交</i><b class="num" id="seatSubmitted">0</b><span class="num">票</span></span>
        <button class="user-pill" type="button" id="userPill" hidden>
          <span class="user-dot" aria-hidden="true"></span>
          <b id="userName"></b>
          <span class="user-edit" aria-hidden="true">改</span>
        </button>
      <?php endif; ?>
      <?php if ($page !== 'admin'): ?>
        <a class="user-pill member-button" id="memberButton" href="/me">
          <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></svg>
          <b>个人中心</b>
        </a>
      <?php endif; ?>
      <?php require __DIR__ . '/theme-button.php'; ?>
    </div>
  </div>
</header>
<?php if ($page !== 'admin'): ?>
<dialog id="memberDialog" class="member-dialog" aria-labelledby="memberTitle">
  <form id="memberForm" novalidate>
    <div class="member-heading">
      <h2 id="memberTitle">登录</h2>
      <button type="button" class="member-text" id="memberClose">取消</button>
    </div>
    <p class="member-note" id="memberHint"></p>
    <div class="member-cores" id="memberCores" hidden></div>
    <label class="member-field" id="memberIdentityField">
      <span>账号名或成员编号</span>
      <input type="text" id="memberIdentity" name="identity" autocomplete="username" autocapitalize="none" spellcheck="false">
    </label>
    <label class="member-field" id="memberRoleField" hidden>
      <span>参与身份</span>
      <select id="memberRole" name="role">
        <option value="normal">普通成员（挑想玩的游戏）</option>
        <option value="core">核心成员（完整问卷与赴约追踪）</option>
      </select>
    </label>
    <label class="member-field" id="memberPinField">
      <span>6 位数字 PIN</span>
      <input id="memberPin" name="pin" type="password" inputmode="numeric" maxlength="6" autocomplete="current-password">
    </label>
    <label class="member-field" id="memberNewField" hidden>
      <span>新 PIN（6 位数字）</span>
      <input id="memberNew" name="newPin" type="password" inputmode="numeric" maxlength="6" autocomplete="new-password">
    </label>
    <p id="memberError" role="alert" hidden></p>
    <button class="btn btn-primary" id="memberSubmit" type="submit">登录</button>
    <div class="member-actions" id="memberModes">
      <button class="member-text" type="button" data-member="login">账号登录</button>
      <button class="member-text" type="button" data-member="register">注册账号</button>
      <button class="member-text" type="button" data-member="choose">选择核心成员</button>
    </div>
  </form>
</dialog>
<?php endif; ?>
