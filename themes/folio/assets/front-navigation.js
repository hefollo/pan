(function () {
  'use strict';
  // 页面脚本只登记自己持有的事件/对象，离页时逐项释放，不清空其它组件的全局监听。
  if (!window.FolioPageLife) {
    var cleanups = [], guards = [];
    window.FolioPageLife = {
      add: function (fn) { cleanups.push(fn); },
      guard: function (fn) { guards.push(fn); },
      canLeave: function () { return guards.every(function (fn) { return fn(); }); },
      dispose: function () { var list = cleanups; cleanups = []; guards = []; list.reverse().forEach(function (fn) { try { fn(); } catch (e) { console.error(e); } }); }
    };
  }
  if (window.FolioNavigation || !window.fetch || !window.AbortController || !window.DOMParser || !window.history.pushState) return;
  function region(doc) {
    var begin = null, end = null;
    Array.prototype.forEach.call(doc.body.childNodes, function (n) {
      if (n.nodeType === 8 && n.nodeValue === 'folio-page:start') begin = n;
      if (n.nodeType === 8 && n.nodeValue === 'folio-page:end') end = n;
    });
    if (!begin || !end || begin.parentNode !== end.parentNode) return null;
    var nodes = [], n = begin.nextSibling;
    while (n && n !== end) { nodes.push(n); n = n.nextSibling; }
    return n === end ? {begin:begin, end:end, nodes:nodes} : null;
  }
  function start() {
    if (!region(document) || !document.querySelector('[data-folio-page-scripts]') || document.querySelector('#panPreviewBar')) return;
    var base = new URL('./', location.href), shown = location.href, seq = 0, request = null, retryURL = null;
    var codeCache = new Map(), libCache = new Map(), styleCache = new Map(), scrollTimer = null;
    var status = document.createElement('div'); status.className = 'folio-navigation-status'; status.hidden = true;
    status.setAttribute('role', 'status'); status.setAttribute('aria-live', 'polite');
    var message = document.createElement('span'), retry = document.createElement('button'); retry.type = 'button'; retry.textContent = '重试';
    var nativeLink = document.createElement('a'); nativeLink.textContent = '完整打开'; nativeLink.setAttribute('data-folio-native',''); nativeLink.hidden = true;
    status.appendChild(message); status.appendChild(retry); status.appendChild(nativeLink); document.body.appendChild(status);
    function owns(value) {
      var u; try { u = new URL(value, location.href); } catch (_) { return false; }
      if (u.origin !== base.origin || u.pathname.slice(0, base.pathname.length) !== base.pathname || u.searchParams.has('act') || u.searchParams.has('logout')) return false;
      var file = u.pathname.slice(base.pathname.length);
      return ['', 'index.php', 'sponsor.php', 'violation.php', 'help.php'].indexOf(file) >= 0 || (file === 'user.php' && u.searchParams.get('tab') === 'files');
    }
    function noHash(value) { return String(value).split('#')[0]; }
    function state() { return Object.assign({}, history.state || {}, {folioFront: {scroll: [window.scrollX, window.scrollY]}}); }
    var shownState = state(); history.replaceState(shownState, '', location.href); history.scrollRestoration = 'manual';
    function rememberScroll() {
      if (noHash(location.href) !== noHash(shown)) return;
      shownState = state(); history.replaceState(shownState, '', location.href);
    }
    function notice(text, error) { message.textContent = text; status.hidden = false; status.classList.toggle('is-error', !!error); retry.hidden = !error || !retryURL; nativeLink.hidden = retry.hidden; if (retryURL) nativeLink.href = retryURL; }
    function busy(value) {
      document.body.classList.toggle('folio-navigating', value);
      var r = region(document); if (r) r.nodes.forEach(function (n) { if (n.nodeType === 1) { if (value) n.setAttribute('aria-busy', 'true'); else n.removeAttribute('aria-busy'); } });
    }
    function canLeave() {
      if (!window.FolioPageLife.canLeave()) { retryURL = null; notice('文件正在上传，完成后再切换页面。', true); return false; }
      if (document.querySelector('.layui-layer-loading,.layui-layer-page,.layui-layer-dialog')) { retryURL = null; notice('请先完成或关闭当前操作，再切换页面。', true); return false; }
      return true;
    }
    function library(src) {
      var url = new URL(src, location.href).href;
      if (/\/layer(?:\.min)?\.js(?:\?|$)/.test(url) && window.layer) return Promise.resolve();
      if (/spark-md5/i.test(url) && window.SparkMD5) return Promise.resolve();
      if (!libCache.has(url)) libCache.set(url, new Promise(function (resolve, reject) {
        var script = document.createElement('script'), timer = setTimeout(function () { script.remove(); reject(new Error('组件加载超时')); }, 12000);
        script.src = url; script.onload = function () { clearTimeout(timer); resolve(); }; script.onerror = function () { clearTimeout(timer); script.remove(); reject(new Error('组件加载失败')); };
        document.head.appendChild(script);
      }).catch(function (e) { libCache.delete(url); throw e; }));
      return libCache.get(url);
    }
    function code(src) {
      var url = new URL(src, location.href).href;
      if (!codeCache.has(url)) {
        var controller = new AbortController(), timer = setTimeout(function () { controller.abort(); }, 12000);
        codeCache.set(url, fetch(url, {credentials:'same-origin', cache:'force-cache', signal:controller.signal}).then(function (r) { if (!r.ok) throw new Error('页面组件加载失败'); return r.text(); }).then(function (text) { new Function(text); return text; }).catch(function (e) { codeCache.delete(url); throw e; }).finally(function () { clearTimeout(timer); }));
      }
      return codeCache.get(url);
    }
    function stylesheet(link) {
      var url = new URL(link.getAttribute('href'), location.href).href;
      if (styleCache.has(url)) return styleCache.get(url);
      if (Array.prototype.some.call(document.querySelectorAll('link[rel="stylesheet"]'), function (n) { return n.href === url; })) return Promise.resolve();
      if (!styleCache.has(url)) styleCache.set(url, new Promise(function (resolve, reject) {
        var n = document.createElement('link'), timer = setTimeout(function () { n.remove(); reject(new Error('页面样式加载超时')); }, 12000);
        n.rel = 'stylesheet'; n.href = url;
        if (link.hasAttribute('data-pan-help-style')) n.setAttribute('data-pan-help-style', ''); n.onload = function () { clearTimeout(timer); resolve(); }; n.onerror = function () { clearTimeout(timer); n.remove(); reject(new Error('页面样式加载失败')); };
        document.head.appendChild(n);
      }).catch(function (e) { styleCache.delete(url); throw e; }));
      return styleCache.get(url);
    }
    function abortable(promise, signal) {
      return new Promise(function (resolve, reject) {
        function cancelled() { var e = new Error('切换超时'); e.name = 'AbortError'; reject(e); }
        if (signal.aborted) { cancelled(); return; }
        signal.addEventListener('abort', cancelled, {once:true});
        promise.then(resolve, reject).finally(function () { signal.removeEventListener('abort', cancelled); });
      });
    }
    async function prepare(doc) {
      var scripts = [], tasks = [], wrapper = doc.querySelector('[data-folio-page-scripts]');
      doc.querySelectorAll('link[data-pan-help-style], [data-folio-page-scripts] link[rel="stylesheet"]').forEach(function (n) { tasks.push(stylesheet(n)); });
      wrapper.querySelectorAll('script').forEach(function (n) {
        if (n.type && !/^(text|application)\/javascript$/.test(n.type)) return;
        if (!n.src) { new Function(n.textContent); scripts.push(Promise.resolve(n.textContent)); return; }
        var src = new URL(n.getAttribute('src'), base).href;
        if (new URL(src).origin === base.origin) scripts.push(code(src));
        else if (/\/layer(?:\.min)?\.js(?:\?|$)/.test(src) || /spark-md5/i.test(src)) tasks.push(library(src));
        else throw new Error('当前页面组件需要完整打开');
      });
      var enhancements = ['workspace.js','density.js','context-sidebar.js'];
      enhancements.forEach(function (name) {
        var script = Array.prototype.find.call(doc.querySelectorAll('script[src]'), function (n) { return new URL(n.getAttribute('src'), base).pathname.endsWith('/themes/folio/assets/' + name); });
        if (script) scripts.push(code(new URL(script.getAttribute('src'), base).href));
      });
      var result = await Promise.all(scripts); await Promise.all(tasks); return result;
    }
    // Google 自动广告绑定整个文档，跨投放范围时不能把它留在文件或隐私页。
    function googleSource(doc) {
      var script = doc.head.querySelector('script[src^="https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client="]');
      return script ? script.getAttribute('src') : '';
    }
    function syncShell(doc) {
      var oldSide = document.querySelector('.folio-sidebar'), newSide = doc.querySelector('.folio-sidebar');
      if (!oldSide || !newSide) throw new Error('页面导航不完整');
      // 此时正文已经移入当前文档，侧栏尚未替换。
      var wasHelp = !!oldSide.querySelector('.folio-help-navigation'), isHelp = !!document.querySelector('main.pan-help');
      window.jQuery(oldSide).empty().append(document.importNode(newSide, true).childNodes);
      if (isHelp || wasHelp) {
        if (isHelp !== wasHelp) oldSide.scrollTop = 0;
        // 直达帮助页时的 no-referrer 不能跟随用户返回文件列表，否则同源操作会丢失来源。
        var policy = document.head.querySelector('meta[name="referrer"]') || document.createElement('meta');
        policy.name = 'referrer'; policy.content = isHelp ? 'no-referrer' : 'strict-origin';
        if (!policy.parentNode) document.head.appendChild(policy);
        var desc = document.head.querySelector('meta[name="description"]'), nextDesc = doc.head.querySelector('meta[name="description"]');
        if (desc && nextDesc) desc.content = nextDesc.content;
      }
      document.body.classList.toggle('folio-notice-only', !!doc.querySelector('script[src*="includes/ads.php?"][src*="notice_only=1"]'));
      ['.folio-rail-menu a','.folio-mobile-nav > a.folio-mobile-tab','.folio-mobile-more-links a'].forEach(function (selector) {
        var incoming = doc.querySelectorAll(selector);
        document.querySelectorAll(selector).forEach(function (n, i) {
          if (!incoming[i] || n.getAttribute('href') !== incoming[i].getAttribute('href')) return;
          n.className = incoming[i].className;
          if (n.parentElement.tagName === 'LI') n.parentElement.className = incoming[i].parentElement.className;
          if (incoming[i].hasAttribute('aria-current')) n.setAttribute('aria-current', incoming[i].getAttribute('aria-current')); else n.removeAttribute('aria-current');
        });
      });
      var current = document.querySelector('[data-folio-mobile-more]'), next = doc.querySelector('[data-folio-mobile-more]');
      if (current && next) {
        current.classList.toggle('is-active', next.classList.contains('is-active'));
        var summary = current.querySelector('summary');
        if (next.querySelector('summary').hasAttribute('aria-current')) summary.setAttribute('aria-current','page'); else summary.removeAttribute('aria-current');
      }
      var css = doc.querySelector('#theme-settings'), oldCss = document.querySelector('#theme-settings'); if (css && oldCss) oldCss.textContent = css.textContent;
    }
    async function go(value, options) {
      options = options || {}; var target = new URL(value, location.href);
      if (!owns(target.href)) return false;
      if (!canLeave()) { if (options.pop) history.replaceState(shownState, '', shown); return false; }
      rememberScroll(); var mine = ++seq; if (request) request.abort();
      var controller = new AbortController(); request = controller; retryURL = target.href; status.hidden = true; busy(true);
      var delayed = setTimeout(function () { if (mine === seq) notice('正在切换页面…', false); }, 180);
      var timeout = setTimeout(function () { controller.abort(); }, 15000), committed = false;
      try {
        var response = await fetch(target.href, {credentials:'same-origin', cache:'no-store', signal:controller.signal, headers:{'X-Pan-Partial':'1'}});
        if (mine !== seq) return false;
        if (!response.ok) throw new Error('页面暂时无法加载（' + response.status + '）');
        var finalURL = new URL(response.url || target.href);
        finalURL.hash = target.hash;
        if (!owns(finalURL.href)) { location.assign(finalURL.href); return false; }
        var html = await response.text();
        if (mine !== seq) return false;
        var doc = new DOMParser().parseFromString(html, 'text/html'), next = region(doc);
        if (!next || !doc.querySelector('[data-folio-page-scripts]') || !doc.body.classList.contains('theme-folio') || !doc.querySelector('.folio-sidebar')) { location.assign(finalURL.href); return false; }
        if (!!doc.querySelector('[data-folio-account-menu]') !== !!document.querySelector('[data-folio-account-menu]')) { location.assign(finalURL.href); return false; }
        if (googleSource(document) !== googleSource(doc)) {
          if (options.pop) location.reload(); else location.assign(finalURL.href);
          return false;
        }
        var scripts = await abortable(prepare(doc), controller.signal); if (mine !== seq) return false;
        if (!canLeave()) { if (options.pop) history.replaceState(shownState, '', shown); return false; }
        // 此处之后不再await：原画面只在所有依赖就绪后一次性替换，浏览器不会绘制空白中间态。
        var old = region(document), fragment = document.createDocumentFragment(), replacements = new Map(), shared = [], phases = [], phaseTime = performance.now();
        function contains(r, node) { return r.nodes.some(function (n) { return n === node || (n.nodeType === 1 && n.contains(node)); }); }
        committed = true; window.FolioPageLife.dispose();
        // 公告和广告也可能由外壳脚本在初次加载后插入。跨页保留原节点及轮播，避免消失或重复初始化。
        ['.theme-announcement-bar','.mpimg-link-band[data-mpimg-dynamic="ads"]'].forEach(function (selector) {
          var current = document.querySelector(selector), incoming = doc.querySelector(selector);
          if (!current) return;
          if (current.getAnimations) current.getAnimations({subtree:true}).forEach(function (animation) {
            if (animation.effect && animation.effect.target && typeof animation.currentTime === 'number') phases.push({target:animation.effect.target, name:animation.animationName, time:animation.currentTime, rate:animation.playbackRate, paused:animation.playState === 'paused'});
          });
          if (contains(old, current)) {
            if (incoming && contains(next, incoming)) { replacements.set(incoming, current); incoming.replaceWith(current); }
            else {
              var style = current.previousElementSibling;
              if (style && style.tagName === 'STYLE' && style.textContent.indexOf('themeAnnouncementScroll') >= 0) shared.push(style);
              shared.push(current);
            }
          } else if (incoming && contains(next, incoming)) { replacements.set(incoming, null); incoming.remove(); }
        });
        shared.forEach(function (n) { fragment.appendChild(n); });
        next.nodes.forEach(function (n) { if (replacements.has(n)) n = replacements.get(n); if (n) fragment.appendChild(n); });
        old.nodes.forEach(function (n) { if (n.parentNode === old.begin.parentNode) window.jQuery(n).remove(); });
        old.end.parentNode.insertBefore(fragment, old.end);
        document.querySelectorAll('[data-folio-page-scripts]').forEach(function (n) { window.jQuery(n).remove(); });
        var scriptHolder = document.importNode(doc.querySelector('[data-folio-page-scripts]'), true); scriptHolder.querySelectorAll('script,link').forEach(function (n) { n.remove(); }); document.body.appendChild(scriptHolder);
        document.body.className = doc.body.className;
        document.body.setAttribute('data-folio-default-view', doc.body.getAttribute('data-folio-default-view') || 'grid');
        window.PAN_FOLDER = null; window.PAN_LIST_UPLOAD = null; window.PanList = null; window.PanFolders = null;
        syncShell(doc); document.title = doc.title;
        if (options.pop) history.replaceState(Object.assign({}, history.state || {}, {folioFront:{scroll: options.scroll || [0,0]}}), '', finalURL.href);
        else history.pushState({folioFront:{scroll:[0,0]}}, '', finalURL.href);
        shown = finalURL.href; shownState = history.state;
        scripts.forEach(function (text) { window.jQuery.globalEval(text); });
        // 保留节点并不足以保留CSS动画进度；移入新正文后恢复相位，跑马灯不会每次从屏幕外重新开始。
        phases.forEach(function (phase) {
          var animation = phase.target.getAnimations().find(function (a) { return a.animationName === phase.name; });
          if (animation) { animation.playbackRate = phase.rate; animation.currentTime = phase.time + (phase.paused ? 0 : performance.now() - phaseTime) * phase.rate; }
        });
        var menu = document.querySelector('[data-folio-mobile-more]'); if (menu) menu.open = false;
        var account = document.querySelector('[data-folio-account-menu]'); if (account) account.open = false;
        if (window.jQuery.fn.collapse) window.jQuery('#folio-navigation.in').collapse('hide');
        var heading = Array.prototype.find.call(document.querySelectorAll('h1,h2'), function (n) { return !n.closest('.folio-nav'); });
        if (heading) { heading.setAttribute('tabindex','-1'); heading.focus({preventScroll:true}); }
        var position = options.scroll || [0,0]; window.scrollTo(position[0], position[1]); window.dispatchEvent(new Event('resize'));
        if (!options.pop && finalURL.hash) { var anchor; try { anchor = document.getElementById(decodeURIComponent(finalURL.hash.slice(1))); } catch (_) {} if (anchor) anchor.scrollIntoView({block:'start'}); }
        retryURL = null; status.hidden = true; document.dispatchEvent(new CustomEvent('folio:navigated', {detail:{url:shown}})); return true;
      } catch (e) {
        if (mine !== seq) return false;
        // 已替换后若自定义脚本发生运行错误，完整打开目标页恢复可用性。
        if (committed) { location.replace(finalURL.href); return false; }
        if (options.pop) history.replaceState(shownState, '', shown);
        notice(e.name === 'AbortError' ? '切换超时，当前页面已保留。' : (e.message || '切换失败，当前页面已保留。'), true);
        return false;
      } finally {
        clearTimeout(delayed); clearTimeout(timeout); if (mine === seq) { busy(false); request = null; }
      }
    }
    document.addEventListener('click', function (e) {
      var link = e.target.closest('a[href]');
      if (!link || e.defaultPrevented || e.button !== 0 || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey || link.hasAttribute('download') || link.hasAttribute('data-toggle') || link.hasAttribute('data-folio-native') || (link.target && link.target !== '_self')) return;
      var raw = link.getAttribute('href'); if (!raw || raw.charAt(0) === '#' || /^\s*javascript:/i.test(raw) || !owns(link.href)) return;
      // 同一个文件列表内部继续交给原PanList，只接管跨页导航和公共列表链接。
      if (window.PanList && window.PanList.owns && window.PanList.owns(link.href)) return;
      e.preventDefault(); go(link.href);
    }, true);
    document.addEventListener('submit', function (e) {
      var form = e.target; if (e.defaultPrevented || form.tagName !== 'FORM' || String(form.method).toLowerCase() !== 'get') return;
      var u = new URL(form.getAttribute('action') || location.href, location.href); u.search = '?' + window.jQuery(form).serialize();
      if (!owns(u.href) || (window.PanList && window.PanList.owns && window.PanList.owns(u.href))) return;
      e.preventDefault(); go(u.href);
    }, true);
    window.addEventListener('popstate', function () {
      if (!owns(location.href) || noHash(location.href) === noHash(shown)) return;
      var saved = history.state && history.state.folioFront; go(location.href, {pop:true, scroll:saved && saved.scroll || [0,0]});
    });
    window.addEventListener('scroll', function () { clearTimeout(scrollTimer); scrollTimer = setTimeout(rememberScroll, 100); }, {passive:true});
    window.jQuery(document).on('pan:listrefresh.folioNavigation', function () { shown = location.href; rememberScroll(); });
    retry.addEventListener('click', function () { if (retryURL) go(retryURL); });
    window.FolioNavigation = {go:go, owns:owns};
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start, {once:true}); else start();
})();
