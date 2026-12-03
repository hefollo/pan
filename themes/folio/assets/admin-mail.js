(function () {
  'use strict';
  if (window.FolioAdminMail) { window.FolioAdminMail.scan(); return; }
  var active = null;

  function node(tag, className, value) {
    var element = document.createElement(tag);
    if (className) element.className = className;
    if (value != null) element.textContent = value;
    return element;
  }
  function setText(element, value) {
    if (element && element.textContent !== value) element.textContent = value;
  }
  function cleanup() {
    if (!active) return;
    active.observers.forEach(function (observer) { observer.disconnect(); });
    active = null;
  }
  function mount(root) {
    var source = root.querySelector('[data-folio-mail-labels]');
    if (!source) return;
    var state = active = { root: root, observers: [], results: null };
    function label(key) { return source.getAttribute('data-' + key.replace(/_/g, '-')) || ''; }
    var stats = root.querySelector('#maillogStats'), filter = root.querySelector('#maillogFilter');
    var tbody = root.querySelector('#maillogTbody'), pager = root.querySelector('#maillogPager');
    var table = tbody && tbody.closest('table');
    var recordsPanel = root.querySelector('.folio-mail-records .panel');
    var statsPanel = root.querySelector('.folio-mail-statistics .panel');
    var originalHeaders = [];
    if (table) originalHeaders = Array.prototype.map.call(table.querySelectorAll('thead th'), function (cell) { return cell.textContent.trim(); });

    function preparePanels() {
      var clean = recordsPanel && recordsPanel.querySelector('[onclick="cleanLog()"]');
      var slot = root.querySelector('[data-folio-mail-clean-slot]');
      if (clean && slot) {
        clean.classList.add('folio-mail-clean');
        clean.title = label('cleanup_note');
        slot.appendChild(clean);
      }
      if (recordsPanel) {
        var title = recordsPanel.querySelector('.panel-heading .panel-title');
        if (title) {
          setText(title, label('records_title'));
          state.results = node('span', 'folio-mail-result-summary', '');
          state.results.setAttribute('role', 'status');
          state.results.setAttribute('aria-live', 'polite');
          title.parentElement.appendChild(state.results);
        }
      }
      var help = statsPanel && statsPanel.querySelector('.alert-info');
      if (help && !help.closest('.folio-mail-stats-help')) {
        var details = node('details', 'folio-mail-stats-help');
        var summary = node('summary', '', label('stats_help'));
        help.parentNode.insertBefore(details, help);
        details.appendChild(summary); details.appendChild(help);
      }
    }
    function prepareStats() {
      if (!stats) return;
      var row = stats.querySelector('.maillog-stats');
      if (!row || row.getAttribute('data-folio-mail-ready')) return;
      var cards = Array.prototype.slice.call(row.children);
      if (cards.length !== 6) return;
      row.setAttribute('data-folio-mail-ready', '1');
      var groups = ['group_requests', 'group_reach', 'group_outcome'];
      var icons = ['fa-paper-plane-o', 'fa-users', 'fa-shield'];
      groups.forEach(function (key, index) {
        var group = node('section', 'folio-mail-stat-group');
        var heading = node('h2', 'folio-mail-stat-group-heading');
        var icon = node('i', 'fa ' + icons[index]); icon.setAttribute('aria-hidden', 'true');
        heading.appendChild(icon); heading.appendChild(node('span', '', label(key)));
        var pair = node('div', 'folio-mail-stat-pair');
        [cards[index * 2], cards[index * 2 + 1]].forEach(function (card) {
          card.classList.add('folio-mail-stat-item'); pair.appendChild(card);
        });
        group.appendChild(heading); group.appendChild(pair); row.appendChild(group);
      });
    }
    function prepareFilter() {
      if (!filter) return;
      var form = filter.querySelector('form');
      if (!form || form.getAttribute('data-folio-mail-ready')) return;
      form.setAttribute('data-folio-mail-ready', '1');
      var tabs = node('nav', 'folio-mail-status-tabs'); tabs.setAttribute('aria-label', label('status_label'));
      form.querySelectorAll('.maillog-tab').forEach(function (tab) {
        var selected = tab.classList.contains('btn-primary');
        tab.setAttribute('aria-pressed', selected ? 'true' : 'false');
        tab.setAttribute('role', 'button');
        tab.addEventListener('keydown', function (event) {
          if (event.key === ' ') { event.preventDefault(); tab.click(); }
        });
        tabs.appendChild(tab);
      });
      var input = form.querySelector('#maillogKw'), submit = form.querySelector('button[type="submit"]');
      var search = node('div', 'folio-mail-search-field');
      var caption = node('label', '', label('search_label')); caption.htmlFor = 'maillogKw';
      var actions = node('div', 'folio-mail-search-actions');
      search.appendChild(caption);
      if (input) { input.maxLength = 60; actions.appendChild(input); }
      if (submit) actions.appendChild(submit);
      var clear = node('button', 'btn btn-default folio-mail-clear', label('clear_label'));
      clear.type = 'button'; clear.hidden = !input || !input.value;
      clear.addEventListener('click', function () {
        if (active !== state || !root.isConnected || !input || root.getAttribute('aria-busy') === 'true') return;
        input.value = '';
        if (typeof window.doSearch === 'function') window.doSearch();
      });
      if (input) input.addEventListener('input', function () { clear.hidden = !input.value; });
      actions.appendChild(clear); search.appendChild(actions);
      form.insertBefore(tabs, form.firstChild); form.appendChild(search);
    }
    var order = [1, 2, 3, 4, 5, 6, 0];
    function prepareRows() {
      if (!tbody || !table) return;
      var header = table.querySelector('thead tr');
      if (header && !header.getAttribute('data-folio-mail-ready') && header.children.length === 7) {
        var headings = Array.prototype.slice.call(header.children);
        header.setAttribute('data-folio-mail-ready', '1');
        order.forEach(function (index) { header.appendChild(headings[index]); });
      }
      tbody.querySelectorAll(':scope > tr').forEach(function (row) {
        if (row.getAttribute('data-folio-mail-ready')) return;
        row.setAttribute('data-folio-mail-ready', '1');
        var cells = Array.prototype.slice.call(row.children);
        if (cells.length === 1 && cells[0].colSpan === 7) {
          row.classList.add('folio-mail-empty-row');
          cells[0].textContent = '';
          var empty = node('div', 'folio-mail-empty');
          var icon = node('i', 'fa fa-envelope-o'); icon.setAttribute('aria-hidden', 'true');
          empty.appendChild(icon); empty.appendChild(node('strong', '', label('empty_title')));
          empty.appendChild(node('p', '', label('empty_text'))); cells[0].appendChild(empty);
          return;
        }
        if (cells.length !== 7) return;
        var classes = ['time', 'recipient', 'purpose', 'status', 'channel', 'source', 'attempts'];
        cells.forEach(function (cell, index) {
          cell.classList.add('folio-mail-cell-' + classes[index]);
          cell.setAttribute('data-label', originalHeaders[index] || '');
        });
        if (cells[4].querySelector('.text-danger')) row.classList.add('is-failed');
        var address = node('span', 'folio-mail-address');
        while (cells[1].firstChild) address.appendChild(cells[1].firstChild);
        cells[1].appendChild(address);
        order.forEach(function (index) { row.appendChild(cells[index]); });
      });
      table.classList.add('folio-mail-resource-table');
    }
    function preparePager() {
      if (!pager || !state.results) return;
      var summary = Array.prototype.filter.call(pager.childNodes, function (item) { return item.nodeType === 3; }).map(function (item) { return item.textContent; }).join('').replace(/\s+/g, ' ').trim();
      setText(state.results, summary);
    }
    function syncLoading() {
      var busy = !!((stats && stats.classList.contains('maillog-loading')) || (tbody && tbody.classList.contains('maillog-loading')));
      root.setAttribute('aria-busy', busy ? 'true' : 'false');
      var clear = filter && filter.querySelector('.folio-mail-clear');
      if (clear) clear.disabled = busy;
    }
    preparePanels(); prepareStats(); prepareFilter(); prepareRows(); preparePager(); syncLoading();
    [[stats, prepareStats], [filter, prepareFilter], [tbody, prepareRows], [pager, preparePager]].forEach(function (entry) {
      if (!entry[0]) return;
      var observer = new MutationObserver(function () {
        if (active !== state || !root.isConnected) return;
        entry[1](); syncLoading();
      });
      // 原 AJAX 只替换这四个容器的直接子节点；不观察主题创建的内部节点。
      observer.observe(entry[0], { childList: true, attributes: true, attributeFilter: ['class'] });
      state.observers.push(observer);
    });
  }
  function scan() {
    var root = document.querySelector('body.admin-theme-folio .folio-admin-mail');
    if (active && active.root === root) return;
    cleanup();
    if (root) mount(root);
  }
  window.FolioAdminMail = { scan: scan };
  function start() {
    scan();
    new MutationObserver(scan).observe(document.body, { childList: true });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start, { once: true });
  else start();
}());
