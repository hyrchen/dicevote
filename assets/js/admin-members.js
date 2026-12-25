/* 成员后台：只有切换到成员页才读取名单。 */
window.DiceAdminMembers = function (options) {
  'use strict';
  const { request, button, askConfirm } = options;
  const $ = id => document.getElementById('member' + id);
  const add = document.getElementById('addMember');
  const retry = document.getElementById('retryMembers');
  const dialog = $('Dialog'), form = $('Form'), submit = document.getElementById('saveMember');
  const cancel = document.getElementById('cancelMember');
  const shareToggle = document.getElementById('memberShareEnabled');
  const titles = { create: '新增成员', update: '编辑成员', reset_pin: '重置 PIN', link: '关联注册账号' };
  const label = m => m.name + '（' + m.code + '）';
  let members = [], action, target, busy = false;

  function render() {
    const text = $('Search').value.trim().toLowerCase(), filter = $('Filter').value;
    const rows = $('Rows');
    rows.replaceChildren();
    $('Count').textContent = '共 ' + members.length + ' 人 · 已注册 ' + members.filter(m => m.registered).length + ' · 待认领 ' + members.filter(m => !m.registered).length;
    for (const m of members) {
      if (filter === 'disabled' ? m.enabled : filter === 'registered' ? !m.registered : filter === 'unregistered' ? m.registered : false) continue;
      if (![m.name, m.code, m.last_name].some(v => String(v || '').toLowerCase().includes(text))) continue;
      const alias = m.last_name && m.last_name !== m.name ? ' · 最近昵称 ' + m.last_name : '';
      const person = UI.el('div', { class: 'member-person' }, [UI.el('strong', { text: m.name }),
        UI.el('p', { class: 'hint', text: m.code + alias })]);
      const tools = UI.el('div', { class: 'member-tools' });
      function tool(key, title) {
        const btn = button(title, 'btn-quiet', () => edit(key, m));
        btn.setAttribute('aria-label', title + ' · ' + m.name);
        tools.append(btn);
      }
      tool('update', '编辑');
      tool('reset_pin', '重置 PIN');
      if (m.enabled && !m.registered) tool('link', '关联账号');
      rows.append(UI.el('div', { class: 'member-row' }, [person,
        UI.el('span', { class: m.enabled ? '' : 'member-off', text: (m.registered ? '已注册' : '待认领') + (m.enabled ? '' : ' · 已禁用') }),
        UI.el('span', { class: 'state', text: '投票 ' + m.count + ' 次' }), tools]));
    }
    $('Status').textContent = !members.length ? '还没有成员。可预建成员，或等待群友注册。' :
      rows.childElementCount ? '显示 ' + rows.childElementCount + ' / ' + members.length + ' 人' : '没有匹配的成员，请更换搜索词或筛选条件。';
  }

  function receive(data) {
    if (!Array.isArray(data.members)) throw new Error('未收到成员列表，请刷新核对。');
    members = data.members;
    shareToggle.checked = !!data.share_profiles;
    render();
  }
  function load() {
    if (busy) return;
    busy = true;
    retry.hidden = true;
    add.disabled = $('Filter').disabled = $('Search').disabled = shareToggle.disabled = true;
    $('Rows').replaceChildren();
    $('Count').textContent = '';
    $('Status').textContent = '正在读取成员…';
    request({ action: 'list' }).then(receive).then(() => {
      add.disabled = $('Filter').disabled = $('Search').disabled = shareToggle.disabled = false;
    }).catch(err => {
      $('Status').textContent = err.message;
      retry.hidden = false;
    }).finally(() => { busy = false; });
  }

  function edit(mode, member) {
    if (busy) return;
    action = mode;
    target = member;
    form.reset();
    $('Error').textContent = '';
    $('Title').textContent = titles[mode] + (member ? ' · ' + label(member) : '');
    const details = mode === 'create' || mode === 'update';
    for (const [key, show] of Object.entries({ Name: details, Enabled: mode === 'update',
      Pin: mode === 'create' || mode === 'reset_pin', Source: mode === 'link' })) {
      $(key).disabled = $(key).parentElement.hidden = !show;
    }
    $('Name').value = member ? member.name : '';
    $('Enabled').value = member && !member.enabled ? 'no' : 'yes';
    $('Hint').textContent = {
      create: '新增一名待认领成员，并设置认领用的 PIN。请将账号名和 PIN 私下交给本人。',
      update: '禁用后该成员无法登录或参与；已有投票与档案保留。',
      reset_pin: '保存后旧 PIN 失效，请将新 PIN 私下交给本人。',
      link: '保留此预建成员的编号和档案，登录 PIN 改用所选注册账号的 PIN。请核实两者属于同一人。'
    }[mode];
    submit.disabled = false;
    submit.textContent = mode === 'update' ? '保存修改' : mode === 'link' ? '核对关联' : titles[mode];
    if (mode === 'link') {
      const source = $('Source');
      source.replaceChildren(new Option('请选择注册账号', ''));
      for (const m of members) {
        if (m.registered && m.enabled && m.code !== member.code) source.add(new Option(label(m), m.code));
      }
      if (source.options.length === 1) {
        $('Hint').textContent = '暂无可关联的已启用注册账号。';
        submit.disabled = true;
      }
    }
    UI.openModal(dialog);
  }

  function save(body) {
    if (busy) return;
    busy = true;
    form.inert = submit.disabled = cancel.disabled = true;
    request(body).then(receive).then(() => {
      dialog.close();
      UI.toast(titles[body.action] + '成功');
    }).catch(err => {
      $('Error').textContent = err.message;
      $('Error').scrollIntoView({ block: 'nearest' });
    }).finally(() => { form.inert = submit.disabled = cancel.disabled = busy = false; });
  }
  form.onsubmit = event => {
    event.preventDefault();
    if (busy) return;
    $('Error').textContent = '';
    const body = { action };
    if (target) body.code = target.code;
    if (!$('Name').disabled) {
      body.name = $('Name').value.trim();
      if (!body.name || Array.from(body.name).length > 12) {
        $('Error').textContent = '账号名需为 1 到 12 个字。';
        return $('Name').focus();
      }
    }
    if (!$('Pin').disabled) body.pin = $('Pin').value;
    if (action === 'update') body.enabled = $('Enabled').value === 'yes';
    if (action === 'link') {
      const source = members.find(m => String(m.code) === $('Source').value && m.registered && m.enabled);
      if (!source) return;
      body.source = source.code;
      return askConfirm('确认将注册账号「' + label(source) + '」关联到预建成员「' + label(target) + '」？保留预建成员的编号和档案，采用注册账号的 PIN。原注册账号将被合并删除，双方需重新登录。', () => save(body));
    }
    if (action === 'reset_pin') return askConfirm('确认重置「' + label(target) + '」的 PIN？旧 PIN 将失效。', () => save(body));
    if (action === 'update' && target.enabled && !body.enabled) return askConfirm('确认禁用「' + label(target) + '」？该成员将无法登录或参与。', () => save(body));
    save(body);
  };
  dialog.oncancel = e => { if (busy) e.preventDefault(); };
  dialog.onclose = () => { $('Pin').value = ''; };
  cancel.onclick = () => dialog.close();
  add.onclick = () => edit('create');
  shareToggle.onchange = () => {
    if (busy) return;
    busy = true;
    shareToggle.disabled = true;
    const next = shareToggle.checked;
    request({ action: 'share_profiles', enabled: next }).then(receive).then(() => {
      shareToggle.disabled = false;
      UI.toast(next ? '已向所有成员开放档案与榜单' : '已关闭档案共享');
    }).catch(err => {
      shareToggle.checked = !next;
      shareToggle.disabled = false;
      UI.toast(err.message, { bad: true });
    }).finally(() => { busy = false; });
  };
  $('Search').oninput = $('Filter').onchange = render;
  retry.onclick = load;
  return load;
};
