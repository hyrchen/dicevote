/* ============================================================
   小工具：DOM、提示条、数字滚动、纸屑
   ============================================================ */
(function (global) {
  'use strict';

  function $(sel, root) { return (root || document).querySelector(sel); }
  function $$(sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); }

  function el(tag, attrs, children) {
    var node = document.createElement(tag);
    if (attrs) {
      Object.keys(attrs).forEach(function (key) {
        var value = attrs[key];
        if (value === null || value === undefined || value === false) return;
        if (key === 'class') node.className = value;
        else if (key === 'text') node.textContent = value;
        else if (key === 'html') node.innerHTML = value;
        else node.setAttribute(key, value === true ? '' : String(value));
      });
    }
    (children || []).forEach(function (child) {
      if (child === null || child === undefined) return;
      node.appendChild(typeof child === 'string' ? document.createTextNode(child) : child);
    });
    return node;
  }

  function clear(node) {
    while (node && node.firstChild) node.removeChild(node.firstChild);
  }

  function reduced() {
    return !!(global.matchMedia && global.matchMedia('(prefers-reduced-motion: reduce)').matches);
  }

  /**
   * 全站统一的提示，永远出现在刚操作的那个按钮下面。
   * 弹层打开时挪进弹层里：弹层在 top layer，页面上的固定定位元素永远盖不过它；
   * 弹层关闭时挪回页面，不然提示会跟着弹层一起消失。
   */
  var toastTimer = 0;
  var lastTrigger = null;

  // 记下最近一次操作的按钮，提示就贴在它下面
  function rememberTrigger(event) {
    var node = event.target;
    if (!node || !node.closest) return;
    var hit = node.closest('button, a[href]');
    if (hit) lastTrigger = hit;
  }
  document.addEventListener('pointerdown', rememberTrigger, true);
  document.addEventListener('click', rememberTrigger, true);
  document.addEventListener('submit', function (event) {
    if (event.submitter) lastTrigger = event.submitter;
  }, true);

  /** 贴在触发它的按钮正下方；没有按钮可贴（页面刚打开就报错）就留在屏幕底边 */
  function placeToast(node, dialog, anchor) {
    node.style.top = '';
    node.style.left = '';
    node.style.bottom = '';

    // 弹层里由 CSS 贴在弹层下沿
    if (dialog) return;

    var trigger = anchor || lastTrigger;
    if (!trigger || !trigger.isConnected || trigger.offsetParent === null) return;

    // 先量宽高再定位；top 和 bottom 不能同时有值，否则会被拉满
    node.style.left = '0px';
    node.style.bottom = 'auto';
    var w = node.offsetWidth;
    var h = node.offsetHeight;
    var margin = 8;
    var box = trigger.getBoundingClientRect();

    var top = box.bottom + 10;
    if (top + h > window.innerHeight - margin) {
      top = Math.max(margin, window.innerHeight - h - margin);
    }
    var half = w / 2;
    var center = Math.max(half + margin, Math.min(box.left + box.width / 2, window.innerWidth - half - margin));

    node.style.top = Math.round(top) + 'px';
    node.style.left = Math.round(center) + 'px';
  }

  function toast(message, options) {
    var node = $('#toast');
    if (!node) return;

    var opts = options || {};
    var dialog = document.querySelector('dialog[open]');
    var host = dialog || document.body;
    if (node.parentNode !== host) host.appendChild(node);

    node.textContent = message;
    node.dataset.tone = opts.bad ? 'bad' : 'ok';
    node.dataset.show = '1';
    placeToast(node, dialog, opts.anchor);

    clearTimeout(toastTimer);
    toastTimer = setTimeout(function () {
      node.dataset.show = '0';
    }, opts.ms || 2800);
  }

  document.addEventListener('close', function () {
    var node = $('#toast');
    if (!node || node.parentNode === document.body) return;
    document.body.appendChild(node);
    placeToast(node, null, null);
  }, true);

  // 浏览器不允许页面在用户没碰过屏幕时震动，等第一次操作之后才放开
  var touched = false;
  ['pointerdown', 'keydown', 'touchstart'].forEach(function (name) {
    document.addEventListener(name, function () { touched = true; }, { once: true, passive: true });
  });

  function vibrate(pattern) {
    if (!touched) return;
    try {
      if (navigator.vibrate) navigator.vibrate(pattern);
    } catch (e) { /* 不支持就算了 */ }
  }

  /** 数字从当前值滚到目标值 */
  function countUp(node, to, duration) {
    if (!node) return;
    var from = parseInt(node.textContent, 10);
    if (isNaN(from)) from = 0;
    if (reduced() || from === to) { node.textContent = String(to); return; }

    var span = duration || 520;
    var start = null;
    function step(ts) {
      if (start === null) start = ts;
      var t = Math.min(1, (ts - start) / span);
      var eased = 1 - Math.pow(1 - t, 3);
      node.textContent = String(Math.round(from + (to - from) * eased));
      if (t < 1) node._countRaf = requestAnimationFrame(step);
    }
    cancelAnimationFrame(node._countRaf);
    node._countRaf = requestAnimationFrame(step);
  }

  /** 重新播放一次入场动画 */
  function replay(node, className) {
    if (!node) return;
    node.classList.remove(className || 'view-enter');
    void node.offsetWidth;
    node.classList.add(className || 'view-enter');
  }

  /** 复制到剪贴板，复制不了就把内容显示出来让人自己选 */
  function copy(text) {
    if (navigator.clipboard && navigator.clipboard.writeText) {
      return navigator.clipboard.writeText(text).then(function () {
        toast('链接已复制');
      }, function () {
        toast(text, { ms: 6000 });
      });
    }
    toast(text, { ms: 6000 });
    return Promise.resolve();
  }

  /** 从某个元素中心撒一把纸屑；系统关了动态效果就不撒 */
  function burst(target, count) {
    if (reduced()) return;
    var rect = (target && target.getBoundingClientRect)
      ? target.getBoundingClientRect()
      : { left: window.innerWidth / 2, top: window.innerHeight / 2, width: 0, height: 0 };
    var cx = rect.left + rect.width / 2;
    var cy = rect.top + rect.height / 2;
    var colors = ['#C9F75A', '#F4F1E9', '#9DBF45', '#D9E8A8'];
    var total = count || 22;

    for (var i = 0; i < total; i++) {
      (function (index) {
        var dot = document.createElement('span');
        dot.className = 'fx-dot';
        dot.style.left = cx + 'px';
        dot.style.top = cy + 'px';
        dot.style.background = colors[index % colors.length];
        if (index % 3 === 0) dot.style.borderRadius = '50%';
        document.body.appendChild(dot);

        var angle = -Math.PI / 2 + (Math.random() - 0.5) * 2.3;
        var dist = 70 + Math.random() * 160;
        var dx = Math.cos(angle) * dist;
        var dy = Math.sin(angle) * dist;
        var rot = (Math.random() - 0.5) * 720;

        var anim = dot.animate([
          { transform: 'translate(-50%, -50%) scale(1)', opacity: 1 },
          {
            transform: 'translate(calc(-50% + ' + dx.toFixed(1) + 'px), calc(-50% + ' + dy.toFixed(1) + 'px)) rotate(' + rot.toFixed(0) + 'deg) scale(.35)',
            opacity: 0
          }
        ], { duration: 620 + Math.random() * 420, easing: 'cubic-bezier(.2,.7,.3,1)' });

        var drop = function () { if (dot.parentNode) dot.parentNode.removeChild(dot); };
        anim.addEventListener('finish', drop);
        setTimeout(drop, 1400);
      })(i);
    }
  }

  global.UI = {
    $: $, $$: $$, el: el, clear: clear,
    reduced: reduced, toast: toast, vibrate: vibrate,
    countUp: countUp, replay: replay, copy: copy, burst: burst
  };
})(window);
