/* 结果页集合面板。轮询只替换名单，不打断弹窗编辑。 */
(function (global) {
  'use strict';
  var root, board, dialog, data, send, snapshot, busy = false, picked = {};
  var labels = {adjust:'单独改约', exclude:'排除成员', start:'发起集合', schedule:'调整集合', arrive:'到场', delay:'晚点到', leave:'请假',
    nudge:'催一下', reset:'恢复等待', absent:'确认缺席', sync:'同步名单', close:'结束集合', cancel:'取消集合'};

  function el(tag, cls, children) {
    return global.UI.el(tag, {'class':cls || null}, children);
  }
  function btn(text, fn, cls) {
    var b = el('button', 'at-btn ' + (cls || ''), [text]);
    b.type = 'button';
    b.onclick = fn;
    return b;
  }
  function note(text) { return el('p', 'at-note', [text]); }
  function bar(children) { return el('div', 'at-bar', children); }
  function iso(t) { return new Date((t + 28800) * 1000).toISOString(); }
  function hm(t) { return iso(t).slice(11, 16); }
  function stamp(t) {
    var date = iso(t).slice(0, 10);
    if (date === data.date) return hm(t);
    return (date === iso(Date.parse(data.date + 'T00:00:00+08:00') / 1000 + 86400).slice(0, 10) ? '次日 ' : date + ' ') + hm(t);
  }
  function names(rows) { return rows.map(function (r) { return r.name; }).join('、'); }
  function waiting(r) { return r.status === 'waiting'; }
  function canNudge(r) { return waiting(r) && data.now >= r.expected + data.session.nudge * 60; }
  function late(r) { return Math.max(0, Math.floor(((r.arrived || data.now) - r.expected) / 60)); }
  function status(r) {
    var s = data.session, overdue = (r.arrived || data.now) > r.expected + s.grace * 60;
    if (r.status === 'leave') return ['已请假', ''];
    if (r.status === 'absent') return ['缺席', 'at-danger'];
    if (r.arrived) return [stamp(r.arrived) + (overdue ? ' 到 · 迟到 ' + late(r) + ' 分钟' : ' 到 · 准时'), overdue ? 'at-warn' : 'at-ok'];
    if (s.status !== 'active') return ['未到场', ''];
    if (data.now < r.expected) return ['还有 ' + Math.ceil((r.expected - data.now) / 60) + ' 分钟', ''];
    if (!overdue) return ['等待中', 'at-warn'];
    return ['超时 ' + late(r) + ' 分钟', late(r) >= s.urgent ? 'at-danger' : 'at-warn'];
  }

  function dismiss() { if (!busy && dialog.open) dialog.close(); }
  function modal(title, children, submit, handler, danger) {
    var form = el('form', 'at-form', [el('h3', '', [title])].concat(children));
    var footer = bar([btn('返回', dismiss)]);
    if (submit) {
      var save = btn(submit, null, danger ? 'at-danger' : 'at-primary');
      save.type = 'submit';
      footer.appendChild(save);
    }
    form.appendChild(footer);
    form.onsubmit = function (e) { e.preventDefault(); if (!busy && handler) handler(); };
    dialog.textContent = '';
    dialog.setAttribute('aria-label', title);
    dialog.appendChild(form);
    if (!dialog.open) dialog.showModal();
  }
  function lock(value) {
    busy = value;
    root.setAttribute('aria-busy', String(value));
    root.inert = value && !dialog.open;
    dialog.inert = value && dialog.open;
  }
  function post(payload, success) {
    if (busy) return;
    lock(true);
    Promise.resolve().then(function () { return send(payload); }).then(function (result) {
      lock(false);
      if (result === false) return;
      if (success) success();
      dismiss();
    }, function () { lock(false); }); // 主线程负责展示失败原因，保留输入供重试。
  }
  function apply(action, rows, extra) {
    var ids = rows.map(function (r) { return r.id; });
    var latest = data.records.filter(function (r) { return ids.indexOf(r.id) !== -1; });
    if (latest.length !== rows.length || latest.some(function (r) { return r.version !== rows[ids.indexOf(r.id)].version; })) {
      return global.UI.toast('记录已更新，请返回核对后重试');
    }
    var payload = extra || {};
    payload.action = action;
    payload.ids = ids;
    post(payload, function () { ids.forEach(function (id) { delete picked[id]; }); });
  }
  function input(type, value) {
    var i = document.createElement('input');
    i.type = type;
    i.required = type !== 'text';
    i.value = value;
    if (type === 'number') i.min = '0';
    return i;
  }
  function field(text, node) { return el('label', 'at-field', [text, node]); }
  function linkMember() {
    var ticket = el('select', '', []), member = el('select', '', []);
    function add(select, id, label) {
      var option = el('option', '', [label]);
      option.value = id;
      select.appendChild(option);
    }
    data.candidates.forEach(function (c) { add(ticket, c.playerId, c.name + ' · #' + c.memberId); });
    data.members.forEach(function (m) { add(member, m.id, m.name + ' · #' + m.id); });
    function submit() {
      var from = ticket.options[ticket.selectedIndex].text, to = member.options[member.selectedIndex].text;
      modal('确认关联身份', [note(from + ' → ' + to), note('这张票及其登记设备可查看目标成员的历史记录。请先核实本人身份。')], '确认关联', function () {
        post({action:'link', playerId:Number(ticket.value), memberId:Number(member.value)}, function () { global.UI.toast('已关联成员'); });
      }, true);
    }
    modal('关联历史成员', [note('换设备后可在发起集合前关联原有档案。'), field('当前受邀票',ticket), field('历史成员',member)], '核对关联', submit);
  }
  function settings() {
    var s = data.session, action = s && s.status === 'active' ? 'schedule' : 'start';
    var time = input('time', s ? hm(s.start) : '20:00');
    var game = input('text', s ? s.game : '');
    var pub = input('checkbox', '');
    pub.required = false;
    pub.checked = s ? s.public : false;
    var options = {}, preview = note('');
    var grid = el('div', 'at-grid', [field('开玩时间（上海）', time), field('游戏名称（选填）', game)]);
    [['grace','迟到宽限',5], ['early','提前签到',15], ['nudge','可催促',15], ['urgent','重点提醒',30]].forEach(function (item) {
      var key = item[0];
      options[key] = input('number', s ? s[key] : item[2]);
      grid.appendChild(field(item[1] + '（分钟）', options[key]));
    });
    time.oninput = function () {
      var list = [];
      (data.candidates || []).forEach(function (c) {
        var floor = time.value.slice(0, 3) + (Number(time.value.slice(3)) >= 30 ? '30' : '00');
        var slot = c.slots.slice().sort().filter(function (v) { return v >= floor; })[0];
        if (slot) list.push(c.name + ' ' + (slot < time.value ? time.value : slot));
      });
      preview.textContent = '可参与 ' + list.length + ' 人' + (list.length ? '：' + list.join('、') : '');
    };
    time.oninput();
    modal(labels[action], [note(data.date + (s ? ' · 改期将影响约定时间，请先和大家确认。' : '')), grid,
      el('label', 'at-check', [pub, '向本场受邀成员开放全员档案与榜单']), preview], action === 'schedule' ? '保存调整' : '发起集合', function () {
      var p = {action:action, time:time.value, game:game.value.trim(), public:pub.checked};
      Object.keys(options).forEach(function (k) { p[k] = Number(options[k].value); });
      if (s !== data.session && JSON.stringify(s) !== JSON.stringify(data.session)) return global.UI.toast('集合设置已更新，请重新打开');
      post(p);
    });
  }

  function edit(action, rows) {
    var first = rows[0], children = [note(names(rows))];
    var time, reason, delay = action === 'delay';
    if (action === 'adjust') {
      time = input('time', hm(first.expected));
      children.push(field('新约定时间（上海）', time), note('改约会影响迟到统计。如仅告知晚到，请使用「晚点到」。'));
    }
    if (action === 'exclude') children.push(note('从本场集合名单中排除，不参与本场统计。'));
    if (delay || action === 'arrive') {
      var base = Math.max(data.now, first.expected);
      time = input('time', hm(delay ? base + 600 : first.arrived || data.now));
      children.push(field((delay ? '预计' : '实际') + '到场时间（上海）', time));
      if (delay) {
        children.push(bar([10,20,30].map(function (m) {
          return btn('晚 ' + m + ' 分钟', function () { time.value = hm(base + m * 60); });
        })), note('延期不改变原约定时间 ' + stamp(first.expected) + '。'));
      }
    }
    if (delay || action === 'leave') {
      reason = input('text', first.reason || '');
      children.push(field('原因（选填）', reason));
    }
    if (action === 'reset') children.push(note('撤销当前状态，重新等待到场。'));
    var label = action === 'arrive' ? '补录到场' : labels[action];
    modal(label, children, '确认' + label.replace(/^确认/, ''), function () {
      var extra = {};
      if (time) extra.time = time.value;
      if (reason) extra.reason = reason.value.trim();
      apply(action, rows, extra);
    }, action === 'absent' || action === 'reset' || action === 'exclude');
  }
  function correct(r) {
    var actions = ['arrive', 'leave', 'absent'];
    if (data.session.status === 'active') {
      if (waiting(r)) actions.push('delay');
      actions.push('reset', 'adjust', 'exclude');
    }
    modal('调整记录 · ' + r.name, [note('原约 ' + stamp(r.expected) + ' · ' + status(r)[0]),
      bar(actions.map(function (a) { return btn(a === 'arrive' ? '补录到场' : labels[a], function () { edit(a, [r]); }); }))]);
  }
  function nudge(rows) {
    var who = rows.map(function (r) { return '@' + r.name; }).join(' ');
    var text = el('textarea', '', []);
    text.rows = 4;
    var lines = [who + '，大家在等你们啦，预计几点到？',
      '鸽子雷达发现 ' + rows.length + ' 个未归队目标：' + who + '，请报告抵达时间！',
      '集合进度：已到 ' + names(data.records.filter(function (r) { return r.arrived; })) + '。' + who + ' 还没到，方便回个消息吗？',
      '经 DiceVote 精密计算，' + who + ' 仍未抵达。现在是 ' + stamp(data.now) + '，请问已经到哪一步了？'];
    text.value = lines[0];
    var hint = note('只复制文案并记录催促次数，不会自动发到群里。');
    modal('催一下 · ' + rows.length + ' 人', [bar(['普通','鸽子雷达','集合进度','调侃'].map(function (name, i) {
      return btn(name, function () { text.value = lines[i]; });
    })), field('群消息', text), hint], '复制并记录', function () {
      if (!text.value.trim()) return text.focus();
      function fallback() {
        text.focus();
        text.select();
        try { if (document.execCommand('copy')) return copied(); } catch (e) { hint.title = e.message; }
        hint.textContent = '无法自动复制，请手动复制后确认。';
        var b = dialog.querySelector('[type=submit]');
        b.textContent = '已手动复制，记录催促';
        b.type = 'button';
        b.onclick = copied;
      }
      function copied() {
        hint.textContent = '文案已复制，正在记录催促。';
        apply('nudge', rows);
      }
      if (!navigator.clipboard || !navigator.clipboard.writeText) return fallback();
      navigator.clipboard.writeText(text.value).then(copied, fallback);
    });
  }

  function finish(action) {
    var rows = data.records.filter(waiting);
    var msg = action === 'close' ? (rows.length ? '以下 ' + rows.length + ' 人将记为缺席：' + names(rows) : '结束后停止签到。') : '取消后本场不计入统计，并停止签到。';
    modal(labels[action], [note(msg)], labels[action], function () {
      if (JSON.stringify(rows) !== JSON.stringify(data.records.filter(waiting))) return finish(action);
      post({action:action});
    }, true);
  }
  function member(r) {
    var s = data.session, active = s.status === 'active', mine = data.me && r.memberId === data.me;
    var style = status(r), tools = [], info = ['约 ' + stamp(r.expected)];
    if (r.eta) info.push('预计 ' + stamp(r.eta) + ' 到');
    if (r.delays) info.push('延期 ' + r.delays + ' 次');
    if (r.nudges) info.push('已催 ' + r.nudges + ' 次' + (r.lastNudge ? '，上次 ' + stamp(r.lastNudge) : ''));
    if (r.reason) info.push(r.reason);
    var row = el('div', 'at-row', []);
    if (data.admin && active && waiting(r)) {
      var check = input('checkbox', '');
      check.required = false;
      check.checked = !!picked[r.id];
      check.setAttribute('aria-label', '选择 ' + r.name);
      check.onchange = function () { picked[r.id] = check.checked; updateBatch(); };
      row.appendChild(check);
    }
    row.appendChild(el('div', 'at-person', [bar([el('strong', '', [r.name + (mine ? '（我）' : '')]), el('b', style[1], [style[0]])]), note(info.join(' · '))]));
    if (active && waiting(r)) {
      if (mine || data.admin) {
        if (data.admin || data.now >= r.expected - s.early * 60) {
          tools.push(btn(mine ? '我到了' : '标记到场', function () { apply('arrive', [r]); }, mine ? 'at-primary' : ''));
        } else tools.push(note(stamp(r.expected - s.early * 60) + ' 可签到'));
      }
      if (mine) tools.push(btn('晚点到', function () { edit('delay', [r]); }), btn('今天来不了', function () { edit('leave', [r]); }));
      if (data.admin && canNudge(r)) tools.push(btn('催一下', function () { nudge([r]); }, 'at-warn'));
    }
    if (data.admin && s.status !== 'cancelled') tools.push(btn('调整', function () { correct(r); }));
    if (tools.length) row.appendChild(bar(tools));
    return row;
  }
  function updateBatch() {
    var box = board.querySelector('.at-batch');
    if (!box) return;
    var rows = data.records.filter(function (r) { return waiting(r) && picked[r.id]; });
    var targets = (rows.length ? rows : data.records).filter(canNudge);
    box.textContent = '';
    if (rows.length) box.appendChild(btn('批量到场 · ' + rows.length, function () {
      modal('批量标记到场', [note(names(rows))], '确认到场', function () { apply('arrive', rows); });
    }, 'at-primary'));
    if (targets.length) box.appendChild(btn('催促' + (rows.length ? '所选' : '超时成员') + ' · ' + targets.length, function () { nudge(targets); }));
  }
  function events(open) {
    var list = data.events || [], byId = {};
    data.records.forEach(function (r) { byId[r.id] = r; });
    var log = el('details', 'at-log', [el('summary', '', ['操作流水 · ' + list.length])]);
    log.open = open;
    list.forEach(function (e) {
      var r = byId[e.recordId];
      var line = bar([note(stamp(e.at) + ' · ' + e.actor), el('strong', '', [(labels[e.action] || e.action) + (r ? ' · ' + r.name : '')]), note(e.detail || '')]);
      if (r && data.session.status !== 'cancelled') line.appendChild(btn('纠错', function () { correct(r); }));
      log.appendChild(line);
    });
    return log;
  }
  function paint() {
    var s = data.session, rows = data.records.slice(), tools = [], active = s && s.status === 'active';
    var open = !!board.querySelector('.at-log[open]');
    board.textContent = '';
    root.hidden = !s && !data.admin;
    if (root.hidden) return;
    if (data.admin && (!s || s.status !== 'closed')) tools.push(btn(active ? '调整集合' : '发起集合', settings, active ? '' : 'at-primary'));
    if (data.admin && data.members.length && data.candidates.length) tools.push(btn('关联历史成员', linkMember));
    if (data.admin && s && s.status === 'closed') tools.push(btn(s.public ? '关闭档案共享' : '开放档案与榜单', function () {
      modal('档案共享', [note(s.public ? '关闭后本场受邀成员只看到本人档案。' : '本场受邀成员将可查看全员历史档案与榜单。')], '确认', function () { post({action:'share', public:!s.public}); });
    }));
    if (data.admin && active) tools.push(btn('同步名单', function () { post({action:'sync'}); }));
    board.appendChild(el('div', 'panel-head', [el('h2', '', ['集合' + (s ? ' · ' + stamp(s.start) : '')]), bar(tools)]));
    if (!s) return board.appendChild(note('选定开玩时间后，按群友填写的空闲时段生成集合名单。'));
    var arrived = rows.filter(function (r) { return r.status === 'arrived'; }).length;
    var leave = rows.filter(function (r) { return r.status === 'leave'; }).length;
    var total = rows.length - leave;
    var heading = [el('strong', '', [active ? '已到 ' + arrived + ' / ' + total : s.status === 'closed' ? '已结束 · 到场 ' + arrived + ' / ' + total : '已取消'])];
    if (s.game) heading.push(el('strong', '', [s.game]));
    heading.push(note((active ? '待到 ' + rows.filter(waiting).length + ' · ' : '') + '请假 ' + leave + ' · 宽限 ' + s.grace + ' 分钟'));
    board.appendChild(bar(heading));
    if (active && total) {
      var progress = el('progress', '', []);
      progress.max = total;
      progress.value = arrived;
      progress.setAttribute('aria-label', '到场进度');
      board.appendChild(progress);
    }
    if (active && data.admin) board.appendChild(el('div', 'at-bar at-batch', []));
    if (!rows.length) board.appendChild(note('暂无符合时间的群友。'));
    rows.sort(function (a,b) { return Number(waiting(b)) - Number(waiting(a)) || a.expected - b.expected; });
    rows.forEach(function (r) {
      if (!waiting(r)) delete picked[r.id];
      board.appendChild(member(r));
    });
    updateBatch();
    if (data.admin && active) board.appendChild(bar([btn('结束集合', function () { finish('close'); }), btn('取消集合', function () { finish('cancel'); }, 'at-danger')]));
    if (data.admin && active) data.excluded.forEach(function (r) {
      board.appendChild(bar([note(r.name + ' · 未参与'), btn('恢复到名单', function () { post({action:'reset', ids:[r.id]}); })]));
    });
    if (data.admin) board.appendChild(events(open));
  }
  function render(next, sender) {
    var node = document.getElementById('attendance');
    if (!node) return;
    if (node !== root) {
      root = node;
      root.classList.add('panel');
      board = el('div', 'at-board', []);
      dialog = el('dialog', 'at-dialog', []);
      dialog.oncancel = function (e) { if (busy) e.preventDefault(); };
      root.appendChild(board);
      root.appendChild(dialog);
      snapshot = null;
    }
    if (!next || !data || next.admin !== data.admin || next.me !== data.me || next.date !== data.date ||
      (next.session && next.session.id) !== (data.session && data.session.id)) {
      if (dialog.open) dialog.close();
      picked = {};
    }
    data = next;
    send = sender;
    if (!data) { root.hidden = true; snapshot = null; board.textContent = ''; return; }
    // 仅时间变化时，跨分钟或跨操作阈值才重新生成名单。
    var key = JSON.stringify([data.admin, data.me, data.date, data.session, data.records, data.events, data.candidates, data.members,
      data.session && data.records.filter(waiting).map(function (r) {
        return [status(r), canNudge(r), data.now >= r.expected - data.session.early * 60];
      })]);
    if (snapshot !== key) { paint(); snapshot = key; }
  }
  global.DiceAttendance = {render:render};
})(window);
