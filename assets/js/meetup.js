/* 与结果页共用刷新节奏。档案仅在身份、可见范围或结算结果改变时重新取。 */
(function (global) {
  'use strict';
  var current, fetching = false, writing = false, serial = 0, historySerial = 0;
  var historyKey = '', period = 'all', failed = false, anchored = false;

  function error(err) {
    var dialog = document.querySelector('#attendance dialog[open] form');
    if (!dialog) return UI.toast(err.message, {bad:true});
    var alert = dialog.querySelector('[role=alert]') || UI.el('p', {role:'alert', 'class':'at-danger'});
    alert.textContent = err.message;
    dialog.appendChild(alert);
  }
  function history(next) {
    var seq = ++historySerial;
    return API.attendance({action:'history', period:next}).then(function (data) {
      if (seq !== historySerial) return;
      period = next;
      global.DiceProfiles.render(data, history);
    });
  }
  function receive(data) {
    current = data;
    var s = data.session;
    global.DiceAttendance.render(data, send);
    if (!anchored && location.hash === '#attendance' && (s || data.admin)) {
      anchored = true;
      document.getElementById('attendance').scrollIntoView();
    }
    var key = [data.me,data.admin,s && s.id,s && s.public,s && s.status,s && s.status === 'closed' && s.revision].join(':');
    if (historyKey === key) return;
    historyKey = key;
    ++historySerial;
    document.getElementById('profiles').hidden = true;
    if (data.admin || data.me) history(period).catch(function (err) { historyKey = ''; error(err); });
  }
  function send(body) {
    var s = current.session;
    body.sessionId = s ? s.id : 0;
    body.revision = s ? s.revision : 0;
    ++serial;
    writing = true;
    return API.attendance(body).then(function (data) {
      writing = false;
      receive(data);
    }, function (err) {
      writing = false;
      error(err);
      refresh();
      throw err;
    });
  }
  function refresh() {
    if (fetching || writing) return;
    var seq = ++serial;
    fetching = true;
    API.attendance({action:'view'}).then(function (data) {
      fetching = false;
      if (seq !== serial) return;
      failed = false;
      receive(data);
    }).catch(function (err) {
      fetching = false;
      if (!failed) error(err);
      failed = true;
    });
  }
  function recent() {
    API.attendance({action:'recent'}).then(global.DiceProfiles.recent).catch(error);
  }
  global.DiceMeetup = {refresh:refresh, recent:recent};
})(window);
