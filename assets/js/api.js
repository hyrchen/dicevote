/* ============================================================
   接口封装 + 本机身份

   身份按「哪一天 + 哪种票」分开存：
     dicevote_token:2026-12-12:inv   受邀
     dicevote_token:2026-12-12:gst   普通
   所以一个浏览器可以同时是 12/12 的受邀者、12/13 的普通人，
   甚至同一天开两个标签，一个受邀一个普通，互不覆盖。

   权限只由链接给：inv- 开头的就是受邀，gst- 开头的就是普通。
   链接被后台重置之后（令牌对不上），才退回本机存过的身份，
   已经领过票的人不会被赶出去。
   ============================================================ */
(function (global) {
  'use strict';

  var BOOT = global.DICEVOTE_BOOT || {};
  var DATE = BOOT.date || '';
  var LINK = BOOT.token || '';
  var LINK_KIND = LINK.indexOf('inv-') === 0 ? 'inv' : (LINK.indexOf('gst-') === 0 ? 'gst' : '');

  /** 当前用的身份槽：inv / gst。链接失效时由本机存的令牌决定。 */
  var kind = LINK_KIND;

  function readStore(base, slot) {
    try { return localStorage.getItem(base + ':' + DATE + ':' + slot) || ''; } catch (e) { return ''; }
  }
  function writeStore(base, value) {
    if (!kind) return;
    try {
      var key = base + ':' + DATE + ':' + kind;
      if (value) localStorage.setItem(key, value);
      else localStorage.removeItem(key);
    } catch (e) { /* 隐私模式下存不了，本页照常用 */ }
  }

  // 令牌：先按链接给的身份找；链接失效就两个槽都试一遍
  var token = '';
  var slots = LINK_KIND ? [LINK_KIND] : ['inv', 'gst'];
  for (var i = 0; i < slots.length && !token; i++) {
    token = readStore('dicevote_token', slots[i]);
    if (token) kind = slots[i];
  }

  function setToken(value) {
    token = value || '';
    writeStore('dicevote_token', token);
  }

  /** 走到第几步，也是按日期和身份分开记，换一场不会串 */
  function progress() {
    return kind ? readStore('dicevote_progress', kind) : '';
  }
  function setProgress(value) {
    writeStore('dicevote_progress', value);
  }

  /** 给 vote.js 用：同一场、同一身份下的草稿键 */
  function scope(base) {
    return base + ':' + DATE + ':' + (kind || 'none');
  }

  function apiUrl(path) {
    var query = [];
    if (DATE) query.push('d=' + encodeURIComponent(DATE));
    if (LINK) query.push('t=' + encodeURIComponent(LINK));
    return '/api/' + path + (query.length ? '?' + query.join('&') : '');
  }

  function request(path, body, method) {
    var headers = { 'Accept': 'application/json' };
    if (token) headers['X-DICEVOTE-Token'] = token;

    var init = { method: method || 'POST', headers: headers, cache: 'no-store' };
    if (init.method !== 'GET') {
      headers['Content-Type'] = 'application/json';
      init.body = JSON.stringify(body || {});
    }

    return fetch(apiUrl(path), init).then(function (res) {
      return res.text().then(function (text) {
        var data = null;
        try { data = JSON.parse(text); } catch (e) { data = null; }
        if (!res.ok || !data || data.ok === false) {
          var err = new Error((data && data.message) || '服务器没响应，刷新再试。');
          err.code = (data && data.error) || 'HTTP_' + res.status;
          throw err;
        }
        return data;
      });
    });
  }

  global.API = {
    state: function () { return request('state.php', null, 'GET'); },
    join: function (name) {
      return request('join.php', { name: name }).then(function (data) {
        if (data.token) {
          // 按服务端认定的票种入槽，链接和票种永远一致
          kind = data.me && data.me.kind === 'guest' ? 'gst' : 'inv';
          setToken(data.token);
        }
        return data;
      });
    },
    setup: function (excluded, favorites) {
      return request('setup.php', { excluded: excluded, favorites: favorites });
    },
    favorites: function (list) { return request('favorites.php', { favorites: list }); },
    draw: function (again) { return request('draw.php', { again: again ? 1 : 0 }); },
    saveFree: function (slots) { return request('free.php', { slots: slots }); },
    rename: function (name) { return request('rename.php', { name: name }); },
    prices: function () { return request('prices.php', null, 'GET'); },
    progress: progress,
    setProgress: setProgress,
    scope: scope
  };
})(window);
