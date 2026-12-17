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
    if (els.logout.hidden) loadGames();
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
      renderPolls(data);
      els.polls.scrollIntoView({ behavior: UI.reduced() ? 'instant' : 'smooth', block: 'start' });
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
            call({ action: 'remove_player', date: poll.date, type: poll.type, seat: player.seat, page: page }).then(function (data) {
              if (activePoll === poll) renderPlayers(body, poll, data.players, onCount);
              if (onCount) {
                var updated = (data.polls || []).filter(function (p) { return p.date === poll.date && p.type === poll.type; })[0];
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

  var activePoll;
  var playersDialog = $('playersDialog');
  var playersTitle = $('playersTitle');
  var playersBody = $('playersBody');
  var playersMeta = $('playersMeta');

  function openPlayers(poll, onCount) {
    activePoll = poll;
    playersTitle.textContent = pollLabel(poll) + ' 的投票人';
    playersMeta.textContent = counts(poll);
    playersBody.textContent = '';
    playersBody.innerHTML = '<p class="players-empty">读取中…</p>';
    UI.openModal(playersDialog);
    // 焦点落在弹层本身，别落在「关闭」上——否则会出现一圈焦点框，看着像边框
    playersDialog.focus();

    call({ action: 'players', date: poll.date, type: poll.type }).then(function (data) {
      if (activePoll !== poll) return;
      renderPlayers(playersBody, poll, data.players, function (next) {
        if (activePoll === poll) playersMeta.textContent = counts(next);
        onCount(next);
      });
    }).catch(function (err) {
      if (activePoll !== poll) return;
      playersBody.textContent = err.message;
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
    UI.openModal(confirmDialog);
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
      date.textContent = pollLabel(poll);
      var closed = poll.status === 'closed';
      var badge = document.createElement('strong');
      badge.className = closed ? 'state' : 'state active';
      badge.textContent = closed ? '已停票' : '投票中';
      top.append(date, badge);
      if (poll.title) {
        var title = document.createElement('strong');
        title.className = 'poll-title';
        title.textContent = poll.title;
        top.prepend(title);
      }

      var meta = document.createElement('p');
      meta.className = 'poll-meta';
      meta.textContent = counts(poll) + ' · 已交 ' + poll.submitted + ' 票';

      var links = document.createElement('div');
      links.className = 'links';
      [['受邀', poll.links.invite], ['普通', poll.links.guest], ['围观', poll.links.public]].forEach(function (pair) {
        if (!pair[1]) return;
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
          Promise.resolve().then(() => navigator.clipboard.writeText(pair[1])).then(function () {
            UI.toast(pair[0] + '链接已复制');
          }, function () {
            row.classList.add('manual');
            input.focus();
            input.select();
            UI.toast('链接已选中，请手动复制', { bad: true });
          });
        }));

        // 链接泄露了就换一条，已经领过票的人不受影响
        if (pair[0] !== '围观') {
          var kind = pair[0] === '受邀' ? 'invite' : 'guest';
          row.appendChild(button('重置', 'btn-danger', function () {
            askConfirm(pollLabel(poll) + ' 换掉' + pair[0] + '链接？旧链接立刻失效，已经领过票的人还能继续投。', function () {
              call({ action: 'rotate_token', date: poll.date, type: poll.type, kind: kind, page: page }).then(function (data) {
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
      var meetup = poll.type !== 'game';
      actions.appendChild(button(meetup ? '看结果 · 管理集合' : '看结果', 'btn-quiet', function () {
        window.open(poll.links.public + (meetup ? '#attendance' : ''), '_blank', 'noopener');
      }));

      var playerBtn = button('投票人 ' + (poll.invite + poll.guest), 'btn-quiet', function () {
        openPlayers(poll, function (next) {
          playerBtn.textContent = '投票人 ' + (next.invite + next.guest);
          meta.textContent = counts(next) + ' · 已交 ' + next.submitted + ' 票';
        });
      });
      actions.appendChild(playerBtn);
      actions.appendChild(button(closed ? '重新开放' : '停止投票', 'btn-quiet', function () {
        var label = closed ? '重新开放' : '停止投票';
        askConfirm(pollLabel(poll) + ' 确定' + label + '？已有投票会保留。', function () {
          call({ action: 'set_status', date: poll.date, type: poll.type, status: closed ? 'open' : 'closed', page: page })
            .then(renderPolls).catch(showError);
        });
      }));

      actions.appendChild(button('清空选票', 'btn-danger', function () {
        askConfirm('清空 ' + pollLabel(poll) + ' 的所有票，让大家重新投。链接不变。' + (meetup ? '集合与历史档案保留。' : '') + '确定？', function () {
          call({ action: 'reset', date: poll.date, type: poll.type, page: page }).then(function (data) {
            renderPolls(data);
            UI.toast(pollLabel(poll) + ' 的票已清空');
          }).catch(function (err) {
            UI.toast(err.message, { bad: true });
          });
        });
      }));

      actions.appendChild(button('删除这一场', 'btn-danger', function () {
        askConfirm('删掉 ' + pollLabel(poll) + ' 这一场？所有人的票和链接都会一起消失，没法恢复。', function () {
          call({ action: 'delete_poll', date: poll.date, type: poll.type, page: page }).then(function (data) {
            renderPolls(data);
            UI.toast(pollLabel(poll) + ' 已删除');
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

    var type = $('newType').value;
    var game_ids = type === 'time' ? [] : selectedGames();
    if (type !== 'time' && game_ids.length < 3) {
      $('choices').open = true;
      UI.toast('请至少选择 3 个已启用的游戏。', { bad: true });
      return;
    }
    els.createBtn.disabled = true;
    // 建完直接跳到它所在的那一页
    call({ action: 'create', date: date, type: type, title: $('newTitle').value.trim(), game_ids: game_ids }).then(function (data) {
      renderPolls(data);
      els.polls.scrollIntoView({ behavior: UI.reduced() ? 'instant' : 'smooth', block: 'start' });
      $('newTitle').value = '';
      selectGames(true);
      $('choices').open = false;
      UI.toast(date + ' 的投票已生成');
    }).catch(function (err) {
      UI.toast(err.message, { bad: true });
    }).then(function () {
      els.createBtn.disabled = false;
    });
  });

  els.logout.addEventListener('click', function () {
    call({ action: 'logout' }).then(function () {
      location.reload();
    }).catch(showError);
  });

  function pollLabel(poll) {
    return poll.date + ' · ' + ({ both: '游戏 + 时间', time: '仅时间', game: '仅游戏' })[poll.type];
  }

  function counts(poll) {
    return (poll.type === 'time' ? '' : '候选游戏 ' + poll.game_ids.length + ' 个 · ') + '受邀 ' + poll.invite + ' 人' + (poll.type === 'time' ? '' : ' · 普通 ' + poll.guest + ' 人');
  }

  function showError(err) {
    UI.toast(err.message, { bad: true });
  }

  const tabs = Array.from(document.querySelectorAll('.tabs button'));
  tabs.forEach((tab, index) => {
    tab.onclick = () => {
      const previous = tabs.findIndex(item => item.getAttribute('aria-pressed') === 'true');
      if (index === previous) return;
      tabs.forEach(item => {
        const panel = $(item.getAttribute('aria-controls'));
        panel.hidden = item !== tab;
        item.setAttribute('aria-pressed', String(item === tab));
        if (!panel.hidden) panel.dataset.direction = index > previous ? 'next' : 'back';
      });
      if (tab.id === 'scoreTab' && scoreForm.hidden && !loadingScores) loadScores();
    };
  });

  const scoreForm = $('scoreForm');
  const scoreFields = $('scoreFields');
  const resetScores = $('resetScores');
  const saveScores = $('saveScores');
  const scoreStatus = $('scoreStatus');
  let loadingScores = false;
  let savedRules;
  let fields = [];

  function syncScores() {
    let changed = false;
    let custom = false;
    for (const field of fields) {
      const value = field.input.valueAsNumber;
      field.reset.hidden = value === field.defaultValue;
      if (!field.reset.hidden) custom = true;
      if (value !== field.savedValue) changed = true;
    }
    resetScores.hidden = !custom;
    saveScores.disabled = !changed;
    scoreStatus.textContent = changed ? '修改尚未保存' : '';
  }

  function renderScores({ rules, defaults }) {
    savedRules = rules;
    fields = [];
    scoreFields.replaceChildren();
    function group(title, entries, hint) {
      const section = UI.el('fieldset', { class: 'score-group' });
      section.append(UI.el('legend', { text: title }));
      if (hint) section.append(UI.el('p', { class: 'hint', text: hint }));
      const grid = UI.el('div', { class: 'score-grid' });
      for (const [label, key, index] of entries) {
        const savedValue = index === undefined ? rules[key] : rules[key][index];
        const defaultValue = index === undefined ? defaults[key] : defaults[key][index];
        const weight = key === 'ratingWeights';
        const id = 'score-' + key + (index === undefined ? '' : '-' + index);
        const input = UI.el('input', { id, type: 'number', required: true, value: savedValue,
          min: key === 'veto' ? -999 : 0, max: key === 'veto' ? 0 : weight ? 1 : 999, step: weight ? 0.01 : 0.1 });
        const reset = button('恢复默认', 'btn-quiet', () => {
          input.value = defaultValue;
          input.focus();
          syncScores();
        });
        reset.setAttribute('aria-label', `${title} ${label}恢复默认 ${defaultValue}`);
        reset.title = '默认值：' + defaultValue;
        const cell = UI.el('div', { class: 'score-cell' });
        cell.append(UI.el('label', { for: id, text: label }), reset, input);
        grid.append(cell);
        fields.push({ key, index, savedValue, defaultValue, input, reset });
      }
      section.append(grid);
      scoreFields.append(section);
    }
    for (const [key, title] of [['favorites', '心头好'], ['draws', '抽签'], ['guests', '普通票']]) {
      group(title, rules[key].map((_, i) => [`第 ${i + 1} 顺位`, key, i]));
    }
    group('上限与扣分', [['单款普通票上限', 'guestCap'], ['每次划掉', 'veto']], '划掉填负数，填 0 不扣分。分值最多保留一位小数。');
    group('口碑与奖项', [['口碑满分', 'ratingScale'], ['TGA 获奖', 'tgaWin'], ['TGA 提名', 'tgaNom']],
      '每款游戏只加一次 TGA 奖励，获奖优先于提名。');
    group('评分来源权重', [['小黑盒', 'ratingWeights', 'heybox'], ['Steam', 'ratingWeights', 'steam'], ['IGN', 'ratingWeights', 'ign']],
      '填 0 到 1，按可用来源的权重比例折算。全部设为 0 时不计口碑分，奖项仍单独计分。');
    scoreForm.hidden = false;
    syncScores();
  }

  async function loadScores() {
    loadingScores = true;
    $('retryScores').hidden = true;
    scoreStatus.textContent = '正在读取规则…';
    try {
      renderScores(await call({ action: 'scores' }));
    } catch (err) {
      scoreStatus.textContent = err.message;
      $('retryScores').hidden = false;
    } finally {
      loadingScores = false;
    }
  }
  $('retryScores').onclick = loadScores;
  scoreForm.oninput = syncScores;
  resetScores.onclick = () => {
    fields.forEach(field => { field.input.value = field.defaultValue; });
    syncScores();
  };
  scoreForm.onsubmit = async event => {
    event.preventDefault();
    if (saveScores.disabled) return;
    const rules = JSON.parse(JSON.stringify(savedRules));
    for (const { key, index, input } of fields) {
      if (index === undefined) rules[key] = input.valueAsNumber;
      else rules[key][index] = input.valueAsNumber;
    }
    scoreForm.inert = true;
    saveScores.disabled = true;
    scoreStatus.textContent = '正在保存…';
    try {
      renderScores(await call({ action: 'save_scores', rules }));
      UI.toast('计分规则已保存');
    } catch (err) {
      syncScores();
      scoreStatus.textContent = err.message;
      showError(err);
    } finally {
      scoreForm.inert = false;
    }
  };

  $('newType').onchange = () => { $('choices').hidden = $('newType').value === 'time'; };

  const choices = $('gameChoices');
  const gameDialog = $('gameDialog');
  const gameForm = $('gameForm');
  const awards = $('awards');
  let games = [];
  let editingId;

  function selectedGames() {
    return Array.from(choices.querySelectorAll('input:checked'), input => Number(input.value));
  }

  function updateCount() {
    $('selectedCount').textContent = `已选 ${selectedGames().length} / ${choices.childElementCount}，至少 3 个`;
  }

  function selectGames(checked) {
    choices.querySelectorAll('input').forEach(input => { input.checked = checked; });
    updateCount();
  }
  choices.onchange = updateCount;
  $('selectAll').onclick = () => selectGames(true);
  $('clearAll').onclick = () => selectGames(false);

  function loadGames() {
    $('games').textContent = '加载中…';
    call({ action: 'games' }).then(renderGames).catch(err => {
      $('selectedCount').textContent = '加载失败，请到游戏库重试';
      $('games').replaceChildren(err.message, button('重试', 'btn-quiet', loadGames));
    });
  }

  function renderGames(data) {
    // 编辑资料时保留未提交的勾选；新启用的游戏默认加入候选。
    const oldRows = new Map(Array.from($('games').children, node => [node.dataset.gameId, node.getBoundingClientRect()]));
    const excluded = new Set(Array.from(choices.querySelectorAll('input:not(:checked)'), el => Number(el.value)));
    games = data.games;
    choices.replaceChildren();
    $('games').textContent = games.length ? '' : '还没有游戏。';
    games.forEach(game => {
      if (game.enabled) {
        const label = document.createElement('label');
        const check = document.createElement('input');
        check.type = 'checkbox';
        check.value = game.id;
        check.checked = !excluded.has(game.id);
        label.append(check, game.zh);
        choices.append(label);
      }
      const row = document.createElement('div');
      row.className = 'game-row';
      row.dataset.gameId = String(game.id);
      const info = document.createElement('div');
      const name = document.createElement('strong');
      name.textContent = game.zh;
      const meta = document.createElement('div');
      meta.className = 'poll-meta';
      meta.textContent = [`排序 ${game.sort}`, game.preset ? '预设' : '自建', game.en, ...game.genre].filter(Boolean).join(' · ');
      info.append(name, meta);
      const state = document.createElement('strong');
      state.className = game.enabled ? 'state active' : 'state';
      state.textContent = game.enabled ? '已启用' : '已停用';
      const toggle = button(game.enabled ? '停用' : '启用', game.enabled ? 'btn-danger' : 'btn-quiet', () => {
        toggle.disabled = true;
        call({ action: 'game_toggle', id: game.id, enabled: !game.enabled })
          .then(renderGames).catch(showError).finally(() => { toggle.disabled = false; });
      });
      row.append(info, state, button('编辑', 'btn-quiet', () => editGame(game)), toggle);
      $('games').append(row);
    });
    if (!UI.reduced() && !$('gamePanel').hidden) {
      Array.from($('games').children).forEach(row => {
        const before = oldRows.get(row.dataset.gameId);
        if (!before) {
          row.animate([
            { opacity: 0, transform: 'translateY(8px)' },
            { opacity: 1, transform: 'none' }
          ], { duration: 220, easing: 'cubic-bezier(.23,1,.32,1)' });
          return;
        }
        const after = row.getBoundingClientRect();
        const delta = before.top - after.top;
        if (delta) row.animate(
          [{ transform: `translateY(${delta}px)` }, { transform: 'none' }],
          { duration: 320, easing: 'cubic-bezier(.22,1,.36,1)' }
        );
      });
    }
    $('gameCount').textContent = `已启用 ${choices.childElementCount} / ${games.length}`;
    updateCount();
  }

  function addAward(award) {
    const row = $('awardTemplate').content.firstElementChild.cloneNode(true);
    for (const key of ['body', 'year', 'short', 'full']) row.querySelector('.' + key).value = award[key] ?? '';
    row.querySelector('.won').value = award.won ? 'yes' : 'no';
    row.querySelector('button').onclick = () => {
      // 立即从表单中移除，快速保存时也不会带上已删除的奖项。
      const next = row.nextElementSibling;
      const distance = row.offsetHeight;
      row.remove();
      $('addAward').disabled = false;
      if (next && !UI.reduced()) next.animate([{ translate: `0 ${Math.min(distance, 16)}px` }, { translate: 'none' }],
        { duration: 200, easing: 'cubic-bezier(.23,1,.32,1)' });
    };
    awards.append(row);
    if (gameDialog.open && !UI.reduced()) row.animate([
      { opacity: 0, transform: 'translateY(8px) scale(.99)' },
      { opacity: 1, transform: 'none' }
    ], { duration: 240, easing: 'cubic-bezier(.23,1,.32,1)' });
    $('addAward').disabled = awards.childElementCount >= 20;
    return row;
  }

  function editGame(game) {
    editingId = game.id;
    $('gameTitle').textContent = editingId ? '编辑游戏' : '新增游戏';
    gameForm.reset();
    const fields = gameForm.elements;
    for (const key of ['zh', 'en', 'dim', 'lang', 'appid', 'sort']) fields[key].value = game[key];
    fields.genre.value = game.genre.join('，');
    fields.art1.value = game.art[0] || '';
    fields.art2.value = game.art[1] || '';
    for (const key of ['heybox', 'steam', 'ign', 'votes']) fields[key].value = game.rating[key] ?? '';
    awards.replaceChildren();
    $('addAward').disabled = false;
    (game.awards || []).forEach(addAward);
    UI.openModal(gameDialog);
    gameForm.scrollTop = 0;
    fields.zh.focus();
  }

  $('addGame').onclick = () => editGame({
    zh: '', en: '', dim: '3D', lang: '中文', appid: '', genre: [], art: [], rating: {}, awards: [],
    sort: Math.min(99999, (games[games.length - 1]?.sort ?? 0) + 1)
  });
  $('cancelGame').onclick = () => gameDialog.close();
  gameDialog.oncancel = event => { if ($('saveGame').disabled) event.preventDefault(); };
  $('addAward').onclick = () => {
    const row = addAward({ body: 'tga', year: new Date().getFullYear(), won: true });
    row.scrollIntoView({ block: 'nearest' });
    row.querySelector('.short').focus();
  };

  gameForm.onsubmit = async event => {
    event.preventDefault();
    const value = key => gameForm.elements[key].value.trim();
    const genre = value('genre').split(/[,，、]/).map(s => s.trim()).filter(Boolean);
    if (genre.length > 8 || genre.some(tag => Array.from(tag).length > 30)) {
      gameForm.elements.genre.focus();
      UI.toast('最多 8 个标签，每个不超过 30 字。', { bad: true });
      return;
    }
    const game = {
      zh: value('zh'), en: value('en'), genre, dim: value('dim'), lang: value('lang'),
      appid: Number(value('appid')), sort: Number(value('sort')),
      art: [value('art1'), value('art2')].filter(Boolean), rating: { votes: value('votes') },
      awards: Array.from(awards.children, row => {
        const get = key => row.querySelector('.' + key).value.trim();
        return { body: get('body'), year: Number(get('year')), short: get('short'), full: get('full'), won: get('won') === 'yes' };
      })
    };
    if (editingId) game.id = editingId;
    for (const key of ['heybox', 'steam', 'ign']) if (value(key)) game.rating[key] = Number(value(key));
    $('cancelGame').disabled = $('saveGame').disabled = true;
    gameForm.inert = true;
    try {
      renderGames(await call({ action: 'game_save', game }));
      gameDialog.close();
      UI.toast('游戏已保存');
    } catch (err) {
      showError(err);
    } finally {
      gameForm.inert = false;
      $('cancelGame').disabled = $('saveGame').disabled = false;
    }
  };

  // 页面是按登录态渲染的：登录过才去拉列表，没登录就等用户输口令
  if (!els.panel.hidden) {
    call({ action: 'list', page: 1 }).then(showPanel).catch(err => {
      showLogin();
      showError(err);
    });
  }
})();
