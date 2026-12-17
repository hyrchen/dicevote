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
   * 全站统一的提示，落点固定：视口水平居中、垂直压在中部靠下。
   * 不再跟着触发它的按钮跑——贴在按钮下面会被底部操作栏和弹层遮住，
   * 而且每次都要低头去找。
   *
   * 不被遮挡靠两条：
   *   1. .toast 的 z-index 是 200，高于顶栏 40、底栏 45、纸屑 90；
   *   2. 弹层打开时把提示条挂进那个 <dialog>。弹层在 top layer，
   *      页面上的固定定位元素永远盖不过它的遮罩，只有挂进去才压得住。
   *      挂进去之后 position: fixed 仍按视口定位，所以落点一点没变。
   */
  var toastTimer = 0;

  /** 当前打开的弹层（没有就是 null） */
  function openDialog() {
    return document.querySelector('dialog[open]');
  }

  function toast(message, options) {
    var node = $('#toast');
    if (!node) return;

    var opts = options || {};
    var dialog = openDialog();
    var host = dialog || document.body;

    // 挂到该在的地方：弹层开着进弹层，否则回 body
    if (node.parentNode !== host) host.appendChild(node);

    node.textContent = message;
    node.dataset.tone = opts.bad ? 'bad' : 'ok';
    node.dataset.show = '1';

    clearTimeout(toastTimer);
    toastTimer = setTimeout(function () {
      node.dataset.show = '0';
    }, opts.ms || 2800);
  }

  // 弹层关掉之后提示条不能跟着消失，挪回页面里同一个落点
  document.addEventListener('close', function () {
    var node = $('#toast');
    if (!node || node.parentNode === document.body) return;
    document.body.appendChild(node);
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
    cancelAnimationFrame(node._countRaf);
    var from = parseFloat(node.textContent);
    if (isNaN(from)) from = 0;
    if (reduced() || from === to) { node.textContent = String(to); return; }

    // 票数始终取整，带小数的游戏得分保留一位。
    var precision = Number.isInteger(to) && Number.isInteger(from) ? 1 : 10;
    var span = duration || 520;
    var start = null;
    function step(ts) {
      if (start === null) start = ts;
      var t = Math.min(1, (ts - start) / span);
      var eased = 1 - Math.pow(1 - t, 3);
      node.textContent = String(t === 1 ? to : Math.round((from + (to - from) * eased) * precision) / precision);
      if (t < 1) node._countRaf = requestAnimationFrame(step);
    }
    node._countRaf = requestAnimationFrame(step);
  }

  /** 重新播放一次入场动画 */
  function replay(node, className) {
    if (!node) return;
    node.classList.remove(className || 'view-enter');
    void node.offsetWidth;
    node.classList.add(className || 'view-enter');
  }

  // 保留原生关闭、焦点归还和表单提交行为，动画只负责视觉过渡。
  function openModal(dialog) {
    var source = document.activeElement;
    var sourceRect = source && source !== document.body ? source.getBoundingClientRect() : null;
    dialog.showModal();
    if (!sourceRect) return;
    var rect = dialog.getBoundingClientRect();
    var x = Math.max(0, Math.min(rect.width, sourceRect.left + sourceRect.width / 2 - rect.left));
    var y = Math.max(0, Math.min(rect.height, sourceRect.top + sourceRect.height / 2 - rect.top));
    dialog.style.transformOrigin = (x / rect.width * 100) + '% ' + (y / rect.height * 100) + '%';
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

  /* ---------------- 配色 ----------------
     三档：浅色 / 深色 / 跟随系统，默认跟随系统。
     实际主题由 head 里的引导脚本先定好（避免闪白），这里只负责点按钮换档。
     存储用 localStorage：换页、刷新都记得住，两台设备互不干扰。 */

  var THEME_KEY = 'dicevote-theme';
  var THEME_MODES = ['light', 'dark', 'auto'];
  var THEME_LABEL = { light: '浅色', dark: '深色', auto: '跟随系统' };
  /* 默认档位只在这里定义一次，和 api/bootstrap.php 里的引导脚本保持一致 */
  var THEME_DEFAULT = 'auto';

  var systemDark = global.matchMedia
    ? global.matchMedia('(prefers-color-scheme: dark)')
    : null;

  function themeMode() {
    var mode = document.documentElement.getAttribute('data-theme-mode');
    return THEME_MODES.indexOf(mode) > -1 ? mode : THEME_DEFAULT;
  }

  /** 把某一档落到 DOM 上：档位属性 + 解析后的实际主题 + 移动端地址栏配色 */
  function applyTheme(mode) {
    var root = document.documentElement;
    var dark = mode === 'dark' || (mode === 'auto' && !!systemDark && systemDark.matches);

    root.setAttribute('data-theme-mode', mode);
    root.setAttribute('data-theme', dark ? 'dark' : 'light');

    var meta = document.querySelector('meta[name="theme-color"]');
    if (meta) meta.setAttribute('content', dark ? '#07080A' : '#F6F4EE');

    // 按钮的可读名要跟着换，不然读屏永远念「浅色」
    var btn = $('#themeToggle');
    if (btn) btn.setAttribute('aria-label', '切换配色：' + THEME_LABEL[mode]);
  }

  function setTheme(mode) {
    if (THEME_MODES.indexOf(mode) === -1) mode = THEME_DEFAULT;
    try {
      localStorage.setItem(THEME_KEY, mode);
    } catch (e) { /* 存不了就算了，这一次照样生效 */ }
    applyTheme(mode);
  }

  /** 点一下换下一档：浅色 → 深色 → 跟随系统 → 浅色 */
  function nextTheme() {
    var index = THEME_MODES.indexOf(themeMode());
    var mode = THEME_MODES[(index + 1) % THEME_MODES.length];
    setTheme(mode);
    toast('配色：' + THEME_LABEL[mode]);
  }

  function bindTheme() {
    var btn = $('#themeToggle');
    if (btn) btn.addEventListener('click', nextTheme);

    // 选了「跟随系统」之后，系统切换时页面要立刻跟上
    if (systemDark) {
      var onChange = function () {
        if (themeMode() === 'auto') applyTheme('auto');
      };
      if (systemDark.addEventListener) systemDark.addEventListener('change', onChange);
      else if (systemDark.addListener) systemDark.addListener(onChange);
    }

    // 别的标签页换了档位，这边也跟着换
    global.addEventListener('storage', function (event) {
      if (event.key !== THEME_KEY) return;
      applyTheme(THEME_MODES.indexOf(event.newValue) > -1 ? event.newValue : THEME_DEFAULT);
    });

    // 引导脚本已经把属性写好了，这里只补按钮的可读名
    applyTheme(themeMode());
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', bindTheme);
  } else {
    bindTheme();
  }

  /** 从某个元素中心撒一把纸屑；系统关了动态效果就不撒 */
  function burst(target, count) {
    if (reduced()) return;
    var rect = (target && target.getBoundingClientRect)
      ? target.getBoundingClientRect()
      : { left: window.innerWidth / 2, top: window.innerHeight / 2, width: 0, height: 0 };
    var cx = rect.left + rect.width / 2;
    var cy = rect.top + rect.height / 2;
    // 纸屑跟当前配色走：浅色底上撒暖白会看不见，换成深一档的绿和墨
    var colors = themeMode() === 'dark'
      ? ['#C9F75A', '#F4F1E9', '#9DBF45', '#D9E8A8']
      : ['#C9F75A', '#8FA83A', '#4F6B10', '#B9DB63'];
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
    countUp: countUp, replay: replay, copy: copy, burst: burst, openModal: openModal,
    theme: { get: themeMode, set: setTheme, next: nextTheme }
  };
})(window);
