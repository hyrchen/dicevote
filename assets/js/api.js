/* 身份、进度和草稿按日期、投票类型、票种隔离。围观链接不读取本机身份。 */
(function (global) {
  'use strict';

  var BOOT = global.DICEVOTE_BOOT || {};
  var DATE = BOOT.date || '';
  var TYPE = BOOT.type || 'both';
  var LINK = BOOT.token || '';
  var LINK_KIND = LINK.indexOf('inv-') === 0 ? 'inv' : (LINK.indexOf('gst-') === 0 ? 'gst' : '');

  function scope(base) {
    return base + ':' + DATE + ':' + TYPE + ':' + (LINK_KIND || 'public');
  }

  function readStore(base) {
    if (!LINK_KIND) return '';
    try { return localStorage.getItem(scope(base)) || ''; }
    catch (e) { console.warn('无法读取投票记录', e); return ''; }
  }

  function writeStore(base, value) {
    if (!LINK_KIND) return;
    try {
      if (value) localStorage.setItem(scope(base), value);
      else localStorage.removeItem(scope(base));
    } catch (e) { console.warn('无法保存投票记录', e); }
  }

  var token = readStore('dicevote_token');

  function progress() {
    return readStore('dicevote_progress');
  }
  function setProgress(value) {
    writeStore('dicevote_progress', value);
  }

  function apiUrl(path) {
    var query = [];
    if (DATE) query.push('d=' + encodeURIComponent(DATE));
    query.push('k=' + encodeURIComponent(TYPE));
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
    publicUrl: location.origin + '/p/' + encodeURIComponent(DATE) + '/' + encodeURIComponent(TYPE) + '/',
    hasLink: !!LINK_KIND,
    state: function () { return request('state.php', null, 'GET'); },
    join: function (name) {
      return request('join.php', { name: name }).then(function (data) {
        if (data.token) {
          token = data.token;
          writeStore('dicevote_token', token);
          writeStore('dicevote_draft', '');
          setProgress('');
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
