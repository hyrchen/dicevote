/* ============================================================
   投票页：领票 → 划掉 → 心头好 → 抽签 → 时间 → 结果
   受邀的人走完五步，普通用户只有「挑想看的」和结果两步。
   分数在服务端算，页面上只有总分和每个人给了多少。
   ============================================================ */
(function () {
  'use strict';

  var $ = UI.$, el = UI.el, clear = UI.clear;

  /** 每一步的「上一步」 */
  var BACK = { favorite: 'exclude', draw: 'favorite', time: 'draw', done: 'time' };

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

    els.joinTitle = $('#joinTitle');
    els.joinForm = $('#joinForm');
    els.joinName = $('#joinName');
    els.joinBtn = $('#joinBtn');
    els.joinCopy = $('#joinCopy');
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
      renderBrand();
      renderTopbar();
      go(decideView(), true);
      refreshPrices();
    }).catch(showBootError);
  }

  /** 打开页面时该停在第几步 */
  function decideView() {
    var data = S.data;

    // 链接被后台重置过时 round.kind 是空的，但本机可能还存着自己的票。
    // 有票就按票种放行，别把已经领过票的人挡在外面。
    var kind = data.round.kind || (data.me ? data.me.kind : null);
    if (!kind) return 'done';                       // 真的没票：围观
    if (!data.me) return 'join';
    if (data.me.kind === 'guest') return data.me.submitted ? 'done' : 'favorite';

    var step = API.progress();
    var hasPicks = data.me.picks.length === data.config.pool;
    if (hasPicks) return step === 'time' ? 'time' : 'done';
    if (step === 'time' || step === 'draw' || step === 'favorite') return step;
    return 'exclude';
  }

  /**
   * 勾选还没点下一步时的草稿。
   * 手机上一刷新、从微信切回来重开，选好的东西就没了，先存在浏览器里兜住。
   * 按「哪一天 + 哪种票」分开存，同一个浏览器投两场不会互相覆盖。
   */
  function draftKey() {
    return API.scope('dicevote_draft');
  }

  function saveDraft() {
    if (!S.data || !S.data.me) return;
    try {
      localStorage.setItem(draftKey(), JSON.stringify({
        excluded: S.excluded,
        favorites: S.favorites
      }));
    } catch (e) { /* 存不了就算了 */ }
  }

  function readDraft() {
    try {
      var raw = localStorage.getItem(draftKey());
      if (!raw) return null;
      var draft = JSON.parse(raw);
      return draft && typeof draft === 'object' ? draft : null;
    } catch (e) { return null; }
  }

  function clearDraft() {
    try { localStorage.removeItem(draftKey()); } catch (e) { /* 同上 */ }
  }

  function applyState(data) {
    S.data = data;
    S.games = {};
    data.games.forEach(function (game) { S.games[game.id] = game; });
    S.gamesList = data.games;

    if (data.me) {
      S.excluded = data.me.excluded.slice();
      S.favorites = data.me.favorites.slice();
      S.drawn = data.me.drawn.slice();
      S.free = data.me.free.slice();

      // 服务端还没存过勾选时，把浏览器里的草稿接回来
      var draft = readDraft();
      if (draft && draft.date === data.round.date && !data.me.picks.length) {
        if (!S.excluded.length && Array.isArray(draft.excluded)) S.excluded = draft.excluded;
        if (!S.favorites.length && Array.isArray(draft.favorites)) S.favorites = draft.favorites;
      }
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

    // 还没领票时 me 是空的，身份要看链接里的令牌
    if (round.kind === 'invite') {
      parts.push('领完票要挑心头好、抽签、再填时间');
    } else if (round.kind === 'guest') {
      parts.push('挑三个想看的就行');
    }

    els.joinLede.textContent = parts.join('，') + '。';
  }

  /* ---------------- 进度条 ----------------
     受邀五步，普通用户只有两步。以前所有人共用一份写死的五步，
     普通用户看到「划掉」和「抽签」会觉得莫名其妙，所以按票种现算。 */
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

  function renderRail(active) {
    var steps = RAILS[isGuest() ? 'guest' : 'invite'];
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
      // 只有连票都没有的围观才是「没有步骤」；普通用户有自己的两步
      document.body.dataset.public = S.data.round.kind ? '0' : '1';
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
    if (!cfg) {
      els.dock.hidden = true;
      // 没有底栏时页面底部不用留那一截，否则领票页会空出一大片
      document.body.dataset.dock = '0';
      return;
    }
    els.dock.hidden = false;
    document.body.dataset.dock = '1';

    var prev = isInvited() ? BACK[S.view] : null;
    els.dockBack.hidden = !prev;
    els.dockBack.onclick = prev ? function () { go(prev); } : null;

    els.dockNote.innerHTML = cfg.note || '';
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
    els.seatSubmitted.textContent = String(round.submitted);
    els.seatCount.title = '受邀 ' + round.invite + ' 人，普通 ' + round.guest + ' 人';

    var me = S.data.me;
    els.userPill.hidden = !me;
    els.seatCount.hidden = !!me;
    if (me) els.userName.textContent = me.name;
  }

  /* ---------------- 领票 ---------------- */

  function bindJoin() {
    // 复制的是去掉令牌的围观地址，不会把自己的投票权转出去
    els.joinCopy.addEventListener('click', function () {
      var page = location.pathname.replace(/\/(?:inv|gst)-[a-z0-9]+\/?$/, '/');
      UI.copy(location.origin + page);
    });

    els.joinForm.addEventListener('submit', function (event) {
      event.preventDefault();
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
        API.setProgress(data.me.kind === 'guest' ? 'favorite' : 'exclude');
        renderTopbar();
        UI.burst($('.brand-mark'), 14);
        go(decideView());
      }).catch(function (err) {
        UI.toast(err.message || '没拿到票，再试一次。', { bad: true });
      }).then(function () {
        els.joinBtn.disabled = false;
        els.joinBtn.textContent = '领票';
      });
    });
  }

  function renderJoin() {
    els.joinName.value = '';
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
          media.appendChild(el('img', { class: 'gshot b', src: game.art[1], alt: '', loading: 'lazy', decoding: 'async' }));
        }
      } else {
        media.appendChild(el('span', { class: 'gcard-fallback' }, [
          el('b', { text: game.en.split(' ')[0].toUpperCase() })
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
      if (game.lang !== '中文') {
        tags.appendChild(el('span', { class: 'chip chip-lang', text: game.lang }));
      }

      var body = [
        el('b', { class: 'gcard-name', text: game.zh }),
        el('i', { class: 'gcard-en', text: game.en }),
        tags
      ];
      var rating = buildRating(game);
      if (rating) {
        var awards = buildAwards(game);
        if (awards) rating.appendChild(awards);
        body.push(rating);
      }

      var card = el('button', {
        class: 'gcard',
        type: 'button',
        'data-id': game.id,
        'aria-pressed': 'false',
        // --i 是入场错峰，--s 是两张截图轮换的错峰
        style: '--i:' + Math.min(index * 34, 340) + 'ms;--s:' + ((index % 6) * 1.1).toFixed(1) + 's'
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
      note: count ? '已划掉 <b>' + count + '</b> 个' : '',
      label: '下一步：心头好',
      disabled: S.data.config.gamesCount - count < S.data.config.pool,
      action: commitSetup
    };
  }

  function commitSetup() {
    if (S.busy) return;
    S.busy = true;
    els.dockBtn.disabled = true;
    els.dockLabel.textContent = '保存中…';

    API.setup(S.excluded.slice(), S.favorites.slice()).then(function (data) {
      applyState(data);
      API.setProgress('favorite');
      go('favorite');
    }).catch(function (err) {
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
    var max = S.data.config.favoritesMax;
    var index = S.favorites.indexOf(id);

    if (index === -1) {
      if (S.favorites.length >= max) {
        UI.toast('最多选 ' + max + ' 个。', { bad: true });
        return;
      }
      S.favorites.push(id);
      UI.burst(tile, 16);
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
            : el('span', { class: 'fav-fallback', text: game.en.split(' ')[0].toUpperCase() }),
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
        ? '已选 <b>' + names.length + '</b>/' + max + '：' + names.join('、')
        : '最多选 ' + max + ' 个',
      label: isGuest() ? '交票' : '下一步：抽签',
      disabled: !names.length,
      action: leaveFavorite
    };
  }

  function leaveFavorite() {
    if (!S.favorites.length) return;
    if (S.busy) return;

    S.busy = true;
    els.dockBtn.disabled = true;
    els.dockLabel.textContent = '保存中…';

    var guest = isGuest();
    var request = guest ? API.favorites(S.favorites) : API.setup(S.excluded, S.favorites);

    request.then(function (data) {
      applyState(data);
      renderTopbar();
      clearDraft();
      API.setProgress(guest ? 'done' : 'draw');
      if (guest) {
        go('done');
        return;
      }
      go('draw');
      // 划掉的东西没变时服务端会保住已经抽好的签，这时不用重抽
      if (S.drawn.length !== S.data.config.pool) startDraw();
    }).catch(function (err) {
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
        el('b', { text: game.en.split(' ')[0].toUpperCase() })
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
      note: redraws ? '已重抽 <b>' + redraws + '</b> 次' : '',
      label: '下一步：选时间',
      action: function () {
        API.setProgress('time');
        go('time');
      },
      alt: { label: '重抽一次', action: function () { startDraw(true); } }
    };
  }

  function startDraw(again) {
    if (S.spinning) return;
    S.spinning = true;
    setDock(dockDraw());

    API.draw(again).then(function (data) {
      applyState(data);
      return playDrawSequence();
    }).then(function () {
      S.spinning = false;
      API.setProgress('time');
      renderTopbar();
      // 抽完不再把抽到的名字念一遍：卡面自己写着，这里只留过程进度
      els.drawProgress.textContent = '';
      els.drawAnnounce.textContent = '';
      setDock(dockDraw());
    }).catch(function (err) {
      S.spinning = false;
      els.drawProgress.textContent = '';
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
          : el('span', { class: 'wall-fallback', text: game.en.split(' ')[0].toUpperCase() })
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
      var index = S.free.indexOf(key);
      if (on && index === -1) S.free.push(key);
      else if (!on && index !== -1) S.free.splice(index, 1);
      else return false;
      S.dirty = true;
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
    }
    els.slotScope.addEventListener('click', toggle);
    els.timeScope.addEventListener('click', toggle);
  }

  function renderTime() {
    syncScopeButtons();
    buildTimeTable(els.slotGrid, true);
  }

  function dockTime() {
    return {
      note: '已选 <b>' + S.free.length + '</b> 个时段',
      label: '保存并看结果',
      disabled: !S.dirty && !S.free.length,
      action: saveFree,
      alt: {
        label: '先跳过',
        action: function () {
          API.setProgress('done');
          go('done');
        }
      }
    };
  }

  function saveFree() {
    if (S.busy) return;
    S.busy = true;
    els.dockBtn.disabled = true;
    els.dockLabel.textContent = '保存中…';

    API.saveFree(S.free.slice()).then(function (data) {
      applyState(data);
      S.dirty = false;
      API.setProgress('done');
      go('done');
    }).catch(function (err) {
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
    var result = S.data.result;

    renderHero(result);
    syncRows(result);
    renderBallots(result);
    renderResultTime(result);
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
        node.style.setProperty('--d', index * 50 + 'ms');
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
    desired.forEach(function (node) { before[node.dataset.game] = node.getBoundingClientRect().top; });
    desired.forEach(function (node) { els.rows.appendChild(node); });

    if (UI.reduced()) return;
    desired.forEach(function (node) {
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
    var sig = ballots.map(function (b) {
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
      if (ballot.free && ballot.free.length) {
        card.appendChild(el('p', {
          class: 'ballot-free',
          text: '有空 ' + ballot.free.join('、')
        }));
      } else if (ballot.kind !== 'guest') {
        card.appendChild(el('p', { class: 'ballot-free', 'data-empty': '1', text: '还没填时间' }));
      }

      els.ballots.appendChild(card);
    });
  }

  function dockDone() {
    return {
      // 结果页不再念「已交 N / M 票」，只看结果
      note: '',
      label: '改票',
      action: function () { go('exclude'); }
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
      if (!S.data.me) return;
      els.renameInput.value = S.data.me.name;
      els.renameSubmit.disabled = false;

      els.renameDialog.showModal();
      setTimeout(function () { els.renameInput.focus(); els.renameInput.select(); }, 40);
    });

    els.renameCancel.addEventListener('click', function () {
      els.renameDialog.close();
    });

    els.renameForm.addEventListener('submit', function (event) {
      event.preventDefault();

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

      els.renameSubmit.disabled = true;
      els.renameSubmit.textContent = '保存中…';

      API.rename(name).then(function (data) {
        applyState(data);
        renderTopbar();
        els.renameDialog.close();
        UI.toast('名字改好了');
      }).catch(function (err) {
        UI.toast(err.message || '没改成，再试一次。', { bad: true });
        els.renameInput.focus();
      }).then(function () {
        els.renameSubmit.disabled = false;
        els.renameSubmit.textContent = '保存';
      });
    });
  }

  /* ---------------- 轮询 ---------------- */

  function schedulePoll() {
    clearTimeout(S.pollTimer);
    if (S.view === 'done') S.pollTimer = setTimeout(poll, 2500);
    else if (S.view === 'join') S.pollTimer = setTimeout(poll, 5000);
  }

  function poll() {
    API.state().then(function (data) {
      applyState(data);
      renderTopbar();
      if (S.view === 'done') {
        renderDone();
        setDock(isInvited() ? dockDone() : null);
      }
      schedulePoll();
    }).catch(function () {
      schedulePoll();
    });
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
