/* 集合与结果页共用刷新节奏，私人档案由个人中心加载。 */
(function (global) {
  'use strict';
  var current, fetching = false, writing = false, serial = 0;
  var failed = false, anchored = false;

  function error(err) {
    var dialog = document.querySelector('#attendance dialog[open] form');
    if (!dialog) return UI.toast(err.message, {bad:true});
    var alert = dialog.querySelector('[role=alert]') || UI.el('p', {role:'alert', 'class':'at-danger'});
    alert.textContent = err.message;
    dialog.appendChild(alert);
  }
  function receive(data) {
    current = data;
    var s = data.session;
    global.DiceAttendance.render(data, send);
    if (!anchored && location.hash === '#attendance' && (s || data.admin)) {
      anchored = true;
      document.getElementById('attendance').scrollIntoView();
    }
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
