<?php
/**
 * 后台（/admin）：登录后建某一天的投票，复制三条链接，停票或重投。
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
?>
<!doctype html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" id="themeColor" content="#F6F4EE">
<title>后台 · 我们玩什么？</title>
<link rel="icon" href="<?php echo dicevote_favicon(); ?>">
<script><?php echo dicevote_theme_boot(); ?></script>
<link rel="stylesheet" href="/assets/css/base.css">
<style>
  body { background: var(--bg); color: var(--fg); font-family: var(--font); margin: 0; }
  .wrap { max-width: 940px; margin: 0 auto; padding: 32px 22px 90px; }
  .head { display: flex; align-items: center; justify-content: space-between; gap: 16px; margin-bottom: 28px; }
  .head-actions { display: flex; align-items: center; gap: 10px; }
  .head h1 { margin: 0; font-size: 26px; font-weight: 800; letter-spacing: -.02em; }

  .card { padding: 20px; border: 1px solid var(--line); border-radius: 16px; background: var(--panel); }
  .card + .card { margin-top: 18px; }
  .card h2 { margin: 0 0 14px; font-size: 17px; font-weight: 800; }
  .card-head { display: flex; align-items: baseline; justify-content: space-between; gap: 12px; }
  .count { font-family: var(--mono); font-size: 12px; letter-spacing: .06em; color: var(--fg-3); }

  .row { display: flex; gap: 10px; align-items: center; flex-wrap: wrap; }
  .row input {
    height: 52px; padding: 0 14px; border: 1px solid var(--line); border-radius: 12px;
    background: var(--panel-2); color: var(--fg); font: inherit; font-size: 16px;
  }
  .row input:focus-visible { outline: 2px solid var(--acid); outline-offset: 1px; }

  .login { max-width: 420px; margin: 14vh auto 0; }
  .hint { margin: 12px 0 0; font-size: 13px; line-height: 1.6; color: var(--fg-3); }
  code { padding: 1px 5px; border-radius: 4px; background: rgba(var(--lift-rgb), .07); font-family: var(--mono); font-size: 12px; }

  .poll { padding: 16px; border: 1px solid var(--line); border-radius: 14px; background: var(--panel-2); }
  .poll + .poll { margin-top: 12px; }
  .poll-top { display: flex; align-items: baseline; justify-content: space-between; gap: 12px; flex-wrap: wrap; }
  .poll-date { font-family: var(--mono); font-size: 18px; font-weight: 700; }
  .poll-meta { margin: 6px 0 0; font-size: 13px; color: var(--fg-2); }

  .links { display: grid; gap: 8px; margin-top: 12px; }
  .link { display: flex; gap: 8px; align-items: center; }
  .link .tag { flex: none; width: 44px; font-size: 13px; color: var(--fg-3); }
  .link-token { display: none; flex: 1; min-width: 0; font-family: var(--mono); font-size: 12px; color: var(--fg-2); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
  .link input {
    flex: 1; min-width: 0; height: 52px; padding: 0 12px; border: 1px solid var(--line);
    border-radius: 12px; background: var(--panel); color: var(--fg-2); font-family: var(--mono); font-size: 12px;
  }

  /* 这一排按钮贴着卡片左边起头：整组左移抵消第一个按钮的内边距，
     而不是把第一个按钮的 padding-left 清零——那样 hover 背景圆会缺一块，
     看着像光斑跑偏。 */
  .poll-actions {
    display: flex; gap: 8px; margin-top: 12px; margin-left: -10px; flex-wrap: wrap;
  }
  .poll-actions .btn { padding: 0 10px; }

  /* 投票人：单独的弹层，不动列表布局 */
  .players-sheet {
    display: flex;
    flex-direction: column;
    width: min(560px, calc(100vw - 32px));
    max-height: min(80vh, 720px);
    padding: 0;
    border: 1px solid var(--line-2);
    border-radius: 18px;
    background: var(--panel-3);
    color: var(--fg);
    box-shadow: var(--shadow-2);
    overflow: hidden;
  }
  .players-sheet:not([open]) { display: none; }
  .players-sheet:focus, .players-sheet:focus-visible { outline: none; }
  .players-sheet::backdrop { background: var(--backdrop); }

  .players-top {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 12px;
    flex: none;
    padding: 20px 20px 14px;
    border-bottom: 1px solid var(--line);
  }
  .players-title { margin: 0; font-size: 17px; font-weight: 700; }
  .players-meta { margin: 5px 0 0; font-size: 12.5px; color: var(--fg-3); }
  .players-top .btn { flex: none; height: 38px; padding: 0 10px; font-size: 14px; }

  .players-body { flex: 1; min-height: 0; overflow-y: auto; padding: 6px 20px 20px; }
  .players-head { margin: 14px 0 4px; font-family: var(--mono); font-size: 11px; letter-spacing: .08em; color: var(--fg-3); }
  .players-head:first-child { margin-top: 2px; }
  .players-empty { margin: 14px 0; font-size: 13px; color: var(--fg-3); }
  .player { display: flex; align-items: center; gap: 10px; padding: 7px 0; border-bottom: 1px solid var(--line); }
  .player:last-child { border-bottom: 0; }
  .player-seat { flex: none; width: 28px; font-family: var(--mono); font-size: 11px; color: var(--fg-3); }
  .player-name { flex: 0 0 auto; max-width: 7em; font-size: 14px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
  .player-what { flex: 1; min-width: 0; font-size: 12px; color: var(--fg-3); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
  .player .btn { flex: none; height: 34px; padding: 0 8px; font-size: 13px; }

  @media (max-width: 640px) {
    .players-sheet { width: calc(100vw - 20px); max-height: 85vh; }
    .players-top { padding: 16px 16px 12px; }
    .players-body { padding: 4px 16px 16px; }
    /* 窄屏把详情折到名字下面，删掉只剩名字会看不出交没交 */
    .player {
      display: grid;
      grid-template-columns: 26px minmax(0, 1fr) auto;
      grid-template-areas:
        "seat name btn"
        ". what btn";
      align-items: center;
      column-gap: 8px;
      padding: 8px 0;
    }
    .player-seat { grid-area: seat; width: auto; }
    .player-name { grid-area: name; max-width: none; }
    .player-what { grid-area: what; white-space: normal; line-height: 1.45; }
    .player .btn { grid-area: btn; }
  }

  /* 窄屏放不下整天 URL：换成令牌一行，三行才分得清 */
  @media (max-width: 720px) {
    .link input { display: none; }
    .link-token { display: block; padding: 4px 0; }
    .link .tag { width: 38px; }
  }

  /* 破坏性操作的确认，用页面内的弹层，不用浏览器原生 confirm */
  .confirm {
    width: min(420px, calc(100vw - 32px));
    padding: 0;
    border: 1px solid var(--line-2);
    border-radius: 18px;
    background: var(--panel-3);
    color: var(--fg);
    box-shadow: var(--shadow-2);
  }
  .confirm::backdrop { background: var(--backdrop); }
  /* 焦点落在弹层自身是为了不框住某个按钮，所以弹层自己也不画焦点环 */
  .confirm:focus,
  .confirm:focus-visible { outline: none; }
  .confirm-form { display: grid; gap: 18px; padding: 22px; }
  .confirm-text { margin: 0; font-size: 16px; line-height: 1.6; }
  .confirm-actions { display: flex; justify-content: flex-end; gap: 4px; }
  .confirm-actions .btn { height: 44px; padding: 0 16px; }

  .pager {
    display: flex; align-items: center; justify-content: center; gap: 12px;
    margin-top: 18px; padding-top: 16px; border-top: 1px solid var(--line);
  }
  .pager-info { font-family: var(--mono); font-size: 13px; color: var(--fg-2); min-width: 96px; text-align: center; }
</style>
</head>
<body>
<div class="wrap">
  <div class="head">
    <h1>后台</h1>
    <div class="head-actions">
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
      <button class="btn btn-quiet" type="button" id="logout" hidden>退出</button>
    </div>
  </div>

  <div class="card login" id="loginCard"<?php echo $loggedIn ? ' hidden' : ''; ?>>
    <h2>登录</h2>
    <form id="loginForm" class="row">
      <label class="vh" for="key">口令</label>
      <input id="key" type="password" placeholder="口令" autocomplete="current-password" style="flex:1">
      <button class="btn" type="submit" id="loginBtn">进入</button>
    </form>
    <p class="hint">口令是 <code>api/config.php</code> 里的 <code>admin_token</code>，登录后 7 天内不用再输。</p>
  </div>

  <div id="panel"<?php echo $loggedIn ? '' : ' hidden'; ?>>
    <div class="card">
      <h2>新建一场</h2>
      <form id="createForm" class="row">
        <label class="vh" for="newDate">日期</label>
        <input id="newDate" type="date" value="<?php echo htmlspecialchars($defaultDate, ENT_QUOTES, 'UTF-8'); ?>" required>
        <button class="btn" type="submit" id="createBtn">生成投票</button>
      </form>
      <p class="hint">一天只能开一场。生成后把下面的链接发出去。</p>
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
  </div>
</div>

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
<script>
(function () {
  'use strict';

  var $ = function (id) { return document.getElementById(id); };
  var els = {
    loginCard: $('loginCard'), loginForm: $('loginForm'), loginBtn: $('loginBtn'),
    key: $('key'), panel: $('panel'), logout: $('logout'),
    createForm: $('createForm'), createBtn: $('createBtn'),
    newDate: $('newDate'), polls: $('polls'), pollCount: $('pollCount'),
    pager: $('pager'), prevPage: $('prevPage'), nextPage: $('nextPage'), pageInfo: $('pageInfo')
  };
  var page = 1;

  function call(body) {
    return fetch('/api/admin.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(body)
    }).then(function (res) {
      return res.text().then(function (text) {
        var data = null;
        try { data = JSON.parse(text); } catch (e) { data = null; }
        if (!res.ok || !data || data.ok === false) {
          throw new Error((data && data.message) || '服务器没响应');
        }
        return data;
      });
    });
  }

  function showPanel(data) {
    els.loginCard.hidden = true;
    els.panel.hidden = false;
    els.logout.hidden = false;
    renderPolls(data);
  }

  function showLogin() {
    els.loginCard.hidden = false;
    els.panel.hidden = true;
    els.logout.hidden = true;
  }

  /** 翻到某一页 */
  function loadPage(n) {
    return call({ action: 'list', page: n }).then(function (data) {
      showPanel(data);
      els.polls.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }).catch(function (err) {
      UI.toast(err.message, { bad: true });
    });
  }

  function button(label, variant, onClick) {
    var btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'btn ' + variant;
    btn.textContent = label;
    btn.addEventListener('click', onClick);
    return btn;
  }

  /** 投票人名单：受邀、普通分组，每行一个删除 */
  function renderPlayers(body, poll, players, onCount) {
    body.textContent = '';

    if (!players.length) {
      var none = document.createElement('p');
      none.className = 'players-empty';
      none.textContent = '还没有人领票。';
      body.appendChild(none);
      return;
    }

    [['invite', '受邀'], ['guest', '普通']].forEach(function (group) {
      var list = players.filter(function (p) { return p.kind === group[0]; });
      if (!list.length) return;

      var head = document.createElement('p');
      head.className = 'players-head';
      head.textContent = group[1] + ' · ' + list.length + ' 人';
      body.appendChild(head);

      list.forEach(function (player) {
        var row = document.createElement('div');
        row.className = 'player';

        var seat = document.createElement('span');
        seat.className = 'player-seat';
        seat.textContent = '#' + player.seat;

        var name = document.createElement('b');
        name.className = 'player-name';
        name.textContent = player.name;

        var what = document.createElement('span');
        what.className = 'player-what';
        var bits = [];
        if (player.submitted) {
          bits.push('已交');
        } else {
          bits.push('没交');
        }
        if (player.picks) bits.push('抽了 ' + player.picks + ' 个');
        if (player.favorites) bits.push('心头好 ' + player.favorites);
        if (player.vetoes) bits.push('划掉 ' + player.vetoes);
        if (player.free) bits.push('时间 ' + player.free + ' 段');
        if (player.draws > 1) bits.push('重抽 ' + (player.draws - 1));
        what.textContent = bits.join(' · ');

        row.appendChild(seat);
        row.appendChild(name);
        row.appendChild(what);
        row.appendChild(button('删除', 'btn-danger', function () {
          askConfirm('删掉「' + player.name + '」的票？他得重新领一次票。', function () {
            call({ action: 'remove_player', date: poll.date, seat: player.seat, page: page }).then(function (data) {
              renderPlayers(body, poll, data.players, onCount);
              if (onCount) {
                var updated = (data.polls || []).filter(function (p) { return p.date === poll.date; })[0];
                if (updated) {
                  poll.invite = updated.invite;
                  poll.guest = updated.guest;
                  poll.submitted = updated.submitted;
                  onCount(updated);
                }
              }
              UI.toast('已删掉「' + player.name + '」');
            }).catch(function (err) {
              UI.toast(err.message, { bad: true });
            });
          });
        }));

        body.appendChild(row);
      });
    });
  }

  /* ---------------- 投票人弹层 ---------------- */

  var playersDialog = $('playersDialog');
  var playersTitle = $('playersTitle');
  var playersBody = $('playersBody');
  var playersMeta = $('playersMeta');

  function openPlayers(poll, onCount) {
    playersTitle.textContent = poll.date + ' 的投票人';
    playersMeta.textContent = '受邀 ' + poll.invite + ' 人 · 普通 ' + poll.guest + ' 人';
    playersBody.textContent = '';
    playersBody.innerHTML = '<p class="players-empty">读取中…</p>';
    playersDialog.showModal();
    // 焦点落在弹层本身，别落在「关闭」上——否则会出现一圈焦点框，看着像边框
    playersDialog.focus();

    call({ action: 'players', date: poll.date }).then(function (data) {
      renderPlayers(playersBody, poll, data.players, function (next) {
        playersMeta.textContent = '受邀 ' + next.invite + ' 人 · 普通 ' + next.guest + ' 人';
        onCount(next);
      });
    }).catch(function (err) {
      playersBody.innerHTML = '';
      UI.toast(err.message, { bad: true });
    });
  }

  $('playersClose').addEventListener('click', function () { playersDialog.close(); });

  /** 页面内的确认弹层，替掉浏览器原生 confirm */
  var confirmDialog = $('confirmDialog');
  var confirmText = $('confirmText');

  function askConfirm(message, onOk) {
    confirmText.textContent = message;
    confirmDialog.returnValue = '';
    confirmDialog.addEventListener('close', function handler() {
      confirmDialog.removeEventListener('close', handler);
      if (confirmDialog.returnValue === 'ok') onOk();
    });
    confirmDialog.showModal();
    // 焦点落在弹层本身，别落在某个按钮上——否则会出现一圈焦点框，看着像边框
    confirmDialog.focus();
  }

  function renderPolls(data) {
    var polls = data.polls || [];
    page = data.page || 1;
    els.polls.textContent = '';
    els.pollCount.textContent = data.total ? '共 ' + data.total + ' 场' : '';

    if (!polls.length) {
      var empty = document.createElement('p');
      empty.className = 'hint';
      empty.textContent = '还没有投票，上面先建一场。';
      els.polls.appendChild(empty);
    }

    polls.forEach(function (poll) {
      var box = document.createElement('div');
      box.className = 'poll';

      var top = document.createElement('div');
      top.className = 'poll-top';
      var date = document.createElement('span');
      date.className = 'poll-date';
      date.textContent = poll.date;
      top.appendChild(date);

      var meta = document.createElement('p');
      meta.className = 'poll-meta';
      meta.textContent = '受邀 ' + poll.invite + ' 人 · 普通 ' + poll.guest + ' 人 · 已交 ' + poll.submitted + ' 票';

      var links = document.createElement('div');
      links.className = 'links';
      [['受邀', poll.links.invite], ['普通', poll.links.guest], ['围观', poll.links.public]].forEach(function (pair) {
        var row = document.createElement('div');
        row.className = 'link';

        var tag = document.createElement('span');
        tag.className = 'tag';
        tag.textContent = pair[0];

        var input = document.createElement('input');
        input.readOnly = true;
        input.value = pair[1];
        input.setAttribute('aria-label', pair[0] + '链接');
        input.addEventListener('focus', function () { input.select(); });

        // 窄屏输入框放不下整天 URL，令牌会被裁掉，改用短的一行
        var token = document.createElement('span');
        token.className = 'link-token';
        var tokenMatch = pair[1].match(/((?:inv|gst)-[a-z0-9]+)/);
        token.textContent = tokenMatch ? tokenMatch[1] : '不带令牌';

        row.appendChild(tag);
        row.appendChild(input);
        row.appendChild(token);
        row.appendChild(button('复制', 'btn-quiet', function () {
          navigator.clipboard.writeText(pair[1]).then(function () {
            UI.toast(pair[0] + '链接已复制');
          }, function () {
            input.select();
            UI.toast('复制不了，链接已经选中，按 Ctrl+C', { bad: true });
          });
        }));

        // 链接泄露了就换一条，已经领过票的人不受影响
        if (pair[0] !== '围观') {
          var kind = pair[0] === '受邀' ? 'invite' : 'guest';
          row.appendChild(button('重置', 'btn-danger', function () {
            askConfirm('换掉' + pair[0] + '链接？旧链接立刻失效，已经领过票的人还能继续投。', function () {
              call({ action: 'rotate_token', date: poll.date, kind: kind, page: page }).then(function (data) {
                renderPolls(data);
                UI.toast(pair[0] + '链接已换新');
              }).catch(function (err) {
                UI.toast(err.message, { bad: true });
              });
            });
          }));
        }
        links.appendChild(row);
      });

      var actions = document.createElement('div');
      actions.className = 'poll-actions';
      actions.appendChild(button('看结果', 'btn-quiet', function () {
        window.open(poll.links.public, '_blank', 'noopener');
      }));

      actions.appendChild(button('投票人 ' + (poll.invite + poll.guest), 'btn-quiet', function () {
        openPlayers(poll, function (next) {
          meta.textContent = '受邀 ' + next.invite + ' 人 · 普通 ' + next.guest + ' 人 · 已交 ' + next.submitted + ' 票';
        });
      }));

      actions.appendChild(button('重投这一天', 'btn-danger', function () {
        askConfirm('清空 ' + poll.date + ' 的所有票，让大家重新投。链接不变。确定？', function () {
          call({ action: 'reset', date: poll.date, page: page }).then(function (data) {
            renderPolls(data);
            UI.toast(poll.date + ' 的票已清空');
          }).catch(function (err) {
            UI.toast(err.message, { bad: true });
          });
        });
      }));

      actions.appendChild(button('删除这一场', 'btn-danger', function () {
        askConfirm('删掉 ' + poll.date + ' 这一场？所有人的票和三条链接都会一起消失，没法恢复。', function () {
          call({ action: 'delete_poll', date: poll.date, page: page }).then(function (data) {
            renderPolls(data);
            UI.toast(poll.date + ' 已删除');
          }).catch(function (err) {
            UI.toast(err.message, { bad: true });
          });
        });
      }));

      box.appendChild(top);
      box.appendChild(meta);
      box.appendChild(links);
      box.appendChild(actions);
      els.polls.appendChild(box);
    });

    // 只有一页时不显示翻页条
    var pages = data.pages || 1;
    els.pager.hidden = pages <= 1;
    els.pageInfo.textContent = '第 ' + page + ' / ' + pages + ' 页';
    els.prevPage.disabled = page <= 1;
    els.nextPage.disabled = page >= pages;
  }

  els.prevPage.addEventListener('click', function () {
    if (page > 1) loadPage(page - 1);
  });
  els.nextPage.addEventListener('click', function () {
    loadPage(page + 1);
  });

  els.loginForm.addEventListener('submit', function (event) {
    event.preventDefault();

    var key = els.key.value.trim();
    if (!key) {
      UI.toast('口令不能为空。', { bad: true });
      els.key.focus();
      return;
    }

    els.loginBtn.disabled = true;
    call({ action: 'login', key: key }).then(function (data) {
      els.key.value = '';
      showPanel(data);
    }).catch(function (err) {
      UI.toast(err.message, { bad: true });
      els.key.focus();
    }).then(function () {
      els.loginBtn.disabled = false;
    });
  });

  els.createForm.addEventListener('submit', function (event) {
    event.preventDefault();

    var date = els.newDate.value;
    if (!date) {
      UI.toast('先选个日期。', { bad: true });
      return;
    }

    els.createBtn.disabled = true;
    // 建完直接跳到它所在的那一页
    call({ action: 'create', date: date }).then(function (data) {
      renderPolls(data);
      els.polls.scrollIntoView({ behavior: 'smooth', block: 'start' });
      UI.toast(date + ' 的投票已生成');
    }).catch(function (err) {
      UI.toast(err.message, { bad: true });
    }).then(function () {
      els.createBtn.disabled = false;
    });
  });

  els.logout.addEventListener('click', function () {
    call({ action: 'logout' }).then(function () {
      showLogin();
      UI.toast('已退出');
    }, showLogin);
  });

  // 页面是按登录态渲染的：登录过才去拉列表，没登录就等用户输口令
  if (<?php echo $loggedIn ? 'true' : 'false'; ?>) {
    call({ action: 'list', page: 1 }).then(showPanel).catch(showLogin);
  }
})();
</script>
</body>
</html>
