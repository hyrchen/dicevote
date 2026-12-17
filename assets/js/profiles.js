(function () {
  'use strict';

  var labels = { onTime: '准时', late: '迟到', leave: '请假', absent: '缺席' };
  var periods = { all: '全部历史', month: '本月', '30': '近 30 天' };
  var metrics = {
    streak: ['全勤战神', '最长连续到场', ' 场'],
    punctuality: ['守时之王', '准时率', '%'],
    attendance: ['靠谱搭子', '到场率', '%'],
    early: ['先锋队员', '提前到场', ' 次'],
    absent: ['鸽王之王', '确认缺席', ' 次'],
    average: ['姗姗来迟', '平均迟到', ' 分钟'],
    minutes: ['时间黑洞', '累计迟到', ' 分钟'],
    gain: ['浪子回头', '准时率提升', ' 个百分点']
  };
  var metric = 'streak', selected, viewer;

  function el(parent, tag, cls, text) {
    var node = document.createElement(tag);
    if (cls) node.className = cls;
    if (text != null) node.textContent = text;
    parent.appendChild(node);
    return node;
  }

  function picker(parent, label, options, value) {
    var select = el(parent, 'select', 'pf-select');
    select.setAttribute('aria-label', label);
    Object.keys(options).forEach(function (key) {
      el(select, 'option', '', options[key]).value = key;
    });
    select.value = value;
    return select;
  }

  function times(parent, person, limit) {
    var keys = Object.keys(person.slots);
    if (!keys.length) return false;
    var row = el(parent, 'div', 'pf-times');
    el(row, 'span', '', '近 30 天实际到场' + (keys.length > limit ? ' · 最常见的 ' + limit + ' 个时段' : ''));
    keys.slice(0, limit).forEach(function (slot) {
      var item = el(row, 'b', 'num', slot + ' · ' + person.slots[slot] + ' 次');
      item.style.setProperty('--share', (100 * person.slots[slot] / person.slots[keys[0]]) + '%');
    });
    return true;
  }

  function value(n, unit) {
    return n == null ? '—' : n + (unit || '');
  }

  function profile(box, person, opened) {
    box.textContent = '';
    var s = person.stats;
    // 仅用有效赴约记录授予称号，避免一场定性。
    if (s.valid >= 5) {
      var title = s.onTime === s.valid ? '人形原子钟' : s.absent >= 3 ? '职业养鸽人' :
        s.delays >= 5 ? '马上就到' : s.streak >= 5 ? '全勤搭子' : s.late >= 3 ? '踩点艺术家' : '常驻队友';
      el(box, 'p', 'pf-times', '称号 · ' + title);
    }
    var stats = el(box, 'dl', 'pf-stats num');
    function stat(label, text) {
      var item = el(stats, 'div');
      el(item, 'dt', '', label);
      el(item, 'dd', '', text);
    }
    stat('到场率', value(s.attendance, '%'));
    stat('准时率', value(s.punctuality, '%'));
    stat('累计约定', s.total + ' 场');
    stat('最长连到', s.streak + ' 场');
    var summary = el(box, 'div', 'pf-summary');
    Object.keys(labels).forEach(function (key) {
      el(summary, 'span', 'pf-' + key, labels[key] + ' ' + s[key] + ' 次');
    });
    el(box, 'p', 'pf-note', '请假不计入到场率和准时率。' + (s.late ?
      '迟到共 ' + s.minutes + ' 分钟，平均 ' + s.average + ' 分钟，最长 ' + s.longest + ' 分钟。' : ''));
    if (!times(box, person, 48)) el(box, 'p', 'pf-note', '近 30 天没有到场记录。');
    var recent = el(box, 'div', 'pf-last');
    el(recent, 'span', '', '最近 ' + Math.min(person.history.length, 10) + ' 场');
    person.history.slice(0, 10).forEach(function (item) {
      var mark = el(recent, 'span', 'pf-' + item.status, labels[item.status]);
      mark.title = item.date + ' · ' + item.game;
    });
    var details = el(box, 'details', 'pf-details');
    el(details, 'summary', '', '全部赴约记录（' + s.total + '）');
    function populate() {
      if (!details.open || details.children.length > 1) return;
      person.history.forEach(function (item) {
        var row = el(details, 'div', 'pf-record num');
        el(row, 'span', 'pf-note', item.date);
        el(row, 'b', '', item.game || '未定游戏');
        el(row, 'span', '', '约定 ' + item.expected + ' · 到场 ' + item.arrived +
          (item.delays ? ' · 延期 ' + item.delays + ' 次，预计 ' + item.eta : ''));
        el(row, 'b', 'pf-' + item.status, labels[item.status] + (item.lateMinutes ? ' ' + item.lateMinutes + ' 分钟' : ''));
      });
    }
    details.ontoggle = populate;
    details.open = opened;
    populate();
  }

  function board(parent, data, people, load) {
    var section = el(parent, 'section', 'panel');
    var head = el(section, 'div', 'panel-head');
    el(head, 'h2', '', '赴约榜');
    var tools = el(head, 'div', 'pf-tools');
    var names = {};
    Object.keys(metrics).forEach(function (key) { names[key] = metrics[key][0]; });
    var kind = picker(tools, '榜单', names, metric);
    var period = picker(tools, '排行时间', periods, data.period);
    var error = el(section, 'p', 'pf-absent');
    error.setAttribute('role', 'alert');
    period.onchange = function () {
      var next = period.value;
      period.disabled = true;
      error.textContent = '';
      Promise.resolve().then(function () { return load(next); }).catch(function () {
        period.value = data.period;
        period.disabled = false;
        error.textContent = '榜单加载失败，请重新选择时间。';
      });
    };
    var list = el(section, 'div', 'pf-box');
    function draw() {
      list.textContent = '';
      var def = metrics[metric];
      var rule = '';
      if (metric === 'attendance' || metric === 'punctuality') rule = ' · 至少 5 场，除去请假';
      if (metric === 'gain') rule = ' · 最近 5 场对比前 5 场，除去请假';
      if (metric === 'average') rule = ' · 仅计算迟到场次';
      el(list, 'p', 'pf-note', def[1] + rule);
      var ids = data.boards[metric];
      if (!ids.length) el(list, 'p', 'empty', '这段时间还没有人上榜。');
      var prev, place;
      ids.forEach(function (id, index) {
        var person = people[id], stats = person.rank || person.stats;
        var score = stats[metric];
        if (score !== prev) place = index + 1;
        prev = score;
        var row = el(list, 'div', 'pf-rank num');
        el(row, 'b', place === 1 ? 'pf-first' : '', place);
        el(row, 'span', '', person.name + (id === data.me ? '（我）' : ''));
        el(row, 'b', '', score + def[2]);
      });
    }
    kind.onchange = function () { metric = kind.value; draw(); };
    draw();
  }

  function render(data, load) {
    var root = document.getElementById('profiles');
    var people = {}, names = {};
    data.people.forEach(function (person) {
      people[person.id] = person;
      names[person.id] = person.name + (person.id === data.me ? '（我）' : '');
    });
    if (!root) return;
    var opened = viewer === data.me && !!root.querySelector('.pf-details[open]');
    if (viewer !== data.me || !people[selected]) selected = people[data.me] ? data.me : (data.people[0] || {}).id;
    viewer = data.me;
    root.textContent = '';
    root.hidden = false;
    var section = el(root, 'section', 'panel');
    var head = el(section, 'div', 'panel-head');
    el(head, 'h2', '', '赴约档案');
    if (!data.people.length) {
      el(section, 'p', 'empty', '还没有已结算的赴约记录。');
      return;
    }
    var box = el(section, 'div', 'pf-box');
    if (data.all && data.people.length > 1) {
      var member = picker(head, '查看群友档案', names, selected);
      member.onchange = function () { selected = Number(member.value); profile(box, people[selected], false); };
    } else {
      el(head, 'b', '', names[selected]);
    }
    profile(box, people[selected], opened);
    if (data.all) board(root, data, people, load);
  }

  function recent(person) {
    var node = document.getElementById('recentTimes');
    node.textContent = '';
    node.hidden = false;
    if (!times(node, person, 3)) el(node, 'p', 'pf-note', '近 30 天暂无已结算的到场记录。');
  }
  window.DiceProfiles = { render: render, recent: recent };
})();
