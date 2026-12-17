/* ============================================================
   投票页：领票 → 划掉 → 心头好 → 抽签 → 时间 → 结果
   按场次类型和票种生成步骤，公开或关闭的场次只展示结果。
   分数在服务端算，页面上只有总分和每个人给了多少。
   ============================================================ */
(function () {
  'use strict';

  var $ = UI.$, el = UI.el, clear = UI.clear;

  var S = {
    data: null,
    games: {},
    gamesList: [],
    view: 'boot',
    excluded: [],
    favorites: [],
    drawn: [],
    free: [],
    prices: {},
    timeScope: 'evening',
    dirty: false,
    busy: false,
    spinning: false,
    pollTimer: 0,
    rowNodes: {},
    leaderKey: '',
    ballotSig: ''
  };

  var els = {};

  document.addEventListener('DOMContentLoaded', init);

  function init() {
    els.brandWord = $('#brandWord');
    els.seatCount = $('#seatCount');
    els.seatSubmitted = $('#seatSubmitted');
    els.userPill = $('#userPill');
    els.userName = $('#userName');
    els.renameDialog = $('#renameDialog');
    els.renameForm = $('#renameForm');
    els.renameInput = $('#renameInput');
    els.renameCancel = $('#renameCancel');
    els.renameSubmit = $('#renameSubmit');

    els.joinForm = $('#joinForm');
    els.joinName = $('#joinName');
    els.joinBtn = $('#joinBtn');
    els.joinLede = $('#joinLede');

    els.grid = $('#gameGrid');
    els.favGrid = $('#favGrid');
    els.favTitle = $('#favTitle');

    els.drawStage = $('#drawStage');
    els.drawWall = $('#drawWall');
    els.drawCards = $('#drawCards');
    els.drawFlash = $('#drawFlash');
    els.drawAnnounce = $('#drawAnnounce');
    els.drawProgress = $('#drawProgress');

    els.slotGrid = $('#slotGrid');
    els.slotScope = $('#slotScope');
    els.slotScopeNote = $('#slotScopeNote');

    els.winnerCard = $('#winnerCard');
    els.winnerArt = $('#winnerArt');
    els.winnerLabel = $('#winnerLabel');
    els.winnerName = $('#winnerName');
    els.winnerScore = $('#winnerScore');
    els.winnerScoreBox = $('#winnerScoreBox');
    els.winnerMeta = $('#winnerMeta');
    els.rows = $('#rows');
    els.boardEmpty = $('#boardEmpty');
    els.boardNote = $('#boardNote');
    els.timeTable = $('#timeTable');
    els.timeScope = $('#timeScope');
    els.timeScopeNote = $('#timeScopeNote');
    els.timeLegend = $('#timeLegend');
    els.timeEmpty = $('#timeEmpty');
    els.timeNote = $('#timeNote');
    els.timeSummary = $('#timeSummary');
    els.ballots = $('#ballots');
    els.ballotNote = $('#ballotNote');
    els.ballotEmpty = $('#ballotEmpty');

    els.dock = $('#dock');
    els.dockNote = $('#dockNote');
    els.dockBtn = $('#dockBtn');
    els.dockLabel = $('#dockLabel');
    els.dockAlt = $('#dockAlt');
    els.dockBack = $('#dockBack');

    bindJoin();
    bindExclude();
    bindFavorite();
    bindTime();
    bindScope();
    bindRename();
    load();
  }

  /* ---------------- 载入 ---------------- */

  function load() {
    API.state().then(function (data) {
      applyState(data);
      if (canVote() && data.me) restoreDraft();
      renderBrand();
      renderTopbar();
      go(decideView(), true);
      if (canVote() && data.round.type !== 'time') refreshPrices();
    }).catch(showBootError);
  }

  function canVote() {
    if (!S.data || S.data.round.status !== 'open') return false;
    if (isInvited() && S.data.round.kind !== 'invite') return false;
    var kind = S.data.me ? S.data.me.kind : S.data.round.kind;
    return kind === 'invite' || (kind === 'guest' && S.data.round.type !== 'time');
  }

  function handleClosed(err) {
    if (err.code !== 'POLL_CLOSED') return false;
    S.data = Object.assign({}, S.data, { round: Object.assign({}, S.data.round, { status: 'closed' }) });
    renderTopbar();
    go('done');
    UI.toast('投票已关闭，本次修改未保存。', { bad: true });
    poll();
    return true;
  }

  function decideView() {
    if (location.hash === '#result' || location.hash === '#attendance') return 'done';
    if (!S.data.me && S.data.round.status === 'open') return 'join';
    if (!canVote()) return 'done';
    var me = S.data.me;
    if (!me) return 'join';
    if (isGuest()) return me.submitted ? 'done' : 'favorite';

    var step = API.progress();
    if (S.data.round.type === 'time') return me.submitted && step !== 'time' ? 'done' : 'time';
    if (step === 'exclude' || step === 'favorite') return step;
    if (step === 'draw' && me.favorites.length) return step;
    if (!me.submitted) return 'exclude';
    return step === 'time' && S.data.round.type === 'both' ? 'time' : 'done';
  }

  // 草稿只在首次载入时恢复，不覆盖保存成功后的服务端状态。
  function draftKey() {
    return API.scope('dicevote_draft');
  }

  function saveDraft() {
    if (!S.data || !S.data.me) return;
    try {
      localStorage.setItem(draftKey(), JSON.stringify({
        seat: S.data.me.seat,
        step: S.view,
        free: S.free,
        excluded: S.excluded,
        favorites: S.favorites
      }));
    } catch (e) { console.warn('无法保存投票草稿', e); }
  }

  function restoreDraft() {
    var draft;
    try { draft = JSON.parse(localStorage.getItem(draftKey())); }
    catch (e) { console.warn('无法读取投票草稿', e); return; }
    if (!draft || draft.seat !== S.data.me.seat || draft.step !== decideView()) return;
    if (draft.step === 'time' && Array.isArray(draft.free)) {
      S.free = S.data.time.times.filter(function (t) { return draft.free.indexOf(t) !== -1; });
      S.dirty = true;
    } else if (draft.step === 'exclude' || draft.step === 'favorite') {
      if (Array.isArray(draft.excluded)) S.excluded = draft.excluded.filter(function (id) { return S.games[id]; });
      if (Array.isArray(draft.favorites)) S.favorites = draft.favorites.filter(function (id) { return S.games[id]; });
    }
  }

  function clearDraft() {
    try { localStorage.removeItem(draftKey()); } catch (e) { console.warn('无法清除投票草稿', e); }
  }

  function applyState(data) {
    API.identify(data.account);
    S.data = data;
    S.games = {};
    data.games.forEach(function (game) { S.games[game.id] = game; });
    S.gamesList = data.games;

    if (data.me) {
      S.excluded = data.me.excluded.slice();
      S.favorites = data.me.favorites.slice();
      S.drawn = data.me.drawn.slice();
      S.free = data.me.free.slice();
      S.dirty = false;
    }
    if (data.prices) S.prices = data.prices;
  }

  function renderBrand() {
    var title = S.data.config.title;
    document.title = title;
    els.brandWord.textContent = title;
  }

  /** 领票页的一句话上下文：几个人已经交了、点完会怎样 */
  function renderJoinLede() {
    var round = S.data.round;
    var parts = [];
    if (round.submitted) parts.push('已有 ' + round.submitted + ' 票');


    if (round.type === 'time') {
      parts.push(round.kind === 'invite' ? '至少选一个有空的时段' : '仅核心成员可以填写时间');
    } else if (round.kind === 'invite' && round.type === 'game') {
      parts.push('领完票要挑心头好、抽签');
    } else if (round.kind === 'invite') {
      parts.push('领完票要挑心头好、抽签、再填时间');
    } else if (round.kind === 'guest') {
      parts.push('挑三个想看的就行');
    }

    els.joinLede.textContent = parts.join('，') + '。';
  }

  /* ---------------- 进度条 ---------------- */
  var RAILS = {
    invite: [
      ['exclude', '划掉'],
      ['favorite', '心头好'],
      ['draw', '抽签'],
      ['time', '时间'],
      ['done', '结果']
    ],
    guest: [
      ['favorite', '挑想看'],
      ['done', '结果']
    ]
  };

  function stepsForPoll() {
    if (isGuest()) return RAILS.guest;
    var type = S.data.round.type;
    return RAILS.invite.filter(function (step) {
      if (type === 'time') return step[0] === 'time' || step[0] === 'done';
      return type !== 'game' || step[0] !== 'time';
    });
  }

  function renderRail(active) {
    var steps = stepsForPoll();
    var here = -1;
    steps.forEach(function (step, index) { if (step[0] === active) here = index; });

    UI.$$('.rail[data-rail]').forEach(function (rail) {
      clear(rail);
      steps.forEach(function (step, index) {
        var li = el('li', { class: 'rail-step' });
        if (here !== -1 && index < here) li.dataset.state = 'done';
        else if (index === here) li.dataset.state = 'active';
        li.appendChild(el('b', { text: ('0' + (index + 1)).slice(-2) }));
        li.appendChild(document.createTextNode(step[1]));
        rail.appendChild(li);
      });
    });
  }

  function go(view, first) {
    var previousView = S.view;
    if (!canVote() && view !== 'join') view = 'done';
    else if (S.data.me) API.setProgress(view);
    if (view === 'time' && S.free.some(function (key) { return key < '18:00'; })) S.timeScope = 'all';
    if (!first && S.view === view) {
      renderView();
      return;
    }
    var next = $('.view[data-view="' + view + '"]');
    if (!next) return;

    UI.$$('.view').forEach(function (node) {
      if (node !== next) node.hidden = true;
    });
    next.hidden = false;
    S.view = view;
    document.body.dataset.view = view;

    renderView();
    var steps = stepsForPoll();
    var previousIndex = steps.findIndex(function (step) { return step[0] === previousView; });
    var nextIndex = steps.findIndex(function (step) { return step[0] === view; });
    next.dataset.direction = previousIndex >= 0 && nextIndex >= 0 && nextIndex < previousIndex ? 'back' : 'next';
    UI.replay(next, 'view-enter');
    window.scrollTo({ top: 0, behavior: 'auto' });
    schedulePoll();
  }

  function renderView() {
    if (S.view === 'join') { renderJoin(); setDock(null); }
    else if (S.view === 'exclude') { renderRail('exclude'); renderExclude(true); setDock(dockExclude()); }
    else if (S.view === 'favorite') { renderRail('favorite'); renderFavorite(); setDock(dockFavorite()); }
    else if (S.view === 'draw') { renderRail('draw'); renderDraw(); setDock(dockDraw()); }
    else if (S.view === 'time') { renderRail('time'); renderTime(); setDock(dockTime()); }
    else if (S.view === 'done') {
      renderRail('done');
      renderDone();
      setDock(isInvited() ? dockDone() : null);
    }
  }

  /* ---------------- 底栏 ---------------- */

  function isInvited() {
    return !!(S.data.me && S.data.me.kind === 'invite');
  }

  function isGuest() {
    return !!(S.data.me && S.data.me.kind === 'guest');
  }

  function setDock(cfg) {
    if (!cfg || !canVote()) {
      els.dock.hidden = true;
      // 没有底栏时页面底部不用留那一截，否则领票页会空出一大片
      document.body.dataset.dock = '0';
      return;
    }
    els.dock.hidden = false;
    document.body.dataset.dock = '1';

    var steps = stepsForPoll();
    var index = steps.findIndex(function (step) { return step[0] === S.view; });
    var prev = isInvited() && index > 0 && !(S.view === 'done' && S.data.round.type === 'time')
      ? steps[index - 1][0] : null;
    els.dockBack.disabled = S.busy || S.spinning;
    els.dockAlt.disabled = S.busy || S.spinning;
    els.dockBack.hidden = !prev;
    els.dockBack.onclick = prev ? function () { go(prev); } : null;

    clear(els.dockNote);
    if (cfg.note) els.dockNote.appendChild(cfg.note);
    els.dockLabel.textContent = cfg.label || '继续';
    els.dockBtn.disabled = !!cfg.disabled || S.busy;
    els.dockBtn.onclick = cfg.action || null;

    if (cfg.alt) {
      els.dockAlt.hidden = false;
      els.dockAlt.textContent = cfg.alt.label;
      els.dockAlt.onclick = cfg.alt.action;
    } else {
      els.dockAlt.hidden = true;
      els.dockAlt.onclick = null;
    }
  }

  /** 按当前这一步重新算一遍底栏，异步操作结束后调用，免得按钮一直是灰的 */
  function refreshDock() {
    if (!S.data) return;
    if (S.view === 'exclude') setDock(dockExclude());
    else if (S.view === 'favorite') setDock(dockFavorite());
    else if (S.view === 'draw') setDock(dockDraw());
    else if (S.view === 'time') setDock(dockTime());
    else if (S.view === 'done') setDock(isInvited() ? dockDone() : null);
    else setDock(null);
  }

  function renderTopbar() {
    var round = S.data.round;
    UI.countUp(els.seatSubmitted, round.submitted, 300);
    els.seatCount.title = '核心成员 ' + round.invite + ' 人，普通 ' + round.guest + ' 人';

    var writable = canVote();
    $('#returnJoin').hidden = !!S.data.me || round.status !== 'open';
    document.body.dataset.public = writable ? '0' : '1';
    var note = $('#readOnlyNote');
    note.hidden = writable;
    note.textContent = round.status === 'closed' ? '投票已关闭，仅可查看结果。' : '围观中，仅可查看结果。';
    if (!writable && els.renameDialog.open) els.renameDialog.close();
    var me = writable && S.data.me;
    els.userPill.hidden = !me;
    els.seatCount.hidden = !!me;
    if (me) els.userName.textContent = me.name;
  }

  /* ---------------- 领票 ---------------- */

  function bindJoin() {
    $('#registerMember').onclick = function () { window.DiceMembers.open('register'); };
    $('#switchMember').onclick = function () { window.DiceMembers.open('login'); };
    $('#seeResult').onclick = function () { go('done'); };
    $('#returnJoin').onclick = function () {
      history.replaceState(null, '', location.pathname);
      go('join');
    };
    els.joinForm.addEventListener('submit', function (event) {
      event.preventDefault();
      if (!canVote() || els.joinBtn.disabled) return;
      var name = els.joinName.value.trim();
      if (!name.length || name.length > 12) {
        els.joinName.setAttribute('aria-invalid', 'true');
        UI.toast('名字写 1 到 12 个字。', { bad: true });
        els.joinName.focus();
        return;
      }

      els.joinName.removeAttribute('aria-invalid');
      els.joinBtn.disabled = true;
      els.joinBtn.textContent = '发票中…';

      API.join(name).then(function (data) {
        applyState(data);
        renderTopbar();
        UI.burst($('.brand-mark'), 14);
        go(decideView());
      }).catch(function (err) {
        if (handleClosed(err)) return;
        UI.toast(err.message || '没拿到票，再试一次。', { bad: true });
      }).then(function () {
        els.joinBtn.disabled = false;
        els.joinBtn.textContent = '开始填写';
      });
    });
  }

  function renderJoin() {
    var account = S.data.account;
    var core = S.data.round.kind === 'invite';
    var onlyTime = S.data.round.type === 'time';
    els.joinForm.hidden = !canVote();
    els.joinName.value = account ? account.last_name || account.name : '';
    els.joinBtn.textContent = '开始填写';
    $('#accountHeading').textContent = account ? account.name + (core ? ' · 核心成员' : ' · 普通成员') : '选择你的身份';
    $('#switchMember').hidden = !account;
    $('#switchMember').textContent = '切换账号';
    $('#registerMember').hidden = !!account;
    $('#nicknameLabel').textContent = account && account.last_name ? '本场昵称 · 上次用的是「' + account.last_name + '」' : '本场昵称';
    $('#accountHint').textContent = account ? (onlyTime && !core ? '普通成员可以查看结果。' : '昵称仅用于本场，不会改变账号名或历史记录。') :
      (onlyTime ? '选择核心成员并验证 PIN，或直接查看结果。' : '选择核心成员并验证 PIN，或直接填写昵称以普通身份参与。');
    var list = $('#coreOptions');
    clear(list);
    if (!account) (S.data.cores || []).forEach(function (person) {
      var b = el('button', {type:'button', 'class':'poll-person', text:person.name});
      b.onclick = function () { window.DiceMembers.open('choose',person.code); };
      list.appendChild(b);
    });
    renderJoinLede();
  }

  /* ---------------- 01 划掉 ---------------- */

  function bindExclude() {
    els.grid.addEventListener('click', function (event) {
      var card = event.target.closest('.gcard');
      if (card) toggleGame(parseInt(card.dataset.id, 10));
    });

  }

  /** 卡片底部那行评分：只作参考，不进任何计分 */
  function buildRating(game) {
    var rating = game.rating;
    if (!rating) return null;

    var row = el('span', { class: 'gcard-rating' });
    if (rating.heybox) {
      row.appendChild(el('span', { class: 'rt' }, [
        el('i', { text: '小黑盒' }),
        el('b', { text: rating.heybox.toFixed(1) })
      ]));
    }
    if (rating.steam) {
      row.appendChild(el('span', { class: 'rt' }, [
        el('i', { text: 'Steam' }),
        el('b', { text: rating.steam + '%' })
      ]));
    }
    if (rating.ign) {
      row.appendChild(el('span', { class: 'rt' }, [
        el('i', { text: 'IGN' }),
        el('b', { text: String(rating.ign) })
      ]));
    }
    return row.childElementCount ? row : null;
  }

  /**
   * 奖项是荣誉不是分数，单独一行小字，挂在评分下面。
   * 一个游戏可能同时有多个奖（TGA 和金摇杆各算一个），按年份从新到旧排。
   * 每条都带年份，否则「最佳多人」这种看不出是哪一届。
   */
  var AWARD_BODY = { tga: 'TGA', joystick: '金摇杆' };

  function buildAwards(game) {
    if (!game.awards || !game.awards.length) return null;

    var sorted = game.awards.slice().sort(function (a, b) { return b.year - a.year; });
    var box = el('span', { class: 'gcard-awards' });

    sorted.forEach(function (award) {
      var body = AWARD_BODY[award.body] || award.body;
      box.appendChild(el('span', {
        class: 'gcard-award' + (award.won ? ' is-won' : ''),
        title: award.full || ''
      }, [
        el('i', { text: body }),
        el('b', { text: String(award.year) }),
        el('em', { text: award.short })
      ]));
    });

    return box;
  }

  function buildCards() {
    clear(els.grid);

    S.gamesList.forEach(function (game, index) {
      var media = el('span', { class: 'gcard-media' });
      if (game.art.length) {
        media.appendChild(el('img', { class: 'gshot a', src: game.art[0], alt: '', loading: 'lazy', decoding: 'async' }));
        if (game.art[1]) {
          media.classList.add('has-alt');
          media.appendChild(el('img', { class: 'gshot b', src: game.art[1], alt: '', loading: 'lazy', decoding: 'async' }));
        }
      } else {
        media.appendChild(el('span', { class: 'gcard-fallback' }, [
          el('b', { text: (game.en || game.zh).split(' ')[0].toUpperCase() })
        ]));
      }
      media.appendChild(el('span', { class: 'gcard-veil' }));
      media.appendChild(el('span', { class: 'gcard-dim', text: game.dim }));
      if (game.appid) {
        media.appendChild(el('span', { class: 'gcard-price', 'data-appid': game.appid, hidden: true }));
      }

      var tags = el('span', { class: 'gcard-tags' });
      game.genre.forEach(function (tag) {
        tags.appendChild(el('span', { class: 'chip', text: tag }));
      });
      if (game.lang && game.lang !== '中文') {
        tags.appendChild(el('span', { class: 'chip chip-lang', text: game.lang }));
      }

      var body = [
        el('b', { class: 'gcard-name', text: game.zh }),
        el('i', { class: 'gcard-en', text: game.en }),
        tags
      ];
      var rating = buildRating(game);
      var awards = buildAwards(game);
      if (awards && !rating) rating = el('span', { class: 'gcard-rating' });
      if (awards) rating.appendChild(awards);
      if (rating) body.push(rating);

      var card = el('button', {
        class: 'gcard',
        type: 'button',
        'data-id': game.id,
        'aria-pressed': 'false',
        // --i 是入场错峰
        style: '--i:' + Math.min(index * 22, 220) + 'ms'
      }, [
        media,
        el('span', { class: 'gcard-body' }, body),
        // 盖整张卡，不是只盖截图
        el('span', { class: 'gcard-kill' }, [el('span', { text: '已排除' })])
      ]);

      els.grid.appendChild(el('div', { class: 'gcard-wrap' }, [card]));
    });
  }

  function syncCards() {
    var max = S.data.config.maxExclude;
    UI.$$('.gcard', els.grid).forEach(function (card) {
      var id = parseInt(card.dataset.id, 10);
      var on = S.excluded.indexOf(id) !== -1;
      var locked = !on && S.excluded.length >= max;
      card.setAttribute('aria-pressed', on ? 'true' : 'false');
      card.setAttribute('aria-disabled', locked ? 'true' : 'false');
      card.classList.toggle('is-locked', locked);
    });
  }

  function renderExclude() {
    if (!els.grid.children.length) buildCards();
    syncCards();
    applyPrices();
  }

  /**
   * 划掉那一下的动效：刀光扫过 → 整张纸被打歪 → 冲击环扩出去 → 戳落下来。
   *
   * 全部用 WAAPI 播，播完自己 cancel：不用类名 + fill:both，否则动画移除的瞬间
   * 元素会掉回 :hover 的 transform，卡片往上跳 5px，看着就像闪了一下。
   * 震动加在 .gcard-wrap 上而不是 .gcard：外层没有 hover 位移，取消时无跳变。
   */
  function slashCard(node) {
    if (!node || UI.reduced()) return;

    var kill = node.querySelector('.gcard-kill');
    var wrap = node.closest('.gcard-wrap') || node;

    // 1 刀光：主刀 + 一道更细更快的回声刀，看着像连划两下
    if (kill) {
      [[0, 170, 2, -18, 1], [90, 60, 1, 12, .55]].forEach(function (spec) {
        var slash = el('span', { class: 'gcard-slash', 'aria-hidden': 'true' });
        slash.style.width = spec[1] + '%';
        slash.style.height = spec[2] + 'px';
        slash.style.opacity = '0';
        kill.appendChild(slash);
        var blade = slash.animate([
          { transform: 'translate(-72%, -50%) rotate(' + spec[3] + 'deg)', opacity: 0 },
          { transform: 'translate(-30%, -50%) rotate(' + spec[3] + 'deg)', opacity: spec[4], offset: .3 },
          { transform: 'translate(35%, -50%) rotate(' + spec[3] + 'deg)', opacity: spec[4], offset: .72 },
          { transform: 'translate(85%, -50%) rotate(' + spec[3] + 'deg)', opacity: 0 }
        ], { duration: 430, delay: spec[0], easing: 'cubic-bezier(.25,.9,.2,1)' });
        blade.finished.then(function () { slash.remove(); }).catch(function () { slash.remove(); });
      });

      // 2 冲击环
      var ring = el('span', { class: 'gcard-ring', 'aria-hidden': 'true' });
      kill.appendChild(ring);
      var wave = ring.animate([
        { transform: 'scale(.62)', opacity: .85 },
        { transform: 'scale(1.06)', opacity: .35, offset: .55 },
        { transform: 'scale(1.16)', opacity: 0 }
      ], { duration: 560, delay: 120, easing: 'cubic-bezier(.2,.8,.2,1)' });
      wave.finished.then(function () { ring.remove(); }).catch(function () { ring.remove(); });

      // 3 戳砸下来，落定时抖一下
      var stamp = kill.querySelector('span');
      if (stamp) {
        var drop = stamp.animate([
          { transform: 'scale(2.2) rotate(-16deg)', opacity: 0 },
          { transform: 'scale(.94) rotate(-6deg)', opacity: 1, offset: .55 },
          { transform: 'scale(1.06) rotate(-8deg)', offset: .76 },
          { transform: 'scale(1) rotate(-7deg)', opacity: 1 }
        ], { duration: 460, delay: 150, easing: 'cubic-bezier(.2,1.3,.35,1)', fill: 'both' });
        // 播完交回 CSS 的静止状态，两者数值一样，不会跳
        drop.finished.then(function () { drop.cancel(); }).catch(function () { drop.cancel(); });
      }
    }

    // 4 纸片被打歪
    var shake = wrap.animate([
      { transform: 'none' },
      { transform: 'translate(-5px, 1px) rotate(-.8deg)', offset: .18 },
      { transform: 'translate(5px, -1px) rotate(.7deg)', offset: .44 },
      { transform: 'translate(-2px, 0) rotate(-.25deg)', offset: .72 },
      { transform: 'none' }
    ], { duration: 360, delay: 40, easing: 'ease-out' });
    shake.finished.then(function () { shake.cancel(); }).catch(function () { shake.cancel(); });

    UI.burst(node, 26);
  }

  function toggleGame(id) {
    if (S.busy || !canVote()) return;
    var max = S.data.config.maxExclude;
    var index = S.excluded.indexOf(id);

    if (index !== -1) {
      S.excluded.splice(index, 1);
      UI.vibrate(6);
    } else {
      if (S.excluded.length >= max) {
        UI.toast('最多划 ' + max + ' 个。', { bad: true });
        return;
      }
      S.excluded.push(id);
      // 划掉的游戏不能再当心头好
      S.favorites = S.favorites.filter(function (f) { return f !== id; });
      UI.vibrate(16);
      slashCard(els.grid.querySelector('.gcard[data-id="' + id + '"]'));
    }

    syncCards();
    saveDraft();
    setDock(dockExclude());
  }

  function dockExclude() {
    var count = S.excluded.length;
    return {
      note: count ? el('span', {}, ['已划掉 ', el('b', { text: count }), ' 个']) : null,
      label: '下一步：心头好',
      disabled: S.data.config.gamesCount - count < S.data.config.pool,
      action: commitSetup
    };
  }

  function commitSetup() {
    if (!canVote() || S.busy) return;
    S.busy = true;
    refreshDock();
    els.dockLabel.textContent = '保存中…';

    API.setup(S.excluded.slice(), S.favorites.slice()).then(function (data) {
      applyState(data);
      clearDraft();
      go('favorite');
    }).catch(function (err) {
      if (handleClosed(err)) return;
      UI.toast(err.message || '没存上，再试一次。', { bad: true });
    }).then(function () {
      S.busy = false;
      refreshDock();
    });
  }

  /* ---------------- 02 心头好（普通用户：挑想看的） ---------------- */

  function bindFavorite() {
    els.favGrid.addEventListener('click', function (event) {
      var tile = event.target.closest('.fav-tile');
      if (tile) toggleFavorite(parseInt(tile.dataset.id, 10), tile);
    });
  }

  function toggleFavorite(id, tile) {
    if (S.busy || !canVote()) return;
    var max = S.data.config.favoritesMax;
    var index = S.favorites.indexOf(id);

    if (index === -1) {
      if (S.favorites.length >= max) {
        UI.toast('最多选 ' + max + ' 个。', { bad: true });
        return;
      }
      S.favorites.push(id);
      UI.replay(tile.querySelector('.fav-check'), 'picked');
      UI.vibrate(8);
    } else {
      S.favorites.splice(index, 1);
      UI.vibrate(6);
    }

    syncFavorite();
    saveDraft();
    setDock(dockFavorite());
  }

  function renderFavorite() {
    clear(els.favGrid);
    els.favTitle.textContent = isGuest() ? '想看哪几个' : '挑心头好';

    // 受邀的人从剩下的里挑，普通用户全都能挑
    var pool = isGuest()
      ? S.gamesList
      : S.gamesList.filter(function (game) { return S.excluded.indexOf(game.id) === -1; });

    pool.forEach(function (game, index) {
      els.favGrid.appendChild(el('button', {
        class: 'fav-tile',
        type: 'button',
        'data-id': game.id,
        'aria-pressed': 'false',
        style: '--i:' + Math.min(index * 24, 240) + 'ms'
      }, [
        el('span', { class: 'fav-art' }, [
          game.art.length
            ? el('img', { src: game.art[0], alt: '', loading: 'lazy', decoding: 'async' })
            : el('span', { class: 'fav-fallback', text: (game.en || game.zh).split(' ')[0].toUpperCase() }),
          el('span', { class: 'fav-check', 'aria-hidden': 'true', text: '♥' })
        ]),
        el('span', { class: 'fav-name', text: game.zh })
      ]));
    });

    syncFavorite();
  }

  function syncFavorite() {
    UI.$$('.fav-tile', els.favGrid).forEach(function (tile) {
      var on = S.favorites.indexOf(parseInt(tile.dataset.id, 10)) !== -1;
      tile.setAttribute('aria-pressed', on ? 'true' : 'false');
    });
  }

  function dockFavorite() {
    var max = S.data.config.favoritesMax;
    var names = S.favorites.map(function (id) { return S.games[id].zh; });
    return {
      note: names.length
        ? el('span', {}, ['已选 ', el('b', { text: names.length }), '/' + max + '：' + names.join('、')])
        : el('span', { text: '最多选 ' + max + ' 个' }),
      label: isGuest() ? '交票' : '下一步：抽签',
      disabled: !names.length,
      action: leaveFavorite
    };
  }

  function leaveFavorite() {
    if (!S.favorites.length) return;
    if (!canVote() || S.busy) return;

    S.busy = true;
    refreshDock();
    els.dockLabel.textContent = '保存中…';

    var guest = isGuest();
    var request = guest ? API.favorites(S.favorites) : API.setup(S.excluded, S.favorites);

    request.then(function (data) {
      applyState(data);
      renderTopbar();
      clearDraft();
      if (guest) {
        go('done');
        return;
      }
      go('draw');
      // 划掉的东西没变时服务端会保住已经抽好的签，这时不用重抽
      if (S.drawn.length !== S.data.config.pool) startDraw();
    }).catch(function (err) {
      if (handleClosed(err)) return;
      UI.toast(err.message || '没存上，再试一次。', { bad: true });
    }).then(function () {
      S.busy = false;
      refreshDock();
    });
  }

  /* ---------------- 03 抽签 ---------------- */

  function drawCardFace(game, index) {
    var front = el('div', { class: 'dc-face dc-front' });
    if (game.art.length) {
      front.appendChild(el('img', { class: 'dc-art', src: game.art[0], alt: '' }));
    } else {
      front.appendChild(el('span', { class: 'dc-art dc-art-fallback' }, [
        el('b', { text: (game.en || game.zh).split(' ')[0].toUpperCase() })
      ]));
    }
    front.appendChild(el('span', { class: 'dc-veil' }));
    front.appendChild(el('span', { class: 'dc-rank', text: '第 ' + (index + 1) + ' 名' }));
    front.appendChild(el('span', { class: 'dc-name', text: game.zh }));
    front.appendChild(el('span', { class: 'dc-en', text: game.en }));
    if (S.favorites.indexOf(game.id) !== -1) {
      front.appendChild(el('span', { class: 'dc-fav', text: '♥ 心头好' }));
    }
    return front;
  }

  function cardBack(rank) {
    return el('div', { class: 'draw-slot', 'data-rank': rank }, [
      el('figure', { class: 'draw-card', 'data-rank': rank }, [
        el('div', { class: 'dc-inner' }, [
          el('div', { class: 'dc-face dc-back' }, [el('span', { text: '?' })])
        ])
      ])
    ]);
  }

  function buildDrawCards(revealed) {
    clear(els.drawCards);
    S.drawn.forEach(function (gameId, index) {
      var slot = cardBack(index + 1);
      slot.querySelector('.dc-inner').appendChild(drawCardFace(S.games[gameId], index));
      if (revealed) slot.dataset.open = '1';
      els.drawCards.appendChild(slot);
    });
  }

  function renderDraw() {
    els.drawWall.hidden = true;
    els.drawWall.dataset.fade = '0';
    clear(els.drawWall);
    els.drawCards.hidden = false;
    els.drawProgress.textContent = '';

    if (S.drawn.length === S.data.config.pool) {
      buildDrawCards(true);
    } else {
      clear(els.drawCards);
      for (var i = 1; i <= S.data.config.pool; i++) {
        els.drawCards.appendChild(cardBack(i));
      }
    }
  }

  function dockDraw() {
    if (S.spinning) {
      return { note: '', label: '抽签中…', disabled: true, action: null };
    }
    if (!S.drawn.length) {
      return { note: '', label: '开始抽签', action: function () { startDraw(false); } };
    }

    var redraws = Math.max(0, S.data.me.draws - 1);
    return {
      note: redraws ? el('span', {}, ['已重抽 ', el('b', { text: redraws }), ' 次']) : null,
      label: S.data.round.type === 'game' ? '看结果' : '下一步：选时间',
      action: function () { go(S.data.round.type === 'game' ? 'done' : 'time'); },
      alt: { label: '重抽一次', action: function () { startDraw(true); } }
    };
  }

  function startDraw(again) {
    if (!canVote() || S.spinning) return;
    S.spinning = true;
    setDock(dockDraw());

    API.draw(again).then(function (data) {
      applyState(data);
      return playDrawSequence();
    }).then(function () {
      S.spinning = false;
      renderTopbar();
      // 抽完不再把抽到的名字念一遍：卡面自己写着，这里只留过程进度
      els.drawProgress.textContent = '';
      els.drawAnnounce.textContent = '';
      setDock(dockDraw());
    }).catch(function (err) {
      S.spinning = false;
      els.drawProgress.textContent = '';
      if (handleClosed(err)) return;
      UI.toast(err.message || '没抽成，再试一次。', { bad: true });
      renderDraw();
      setDock(dockDraw());
    });
  }

  function wait(ms) {
    return new Promise(function (resolve) { setTimeout(resolve, ms); });
  }

  /** 把候选游戏铺成一面墙 */
  function buildWall() {
    clear(els.drawWall);
    S.gamesList.forEach(function (game) {
      if (S.excluded.indexOf(game.id) !== -1) return;
      els.drawWall.appendChild(el('div', { class: 'wall-card', 'data-gid': game.id }, [
        game.art.length
          ? el('img', { src: game.art[0], alt: '', loading: 'lazy', decoding: 'async' })
          : el('span', { class: 'wall-fallback', text: (game.en || game.zh).split(' ')[0].toUpperCase() })
      ]));
    });
    return UI.$$('.wall-card', els.drawWall);
  }

  /** 高光在墙上越跳越慢，最后停在要抽的那张 */
  function rollTo(cards, gameId, rank) {
    return new Promise(function (resolve) {
      var target = null;
      cards.forEach(function (card) {
        if (card.dataset.gid === String(gameId)) target = card;
      });
      if (!target) { resolve(); return; }

      var steps = 6 + Math.floor(Math.random() * 3);
      var step = 0;

      function hop() {
        cards.forEach(function (card) { card.classList.remove('is-hot'); });

        if (step >= steps) {
          target.classList.add('is-hot', 'is-locked');
          target.dataset.rank = '第 ' + rank + ' 名';
          UI.burst(target, 20);
          UI.vibrate(12);
          setTimeout(resolve, 120);
          return;
        }

        var pick = cards[Math.floor(Math.random() * cards.length)];
        if (pick) pick.classList.add('is-hot');
        step++;
        setTimeout(hop, 22 + step * 7);
      }

      hop();
    });
  }

  /** 三张牌落到领奖台，依次翻开 */
  function playReveal() {
    return new Promise(function (resolve) {
      var slots = UI.$$('.draw-slot', els.drawCards).sort(function (a, b) {
        return Number(a.dataset.rank) - Number(b.dataset.rank);
      });
      if (!slots.length) { resolve(); return; }

      if (UI.reduced()) {
        slots.forEach(function (slot) { slot.dataset.open = '1'; });
        resolve();
        return;
      }

      slots.forEach(function (slot, index) {
        slot.querySelector('.draw-card').animate([
          { opacity: 0, transform: 'translateY(60px) scale(.7) rotate(' + (index - 1) * 6 + 'deg)' },
          { opacity: 1, transform: 'none' }
        ], { duration: 620, delay: index * 110, easing: 'cubic-bezier(.2,.9,.2,1)', fill: 'both' });
      });

      slots.forEach(function (slot, index) {
        setTimeout(function () {
          slot.dataset.open = '1';
          UI.vibrate(10);
          UI.burst(slot, 16);
        }, 720 + index * 260);
      });

      setTimeout(function () {
        els.drawFlash.dataset.fire = '0';
        void els.drawFlash.offsetWidth;
        els.drawFlash.dataset.fire = '1';
        UI.burst(els.drawStage, 56);
        UI.vibrate([12, 40, 12]);
        resolve();
      }, 720 + slots.length * 260 + 260);
    });
  }

  /** 完整抽签动画：墙上扫三次 → 收墙 → 三张牌翻开 */
  function playDrawSequence() {
    buildDrawCards(false);

    if (UI.reduced()) {
      return playReveal();
    }

    var cards = buildWall();
    if (!cards.length) {
      return playReveal();
    }

    els.drawWall.hidden = false;
    els.drawWall.dataset.fade = '0';
    els.drawCards.hidden = true;

    var chain = Promise.resolve();
    S.drawn.forEach(function (gameId, index) {
      chain = chain.then(function () {
        // 墙上滚的时候给一句进度，别让人对着暗屏等
        els.drawProgress.textContent = '正在抽第 ' + (index + 1) + ' 个…';
        return rollTo(cards, gameId, index + 1);
      });
    });

    return chain.then(function () {
      els.drawProgress.textContent = '抽完了';
      els.drawWall.dataset.fade = '1';
      return wait(280);
    }).then(function () {
      els.drawWall.hidden = true;
      els.drawWall.dataset.fade = '0';
      clear(els.drawWall);
      els.drawCards.hidden = false;
      return playReveal();
    });
  }

  /* ---------------- 04 时间 ---------------- */

  function bindTime() {
    var paint = null;
    var touch = null;
    var paintEndedAt = 0;

    function cellAt(x, y) {
      var node = document.elementFromPoint(x, y);
      return (node && node.closest) ? node.closest('.tt-cell[data-key]') : null;
    }

    function syncCell(cell) {
      var on = S.free.indexOf(cell.dataset.key) !== -1;
      cell.dataset.mine = on ? '1' : '0';
      cell.setAttribute('aria-pressed', on ? 'true' : 'false');
    }

    function setSlot(key, on) {
      if (S.busy || !canVote()) return false;
      var index = S.free.indexOf(key);
      if (on && index === -1) S.free.push(key);
      else if (!on && index !== -1) S.free.splice(index, 1);
      else return false;
      S.dirty = true;
      saveDraft();
      return true;
    }

    function paintCell(cell) {
      if (!cell || !paint) return;
      if (setSlot(cell.dataset.key, paint.on)) syncCell(cell);
    }

    function startPaint(cell) {
      paint = { on: S.free.indexOf(cell.dataset.key) === -1 };
      paintCell(cell);
    }

    function endPaint() {
      if (!paint) return;
      paintEndedAt = Date.now();
      paint = null;
      setDock(dockTime());
    }

    // 鼠标：按住拖过去，一路勾上
    els.slotGrid.addEventListener('mousedown', function (event) {
      var cell = event.target.closest('.tt-cell[data-key]');
      if (!cell) return;
      event.preventDefault();
      startPaint(cell);
    });
    document.addEventListener('mousemove', function (event) {
      if (paint) paintCell(cellAt(event.clientX, event.clientY));
    });
    document.addEventListener('mouseup', endPaint);

    // 触摸：按住四分之一秒再拖才是连续勾，之前是正常滚动
    els.slotGrid.addEventListener('touchstart', function (event) {
      if (event.touches.length !== 1) return;
      var cell = event.target.closest('.tt-cell[data-key]');
      if (!cell) return;
      var point = event.touches[0];
      touch = {
        x: point.clientX,
        y: point.clientY,
        timer: setTimeout(function () {
          startPaint(cell);
          UI.vibrate(10);
        }, 240)
      };
    }, { passive: true });

    els.slotGrid.addEventListener('touchmove', function (event) {
      if (paint) {
        event.preventDefault();
        var point = event.touches[0];
        paintCell(cellAt(point.clientX, point.clientY));
        return;
      }
      if (!touch) return;
      var move = event.touches[0];
      if (Math.abs(move.clientX - touch.x) > 10 || Math.abs(move.clientY - touch.y) > 10) {
        clearTimeout(touch.timer);
        touch = null;
      }
    }, { passive: false });

    function endTouch() {
      if (touch) {
        clearTimeout(touch.timer);
        touch = null;
      }
      endPaint();
    }
    document.addEventListener('touchend', endTouch);
    document.addEventListener('touchcancel', function () {
      if (touch) {
        clearTimeout(touch.timer);
        touch = null;
      }
      paint = null;
    });

    // 键盘回车、空格，以及单点
    els.slotGrid.addEventListener('click', function (event) {
      var cell = event.target.closest('.tt-cell[data-key]');
      if (!cell || Date.now() - paintEndedAt < 350) return;
      setSlot(cell.dataset.key, S.free.indexOf(cell.dataset.key) === -1);
      syncCell(cell);
      setDock(dockTime());
    });
  }

  /** 一段的开始到结束：19:00 → 19:00–19:30，23:30 → 23:30–24:00 */
  function slotRange(start) {
    var parts = start.split(':');
    var minutes = parseInt(parts[0], 10) * 60 + parseInt(parts[1], 10) + 30;
    var h = Math.floor(minutes / 60);
    var m = minutes % 60;
    var end = h >= 24 ? '24:00' : (h < 10 ? '0' : '') + h + ':' + (m < 10 ? '0' : '') + m;
    return start + '–' + end;
  }

  /** 画时间表：整页只有投票那一天的 48 个半小时格，interactive 时可点 */
  function buildTimeTable(target, interactive) {
    var time = S.data.time;
    clear(target);
    if (!time.times.length) return;

    var countByKey = {};
    var filled = time.filled;
    time.available.forEach(function (item) { countByKey[item.key] = item.count; });

    visibleTimes().forEach(function (t) {
      var label = slotRange(t);

      if (interactive) {
        var mine = S.free.indexOf(t) !== -1;
        target.appendChild(el('button', {
          class: 'tt-cell',
          type: 'button',
          'data-key': t,
          'data-mine': mine ? '1' : '0',
          'aria-pressed': mine ? 'true' : 'false',
          'aria-label': label,
          title: label,
          text: label
        }));
      } else {
        var count = countByKey[t] || 0;
        var state = filled === 0 ? 'empty' : (count >= filled ? 'full' : (count > 0 ? 'part' : 'none'));
        target.appendChild(el('span', {
          class: 'tt-cell',
          'data-state': state,
          'aria-label': label,
          title: label,
          text: label
        }));
      }
    });
  }

  /** 默认只看晚上（18:00 起），要的话再展开全天 */
  function visibleTimes() {
    var times = S.data.time.times;
    return S.timeScope === 'evening' ? times.slice(36) : times;
  }

  function syncScopeButtons() {
    var evening = S.timeScope === 'evening';
    [els.slotScope, els.timeScope].forEach(function (btn) {
      if (btn) btn.textContent = evening ? '显示全天' : '只看晚上';
    });
    [els.slotScopeNote, els.timeScopeNote].forEach(function (note) {
      if (note) note.textContent = evening ? '只看晚上 18:00 起' : '正在显示全天';
    });
  }

  function bindScope() {
    function toggle() {
      S.timeScope = S.timeScope === 'evening' ? 'all' : 'evening';
      syncScopeButtons();
      if (S.view === 'time') renderTime();
      else renderResultTime();
      UI.replay(S.view === 'time' ? els.slotGrid : els.timeTable, 'scope-in');
    }
    els.slotScope.addEventListener('click', toggle);
    if (els.timeScope) els.timeScope.addEventListener('click', toggle);
  }

  function renderTime() {
    window.DiceMeetup.recent();
    syncScopeButtons();
    buildTimeTable(els.slotGrid, true);
  }

  function dockTime() {
    return {
      note: el('span', {}, ['已选 ', el('b', { text: S.free.length }), ' 个时段']),
      label: '保存并看结果',
      disabled: !S.free.length && (S.data.round.type === 'time' || !S.dirty),
      action: saveFree,
      alt: S.data.round.type === 'time' ? null : {
        label: '先跳过',
        action: function () {
          go('done');
        }
      }
    };
  }

  function saveFree() {
    if (!S.free.length && S.data.round.type === 'time') return;
    if (!canVote() || S.busy) return;
    S.busy = true;
    refreshDock();
    els.dockLabel.textContent = '保存中…';

    API.saveFree(S.free.slice()).then(function (data) {
      applyState(data);
      clearDraft();
      renderTopbar();
      go('done');
    }).catch(function (err) {
      if (handleClosed(err)) return;
      UI.toast(err.message || '没存上，再试一次。', { bad: true });
    }).then(function () {
      S.busy = false;
      refreshDock();
    });
  }

  /* ---------------- 05 结果 ---------------- */

  function gameOf(id) {
    return S.games[id] || { id: id, zh: '未知游戏', en: '', genre: [], art: [] };
  }

  function renderDone() {
    if (S.data.round.type !== 'game') window.DiceMeetup.refresh();
    var result = S.data.result;

    if (S.data.round.type !== 'time') {
      renderHero(result);
      syncRows(result);
      renderBallots(result);
    }
    if (S.data.round.type !== 'game') renderResultTime();
  }

  /** 全员有空的连续时段，直接说成结论：「19:00–20:30」 */
  function fullRanges() {
    var time = S.data.time;
    var full = {};
    time.available.forEach(function (item) {
      if (item.count >= time.filled) full[item.key] = true;
    });

    var ranges = [];
    var start = -1;
    time.times.forEach(function (t, i) {
      var on = !!full[t];
      if (on && start === -1) start = i;
      var last = i === time.times.length - 1;
      if ((!on || last) && start !== -1) {
        var end = on && last ? i : i - 1;
        // 20:00 开的那格到 21:00 收，读成 20:00–21:00
        ranges.push(slotRange(time.times[start]).split('–')[0] + '–' + slotRange(time.times[end]).split('–')[1]);
        start = -1;
      }
    });
    return ranges;
  }

  /** 结果页的时间表：没人填就连格子都不画 */
  function renderResultTime() {
    var filled = S.data.time.filled;

    els.timeScope.parentNode.hidden = filled === 0;
    els.timeTable.hidden = filled === 0;
    els.timeLegend.hidden = filled === 0;
    els.timeEmpty.hidden = filled !== 0;
    els.timeNote.textContent = filled ? filled + ' 人填了时间' : '';
    syncScopeButtons();

    if (!filled) {
      els.timeSummary.hidden = true;
      return;
    }

    var ranges = fullRanges();
    els.timeSummary.hidden = false;
    els.timeSummary.textContent = ranges.length
      ? '全员有空：' + ranges.join('、')
      : '还没有全员都有空的时段。';

    buildTimeTable(els.timeTable, false);
  }

  function renderHero(result) {
    var rows = result.rows;
    var winners = result.winnerIds.map(gameOf);
    var tie = result.tie && winners.length > 1;
    var leaderKey = result.winnerIds.join(',');

    if (!rows.length) {
      els.winnerLabel.hidden = true;
      els.winnerName.textContent = '还没有人投票';
      els.winnerName.classList.remove('is-tie');
      els.winnerMeta.hidden = true;
      els.winnerScoreBox.hidden = true;
      els.winnerCard.dataset.lead = '0';
      S.leaderKey = '';
      return;
    }

    els.winnerLabel.hidden = false;
    els.winnerMeta.hidden = false;
    els.winnerScoreBox.hidden = false;
    els.winnerLabel.textContent = tie ? '并列第一' : '现在的第一';
    els.winnerName.textContent = winners.map(function (game) { return game.zh; }).join(' / ');
    els.winnerName.classList.toggle('is-tie', tie);
    els.winnerMeta.textContent = tie ? '' : winners.map(function (game) {
      return game.en + (game.genre.length ? ' · ' + game.genre.join(' · ') : '');
    }).join('   /   ');

    var art = winners[0].art[0];
    els.winnerArt.style.backgroundImage = art ? "url('" + art + "')" : 'none';
    UI.countUp(els.winnerScore, rows[0].total, 700);
    els.winnerCard.dataset.lead = '1';

    // 第一名换人了：晃一下、撒纸屑
    if (S.leaderKey && leaderKey !== S.leaderKey) {
      els.winnerName.classList.remove('swing');
      void els.winnerName.offsetWidth;
      els.winnerName.classList.add('swing');
      UI.burst(els.winnerCard, 26);
    }
    S.leaderKey = leaderKey;
  }

  function buildRow(row) {
    var game = gameOf(row.gameId);
    var node = el('li', { class: 'row', 'data-game': row.gameId }, [
      el('span', { class: 'row-rank', text: '' }),
      el('span', { class: 'row-name' }, [
        el('b', { text: '' }),
        el('i', { text: '' }),
        el('span', { class: 'row-parts' })
      ]),
      el('span', { class: 'row-votes' }),
      el('span', { class: 'row-total', text: '0' })
    ]);

    if (game.art[0]) {
      node.insertBefore(el('span', {
        class: 'row-bg',
        'aria-hidden': 'true',
        style: "background-image:url('" + game.art[0] + "')"
      }), node.firstChild);
    }
    return node;
  }

  /** 这一行的分是怎么来的：只写有数的项，加起来就是总分 */
  function partsText(parts) {
    if (!parts) return '';
    var bits = [];
    if (parts.favorites) bits.push('心头好 +' + trimNum(parts.favorites));
    if (parts.draws) bits.push('抽到 +' + trimNum(parts.draws));
    if (parts.guests) bits.push('普通 +' + trimNum(parts.guests));
    if (parts.rating) bits.push('口碑 +' + trimNum(parts.rating));
    if (parts.vetoes) bits.push('划掉 ' + trimNum(parts.vetoes));
    return bits.join(' · ');
  }

  function trimNum(value) {
    var n = Math.round(value * 10) / 10;
    return String(n);
  }

  /** 排名：已有的行原地改，位置变了才重排并做位移动画 */
  function syncRows(result) {
    var rows = result.rows;
    var seen = {};

    els.boardEmpty.hidden = rows.length > 0;
    els.boardNote.textContent = rows.length ? rows.length + ' 个游戏有分' : '';

    rows.forEach(function (row, index) {
      var key = String(row.gameId);
      seen[key] = true;

      var node = S.rowNodes[key];
      if (!node) {
        node = buildRow(row);
        S.rowNodes[key] = node;
        node.style.setProperty('--d', Math.min(index * 40, 200) + 'ms');
      }

      var game = gameOf(row.gameId);
      node.dataset.win = index === 0 ? '1' : '0';
      node.dataset.neg = row.total < 0 ? '1' : '0';
      node.querySelector('.row-rank').textContent = String(index + 1).padStart(2, '0');
      node.querySelector('.row-name b').textContent = game.zh;
      node.querySelector('.row-name i').textContent = game.en;
      node.querySelector('.row-total').textContent = String(row.total);
      node.querySelector('.row-parts').textContent = partsText(row.parts);

      var votes = node.querySelector('.row-votes');
      var sig = row.votes.map(function (v) { return v.seat + ':' + v.weight; }).join(',');
      if (votes.dataset.sig !== sig) {
        votes.dataset.sig = sig;
        clear(votes);
        row.votes.slice().sort(function (a, b) { return b.weight - a.weight; }).forEach(function (vote) {
          votes.appendChild(el('span', { class: 'vote-chip', 'data-kind': vote.kind }, [
            el('b', { text: vote.name }),
            (vote.weight > 0 ? '+' : '') + vote.weight
          ]));
        });
      }
    });

    Object.keys(S.rowNodes).forEach(function (key) {
      if (!seen[key]) {
        S.rowNodes[key].remove();
        delete S.rowNodes[key];
      }
    });

    var desired = rows.map(function (row) { return S.rowNodes[String(row.gameId)]; });
    var current = Array.prototype.slice.call(els.rows.children);
    if (desired.length === current.length && desired.every(function (node, i) { return node === current[i]; })) {
      return;
    }

    var before = {};
    current.forEach(function (node) { before[node.dataset.game] = node.getBoundingClientRect().top; });
    desired.forEach(function (node) { els.rows.appendChild(node); });

    if (UI.reduced()) return;
    desired.forEach(function (node) {
      if (!(node.dataset.game in before)) return;
      var delta = before[node.dataset.game] - node.getBoundingClientRect().top;
      if (!delta) return;
      node.animate([{ transform: 'translateY(' + delta + 'px)' }, { transform: 'none' }],
        { duration: 520, easing: 'cubic-bezier(.22,1,.36,1)' });
    });
  }

  /** 大家的票：每人一张卡 */
  function renderBallots(result) {
    var ballots = result.ballots;
    var meSeat = S.data.me ? S.data.me.seat : 0;

    els.ballotNote.textContent = ballots.length ? ballots.length + ' 票' : '';
    els.ballotEmpty.hidden = ballots.length > 0;

    // 内容没变就不重建，否则每次轮询卡片都会闪一下
    var sig = JSON.stringify(result.rules) + ':' + ballots.map(function (b) {
      return [b.seat, b.name, b.draws, b.favorites.join('.'), b.picks.map(function (p) { return p.gameId; }).join('.'),
        b.vetoes.map(function (v) { return v.gameId; }).join('.'), b.guestPicks.map(function (p) { return p.gameId; }).join('.'),
        (b.free || []).join(',')].join(':');
    }).join('|');
    if (sig === S.ballotSig) return;
    S.ballotSig = sig;

    clear(els.ballots);
    ballots.slice().sort(function (a, b) { return a.seat - b.seat; }).forEach(function (ballot, index) {
      // 名字和徽章一行，心头好另起一行——挤在一行会把名字压没
      var tags = el('span', { class: 'ballot-tags' });
      if (ballot.kind === 'guest') {
        tags.appendChild(el('span', { class: 'ballot-kind', text: '普通' }));
      }
      if (ballot.draws > 1) {
        tags.appendChild(el('span', { class: 'ballot-draws', text: '重抽 ×' + (ballot.draws - 1) }));
      }

      var list = el('ol', { class: 'ballot-list' });
      var picks = ballot.picks.length ? ballot.picks : ballot.guestPicks;
      picks.forEach(function (pick, order) {
        var weight = el('span', { class: 'b-weight', 'data-first': order === 0 ? '1' : '0' });
        weight.appendChild(el('span', { text: (pick.weight > 0 ? '+' : '') + pick.weight }));
        list.appendChild(el('li', {}, [
          el('span', { class: 'b-rank', text: String(order + 1).padStart(2, '0') }),
          el('span', { class: 'b-game', text: gameOf(pick.gameId).zh }),
          weight
        ]));
      });

      var card = el('article', {
        class: 'ballot',
        'data-me': ballot.seat === meSeat ? '1' : '0',
        style: '--d:' + Math.min(index * 40, 320) + 'ms'
      }, [
        el('div', { class: 'ballot-head' }, [el('b', { class: 'ballot-name', text: ballot.name }), tags])
      ]);

      if (ballot.favorites.length) {
        card.appendChild(el('p', {
          class: 'ballot-fav',
          text: '心头好：' + ballot.favorites.map(function (id) { return gameOf(id).zh; }).join('、')
        }));
      }

      card.appendChild(list);

      if (ballot.vetoes.length) {
        card.appendChild(el('p', {
          class: 'ballot-veto',
          text: '划掉 ' + ballot.vetoes.map(function (v) { return gameOf(v.gameId).zh; }).join('、')
        }));
      }

      // 这个人的空闲：连续半小时已经合并成区间
      if (S.data.round.type !== 'game' && ballot.free && ballot.free.length) {
        card.appendChild(el('p', {
          class: 'ballot-free',
          text: '有空 ' + ballot.free.join('、')
        }));
      } else if (S.data.round.type !== 'game' && ballot.kind !== 'guest') {
        card.appendChild(el('p', { class: 'ballot-free', 'data-empty': '1', text: '还没填时间' }));
      }

      els.ballots.appendChild(card);
    });
  }

  function dockDone() {
    return {
      // 结果页不再念「已交 N / M 票」，只看结果
      note: '',
      label: S.data.round.type === 'time' ? '修改时间' : '改票',
      action: function () { go(stepsForPoll()[0][0]); }
    };
  }

  /* ---------------- 价格 ---------------- */

  function refreshPrices() {
    API.prices().then(function (data) {
      if (data.prices) {
        S.prices = data.prices;
        applyPrices();
      }
    }).catch(function () { /* 拿不到就不显示价格 */ });
  }

  /**
   * 价格按 Steam 商店的样子排：折扣角标、划线原价、现价。
   * 没打折就只显示现价；窄屏放不下三样，只留角标和现价。
   */
  function applyPrices() {
    UI.$$('.gcard-price', els.grid).forEach(function (chip) {
      var price = S.prices[chip.dataset.appid];
      chip.textContent = '';
      chip.hidden = !price;
      if (!price) return;

      if (price.free) {
        chip.classList.add('has-off');
        chip.appendChild(el('b', { class: 'price-off', text: '免费' }));
        return;
      }

      chip.classList.toggle('has-off', price.discount > 0);
      if (price.discount > 0) {
        chip.appendChild(el('b', { class: 'price-off', text: '−' + price.discount + '%' }));
      }
      if (price.discount > 0 && price.original) {
        chip.appendChild(el('s', { class: 'price-was', text: price.original }));
      }
      chip.appendChild(el('span', { class: 'price-now', text: price.text }));
    });
  }

  /* ---------------- 改名字 ---------------- */

  function bindRename() {
    els.userPill.addEventListener('click', function () {
      if (!canVote() || !S.data.me || S.busy || S.spinning) return;
      els.renameInput.value = S.data.me.name;
      els.renameSubmit.disabled = false;

      UI.openModal(els.renameDialog);
      setTimeout(function () { els.renameInput.focus(); els.renameInput.select(); }, 40);
    });

    els.renameCancel.addEventListener('click', function () {
      els.renameDialog.close();
    });

    els.renameForm.addEventListener('submit', function (event) {
      event.preventDefault();

      if (!canVote() || !S.data.me || els.renameSubmit.disabled) return;
      var name = els.renameInput.value.trim();
      if (!name.length || name.length > 12) {
        UI.toast('名字写 1 到 12 个字。', { bad: true });
        els.renameInput.focus();
        return;
      }
      if (name === S.data.me.name) {
        els.renameDialog.close();
        return;
      }

      S.busy = true;
      refreshDock();
      els.renameSubmit.disabled = true;
      els.renameSubmit.textContent = '保存中…';

      API.rename(name).then(function (data) {
        // 改名不应重置当前步骤未提交的勾选。
        S.data = data;
        if (S.view === 'done') renderDone();
        renderTopbar();
        els.renameDialog.close();
        UI.toast('名字改好了');
      }).catch(function (err) {
        if (handleClosed(err)) return;
        UI.toast(err.message || '没改成，再试一次。', { bad: true });
        els.renameInput.focus();
      }).then(function () {
        S.busy = false;
        refreshDock();
        els.renameSubmit.disabled = false;
        els.renameSubmit.textContent = '保存';
      });
    });
  }

  /* ---------------- 轮询 ---------------- */

  function schedulePoll() {
    clearTimeout(S.pollTimer);
    S.pollTimer = setTimeout(poll, S.view === 'done' ? 2500 : 5000);
  }

  function poll() {
    var before = S.data;
    var view = S.view;
    API.state().then(function (data) {
      // 延迟返回的轮询不能覆盖刚保存的票，也不能打断切换步骤或抽签。
      if (before !== S.data || view !== S.view || S.busy || S.spinning || els.joinBtn.disabled) return;
      if ((before.account && before.account.code) !== (data.account && data.account.code)) return location.reload();
      var changed = before.round.status !== data.round.status || before.round.kind !== data.round.kind ||
        (before.me && before.me.seat) !== (data.me && data.me.seat);
      if (changed) {
        applyState(data);
        if (canVote() && data.me) restoreDraft();
        renderTopbar();
        go(decideView());
      } else if (view === 'done' || view === 'join') {
        applyState(data);
        renderTopbar();
        if (view === 'done') renderDone();
        else renderJoinLede();
      }
    }).catch(function (err) {
      console.warn('刷新投票状态失败', err);
    }).then(schedulePoll);
  }

  /* ---------------- 接口连不上 ---------------- */

  function showBootError(err) {
    clear($('#main'));

    var reload = el('button', { class: 'btn', type: 'button', text: '刷新' });
    reload.addEventListener('click', function () { location.reload(); });

    var missing = err.code === 'NO_POLL';
    $('#main').appendChild(el('section', { class: 'view' }, [
      el('div', { class: 'join-wrap' }, [
        el('h1', { class: 'join-title', text: missing ? '这一天没有投票' : '打不开' }),
        el('p', { class: 'join-lede', text: missing
          ? '可能是链接抄错了，或者这一场已经被清掉。刷新没用的话，找发起人再要一条。'
          : '页面没连上服务器，检查一下网络再刷新。' }),
        el('div', { class: 'join-form' }, [reload])
      ])
    ]));

    els.dock.hidden = true;
    UI.toast(err.message || '服务器没响应。', { bad: true, ms: 8000 });
  }
})();
