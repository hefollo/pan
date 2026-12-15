/* 保留原后台筛选、审核与翻页事件。仅在整页进入或服务端返回新片段时整理原节点。 */
(function () {
  'use strict';
  if (window.FolioGreenLog) return;
  var active;

  function node(tag, cls, text) {
    var el = document.createElement(tag);
    if (cls) el.className = cls;
    if (text) el.textContent = text;
    return el;
  }

  function prepareStats(stats) {
    var info = stats.nextElementSibling;
    if (!info || !info.matches('.alert-info')) return;
    var help = node('details', 'folio-log-help');
    help.appendChild(node('summary', '', '如何复核检测结果'));
    info.before(help);
    help.appendChild(info);
  }

  function prepareFilter(root) {
    var form = root.querySelector('.greenlog-filter');
    if (!form || form.querySelector('.folio-log-group')) return;
    function group(selector, label) {
      var items = form.querySelectorAll(selector);
      if (!items.length) return;
      var box = node('div', 'folio-log-group');
      box.setAttribute('role', 'group');
      box.setAttribute('aria-label', label);
      items[0].before(box);
      items.forEach(function (item) {
        item.setAttribute('aria-pressed', String(!item.classList.contains('btn-default')));
        item.setAttribute('role', 'button');
        box.appendChild(item);
      });
    }
    group('.greenlog-tab', '检测结果');
    group('.greenlog-etype', '文件类型');
    var search = form.querySelector('.greenlog-search'), submit = form.querySelector('[type=submit]');
    if (search && submit) {
      var tools = node('div', 'folio-log-search');
      search.setAttribute('aria-label', search.placeholder);
      search.before(tools);
      tools.append(search, submit);
    }
  }

  // 以实际行数决定是否需要展开。先读出整页高度，避免逐行触发重排。
  function fitValues(body) {
    var values = body.querySelectorAll('.greenlog-name,td:nth-child(8) small');
    var clipped = Array.from(values, function (value) {
      return value.scrollHeight > 2 * parseFloat(getComputedStyle(value).lineHeight) + 1;
    });
    values.forEach(function (value, i) {
      var details = value.closest('.folio-log-value');
      if (details && !clipped[i]) details.replaceWith(value);
      if (details || !clipped[i]) return;
      details = node('details', 'folio-log-value');
      var summary = node('summary');
      value.before(details);
      summary.appendChild(value);
      details.appendChild(summary);
    });
  }

  function prepareRows(body) {
    var table = body.closest('table'), head = table.tHead;
    if (!head || !head.rows.length) return;
    var labels = Array.from(head.rows[0].cells, function (cell) { return cell.textContent.trim(); });
    Array.from(body.rows).forEach(function (row) {
      if (row.cells.length !== 10 || row.cells[0].hasAttribute('data-label')) return;
      Array.from(row.cells).forEach(function (cell, i) { cell.dataset.label = i === 3 ? '原文件' : labels[i]; });
      row.querySelectorAll('.admin-block-pick a').forEach(function (link) {
        link.tabIndex = 0;
        link.setAttribute('role', 'button');
        if (link.matches('.admin-block-cur')) link.setAttribute('aria-label', '修改状态，当前' + link.textContent);
        else link.setAttribute('aria-pressed', String(link.classList.contains('on')));
      });
    });
    fitValues(body);
  }

  function handleKey(event) {
    var link = event.target.closest('a[role=button]');
    if (!link) return;
    var pick = link.closest('.admin-block-pick');
    if (pick && event.key === 'Escape') {
      pick.classList.remove('is-open');
      pick.querySelector('.admin-block-cur').focus();
    } else if (event.key === ' ' || event.key === 'Enter') {
      event.preventDefault();
      if (event.repeat || (pick && pick.classList.contains('is-busy'))) return;
      link.click();
      if (pick) {
        var target = pick.querySelector(pick.classList.contains('is-open') ? '.admin-block-opts .on' : '.admin-block-cur');
        if (target) target.focus();
      }
    }
  }

  function mount(parts) {
    var stats = parts[0], filter = parts[1], body = parts[2], pager = parts[3];
    var focusAfterRefresh = '', resize;
    if (stats) prepareStats(stats);
    if (filter) {
      prepareFilter(filter);
      filter.addEventListener('keydown', handleKey);
      filter.addEventListener('click', function (e) {
        if (e.target.closest('.greenlog-tab')) focusAfterRefresh = '.greenlog-tab.btn-primary';
        if (e.target.closest('.greenlog-etype')) focusAfterRefresh = '.greenlog-etype.btn-info';
      });
      filter.addEventListener('submit', function () { focusAfterRefresh = '.greenlog-search'; });
    }
    if (body) {
      prepareRows(body);
      body.addEventListener('keydown', handleKey);
      if (window.ResizeObserver) {
        var table = body.closest('table'), width = table.offsetWidth;
        resize = new ResizeObserver(function () {
          if (width === table.offsetWidth) return;
          width = table.offsetWidth;
          fitValues(body);
        });
        resize.observe(table);
      }
    }
    if (pager) {
      pager.setAttribute('aria-live', 'polite');
      pager.addEventListener('click', function (e) {
        if (e.target.closest('.greenlog-page')) focusAfterRefresh = 'page';
      });
    }
    var observer = new MutationObserver(function (changes) {
      var changed = new Set(changes.map(function (change) { return change.target; }));
      if (changed.has(filter)) prepareFilter(filter);
      if (changed.has(body)) prepareRows(body);
      if (!focusAfterRefresh || !changed.has(pager)) return;
      var page = focusAfterRefresh === 'page';
      var target = page ? (filter || body) : filter.querySelector(focusAfterRefresh);
      focusAfterRefresh = '';
      if (!target) return;
      if (page) {
        target.tabIndex = -1;
        (target.closest('.panel') || target).scrollIntoView({block:'start'});
      }
      target.focus({preventScroll:true});
    });
    [filter, body, pager].forEach(function (el) { if (el) observer.observe(el, {childList:true}); });
    return {parts:parts, observer:observer, resize:resize};
  }

  function scan() {
    var parts = ['greenlogStats','greenlogFilter','greenlogTbody','greenlogPager'].map(function (id) { return document.getElementById(id); });
    if (active && parts.every(function (el, i) { return el === active.parts[i]; })) return;
    if (active) active.observer.disconnect();
    if (active && active.resize) active.resize.disconnect();
    active = parts.some(Boolean) ? mount(parts) : null;
  }
  window.FolioGreenLog = {scan:scan};
  scan();
  new MutationObserver(scan).observe(document.body, {childList:true});
})();
