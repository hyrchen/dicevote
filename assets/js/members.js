(function (global) {
  'use strict';
  function get(key) { return document.getElementById('member' + key); }
  var top = get('Button'), dialog = get('Dialog'), form = get('Form'), center = get('Center');
  var me = null, members = [], mode, chosen, busy = false, loaded = false;
  var identity = get('Identity'), pin = get('Pin'), next = get('New'), submit = get('Submit');
  var labels = {login:'登录',register:'注册账号',choose:'选择成员',logout:'退出登录',change_pin:'修改 PIN'};
  function post(path, data) {
    return fetch('/api/' + path + '.php', {method:'POST', cache:'no-store', headers:{'Content-Type':'application/json'}, body:JSON.stringify(data)})
      .then(function (res) {
        return res.json().then(function (result) {
          if (!res.ok || !result || result.ok === false) throw new Error(result && result.message || '请求失败，请重试。');
          return result;
        });
      });
  }
  function fail(text, field) {
    get('Error').textContent = text;
    get('Error').hidden = false;
    if (field) field.focus();
  }
  function selectCore(c) {
    chosen = c;
    pin.value = '';
    get('Error').hidden = true;
    get('PinField').hidden = submit.hidden = false;
    get('Hint').textContent = c.registered ? '以「' + c.name + '」登录。' : '输入管理员给你的 PIN，认领「' + c.name + '」后请及时更改。';
    submit.textContent = c.registered ? '登录' : '认领并登录';
    Array.prototype.forEach.call(get('Cores').children, function (b) { b.setAttribute('aria-pressed', String(b.value === String(c.code))); });
    pin.focus();
  }
  function showCores(code) {
    var box = get('Cores');
    box.textContent = '';
    get('Hint').textContent = !loaded ? '正在加载名单…' : members.length ? '选择自己的名字，再输入 PIN。' : '暂无成员，可先用注册账号，或联系管理员添加。';
    members.forEach(function (c) {
      var b = document.createElement('button');
      b.type = 'button';
      b.value = c.code;
      b.textContent = c.name + (c.registered ? '' : ' · 待认领');
      b.onclick = function () { selectCore(c); };
      box.appendChild(b);
    });
    if (code) {
      var core = members.filter(function (c) { return c.code === code; })[0];
      if (core) selectCore(core);
      else if (loaded) fail('成员名单有变化，请重新选择。');
    }
  }
  function open(modeName, code) {
    if (busy || !labels[modeName]) return;
    mode = modeName;
    chosen = null;
    form.reset();
    get('Title').textContent = mode === 'login' && me ? '切换账号' : labels[mode];
    get('Hint').textContent = {login:'使用账号名或成员编号登录。',register:'注册后可直接参与全部投票，使用同一 PIN 登录。',logout:'确认在此设备退出「' + (me ? me.name : '') + '」？',change_pin:'修改后，其他设备需要重新登录。'}[mode] || '';
    get('IdentityField').hidden = mode !== 'login' && mode !== 'register';
    get('IdentityField').firstElementChild.textContent = mode === 'register' ? '账号名（1–12 字）' : '账号名或成员编号';
    get('Cores').hidden = mode !== 'choose';
    get('NewField').hidden = mode !== 'change_pin';
    get('PinField').hidden = mode === 'logout' || mode === 'choose';
    get('PinField').firstElementChild.textContent = mode === 'change_pin' ? '当前 PIN' : '6 位数字 PIN';
    pin.autocomplete = mode === 'register' ? 'new-password' : 'current-password';
    get('Error').hidden = true;
    submit.hidden = mode === 'choose';
    submit.textContent = labels[mode];
    get('Modes').hidden = mode === 'logout' || mode === 'change_pin';
    Array.prototype.forEach.call(get('Modes').children, function (b) { b.hidden = b.dataset.member === mode; });
    if (!dialog.open) UI.openModal(dialog);
    if (mode === 'choose') {
      showCores(code);
      if (!loaded) loadState().then(function () { if (mode === 'choose' && dialog.open) showCores(code); }).catch(function (e) { fail(e.message); });
    } else if (!get('IdentityField').hidden) identity.focus();
    else if (mode === 'change_pin') pin.focus();
    else get('Close').focus();
  }
  global.DiceMembers = {open:open};
  get('Close').onclick = function () { dialog.close(); };
  dialog.oncancel = function (event) { if (busy) event.preventDefault(); };
  dialog.onclose = function () { form.reset(); };
  Array.prototype.forEach.call(document.querySelectorAll('[data-member]'), function (b) {
    b.onclick = function () { open(b.dataset.member); };
  });
  form.onsubmit = function (e) {
    e.preventDefault();
    if (busy || submit.hidden) return;
    var payload = {action:mode === 'choose' ? 'login' : mode};
    var name = identity.value.trim();
    if (mode === 'register') {
      if (!name || Array.from(name).length > 12) return fail('账号名请填写 1 到 12 个字。',identity);
      payload.name = name;
    }
    if (payload.action === 'login') {
      payload.identity = chosen ? chosen.code : name;
      if (!payload.identity) return fail('请输入账号名或成员编号。',identity);
    }
    if (mode !== 'logout') {
      if (!/^\d{6}$/.test(pin.value)) return fail('请输入 6 位数字 PIN。',pin);
      payload.pin = pin.value;
    }
    if (mode === 'change_pin') {
      if (!/^\d{6}$/.test(next.value) || next.value === pin.value) return fail('请输入不同于原 PIN 的 6 位数字。',next);
      payload.newPin = next.value;
    }
    get('Error').hidden = true;
    var label = submit.textContent;
    submit.textContent = '提交中…';
    busy = true;
    form.inert = true;
    post('members',payload).then(function () { location.reload(); }).catch(function (err) {
      form.inert = busy = false;
      submit.textContent = label;
      fail(err.message);
    });
  };
  function votes(items) {
    var list = get('Votes');
    list.textContent = items.length ? '' : '还没有参与过投票。';
    items.forEach(function (v) {
      var a = document.createElement('a');
      a.className = 'member-vote';
      a.href = '/p/' + encodeURIComponent(v.date) + '/' + encodeURIComponent(v.type) + '/';
      if (typeof v.url === 'string' && v.url.indexOf('/p/') === 0) a.href = v.url;
      var title = document.createElement('strong');
      title.textContent = v.title || {game:'游戏投票',both:'游戏和时间',time:'时间投票'}[v.type];
      var meta = document.createElement('span');
      meta.textContent = v.date + ' · ' + v.name;
      var state = document.createElement('b');
      state.textContent = v.submitted ? '已提交 →' : '未提交 →';
      a.appendChild(title); a.appendChild(meta); a.appendChild(state);
      list.appendChild(a);
    });
  }
  function profile(period) {
    return post('profile',{period:period}).then(function (d) {
      get('Name').textContent = d.me.name;
      get('Info').textContent = '成员编号 ' + d.me.code;
      get('Private').hidden = false;
      var shareNote = get('Share');
      if (shareNote) {
        if (d.admin_view) {
          shareNote.textContent = '管理员视图：始终可查看全员档案与榜单' + (d.shared ? '（已向所有成员开放）' : '（尚未向成员开放）');
        } else {
          shareNote.textContent = d.shared ? '档案共享已开启：可查看全员档案与榜单' : '档案共享未开启：仅本人可见';
        }
        shareNote.hidden = false;
      }
      votes(d.votes);
      if (d.history) global.DiceProfiles.render(d.history,profile);
      else document.getElementById('profiles').hidden = true;
    });
  }
  var request;
  function loadState() {
    if (!request) request = post('members',{action:'state'}).then(function (data) {
      me = data.me;
      members = data.members || [];
      loaded = true;
      top.querySelector('b').textContent = me ? me.name : '登录 / 注册';
      top.title = me ? me.name + ' · 个人中心' : '登录 / 注册';
      top.setAttribute('aria-label',top.title);
      if (!me) top.onclick = function (e) { e.preventDefault(); open('choose'); };
    }).catch(function (err) { request = null; throw err; });
    return request;
  }
  loadState().then(function () {
    if (!center) return;
    if (me) return profile('all');
    get('Guest').hidden = false;
    get('Info').textContent = '登录后查看自己的投票与赴约记录。';
  }).catch(function (err) {
    if (!center) return UI.toast(err.message,{bad:true});
    get('Info').textContent = err.message;
    get('Retry').hidden = false;
    get('Retry').onclick = function () { location.reload(); };
  });
  global.addEventListener('pageshow',function (e) { if (e.persisted) location.reload(); });
})(window);
