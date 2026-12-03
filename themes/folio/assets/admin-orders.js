/* Order presentation only: original POST forms, confirmations and paging URLs stay intact. */
(function () {
  'use strict';
  if (window.FolioAdminOrders) { window.FolioAdminOrders.scan(); return; }
  var initialized = new WeakSet();
  function node(tag, className, text) {
    var el = document.createElement(tag);
    if (className) el.className = className;
    if (text != null) el.textContent = String(text);
    return el;
  }
  function moveContents(source, target) { while (source.firstChild) target.appendChild(source.firstChild); }
  function scan() {
    var root = document.querySelector('body.admin-theme-folio .folio-admin-orders');
    if (!root || initialized.has(root)) return;
    var labels = root.querySelector('[data-folio-orders-labels]');
    var panel = root.querySelector('.folio-orders-source .panel');
    var table = panel && panel.querySelector('table');
    if (!labels || !panel || !table) return;
    var headings = Array.prototype.slice.call(table.querySelectorAll('thead th'));
    if (headings.length !== 10) return;
    initialized.add(root);
    function label(key) { return labels.getAttribute('data-' + key) || ''; }
    var body = panel.querySelector('.panel-body');
    var summary = body && Array.prototype.filter.call(body.children, function (el) { return el.tagName === 'B'; });
    if (summary && summary.length === 2) {
      root.querySelector('[data-folio-orders-paid-count]').appendChild(summary[0]);
      root.querySelector('[data-folio-orders-paid-amount]').appendChild(summary[1]);
      root.querySelector('[data-folio-orders-metrics]').hidden = false;
      // Only the known summary sentence remains after its two values and controls move.
      body.classList.add('folio-orders-original-summary');
    }
    var statusNav = root.querySelector('[data-folio-orders-status]');
    if (body && statusNav) {
      body.querySelectorAll('a[href]').forEach(function (link) {
        if (link.classList.contains('btn-primary')) link.setAttribute('aria-current', 'page');
        statusNav.appendChild(link);
      });
      var clean = body.querySelector('form input[name="do"][value="clean"]');
      var cleanSlot = root.querySelector('[data-folio-orders-clean]');
      if (clean && cleanSlot) cleanSlot.appendChild(clean.form);
    }
    var headingSlot = root.querySelector('[data-folio-orders-list-heading]');
    if (headingSlot) { panel.insertBefore(headingSlot, panel.firstChild); headingSlot.hidden = false; }
    var names = ['number', 'user', 'plan', 'amount', 'method', 'grants', 'status', 'created', 'paid', 'actions'];
    var visibleLabels = { 0: 'order-head', 1: 'user-head', 3: 'amount-head', 6: 'status-head', 7: 'time-head', 9: 'actions-head' };
    table.setAttribute('role', 'table');
    headings.forEach(function (th, index) {
      th.classList.add('folio-order-col-' + names[index]);
      th.setAttribute('role', 'columnheader');
      if (visibleLabels[index]) th.textContent = label(visibleLabels[index]);
      else th.hidden = true;
    });
    var rows = [];
    table.querySelectorAll('tbody tr').forEach(function (row) {
      var cells = Array.prototype.slice.call(row.children);
      if (cells.length !== 10) {
        if (cells.length === 1 && cells[0].colSpan === 10) {
          cells[0].textContent = '';
          var empty = node('div', 'folio-orders-empty');
          var icon = node('i', 'fa fa-inbox'); icon.setAttribute('aria-hidden', 'true');
          empty.appendChild(icon); empty.appendChild(node('strong', '', label('empty-title'))); empty.appendChild(node('p', '', label('empty-text')));
          cells[0].appendChild(empty);
          row.classList.add('folio-order-empty-row');
        }
        return;
      }
      rows.push({ element: row, search: [cells[0].textContent, cells[1].textContent, cells[2].textContent, cells[5].textContent].join(' ').toLocaleLowerCase() });
      row.setAttribute('role', 'row');
      cells.forEach(function (cell, index) {
        cell.classList.add('folio-order-col-' + names[index]); cell.setAttribute('role', 'cell');
        cell.setAttribute('data-folio-order-column', visibleLabels[index] ? label(visibleLabels[index]) : headings[index].textContent);
      });
      var identity = node('div', 'folio-order-identifiers');
      moveContents(cells[0], identity); cells[0].appendChild(identity);
      var identifiers = identity.querySelectorAll('small');
      if (identifiers[0]) identifiers[0].classList.add('folio-order-trade-no');
      if (identifiers[1]) {
        var reference = node('div', 'folio-order-channel-reference');
        reference.appendChild(node('span', '', label('channel-reference'))); reference.appendChild(identifiers[1]); identity.appendChild(reference);
      }
      var product = node('div', 'folio-order-product'); moveContents(cells[2], product); cells[0].appendChild(product);
      var grants = node('details', 'folio-order-grants'); grants.appendChild(node('summary', '', label('grant-details')));
      var grantBody = node('div', 'folio-order-grant-lines'); moveContents(cells[5], grantBody); grants.appendChild(grantBody); cells[0].appendChild(grants);
      var amount = node('strong', 'folio-order-price'); moveContents(cells[3], amount); cells[3].appendChild(amount);
      var method = node('span', 'folio-order-payment-method'); moveContents(cells[4], method); cells[3].appendChild(method);
      var time = node('div', 'folio-order-times');
      var created = node('div', 'folio-order-time'); created.appendChild(node('span', '', label('created-label'))); var createdValue = node('span'); moveContents(cells[7], createdValue); created.appendChild(createdValue); time.appendChild(created);
      var paid = node('div', 'folio-order-time'); paid.appendChild(node('span', '', label('paid-label'))); var paidValue = node('span'); moveContents(cells[8], paidValue); paid.appendChild(paidValue); time.appendChild(paid); cells[7].appendChild(time);
      [2, 4, 5, 8].forEach(function (index) { cells[index].hidden = true; });
      cells[9].querySelectorAll('form').forEach(function (form) {
        var action = form.querySelector('input[name="do"]');
        if (action) form.setAttribute('data-folio-order-action', action.value);
      });
    });
    var search = root.querySelector('[data-folio-orders-search]');
    var input = root.querySelector('#folio-orders-page-query');
    var result = root.querySelector('[data-folio-orders-page-count]');
    var noMatch = node('tr', 'folio-order-search-empty'); noMatch.hidden = true;
    var noMatchCell = node('td'); noMatchCell.colSpan = 10;
    var noMatchBody = node('div', 'folio-orders-empty'); noMatchBody.appendChild(node('strong', '', label('no-match-title'))); noMatchBody.appendChild(node('p', '', label('no-match-text'))); noMatchCell.appendChild(noMatchBody); noMatch.appendChild(noMatchCell);
    if (rows.length) table.querySelector('tbody').appendChild(noMatch);
    function filter() {
      var query = input ? input.value.trim().toLocaleLowerCase() : '', visible = 0;
      rows.forEach(function (item) { var match = !query || item.search.indexOf(query) >= 0; item.element.hidden = !match; if (match) visible++; });
      noMatch.hidden = visible > 0 || rows.length === 0;
      if (result) result.textContent = label('page-count').replace('{n}', String(visible)).replace('{total}', String(rows.length));
    }
    if (search && rows.length) search.hidden = false;
    if (input) input.addEventListener('input', filter);
    var clear = root.querySelector('[data-folio-orders-clear]');
    if (clear) clear.addEventListener('click', function () { if (input) { input.value = ''; filter(); input.focus(); } });
    filter(); root.classList.add('folio-orders-ready');
  }
  window.FolioAdminOrders = { scan: scan };
  function start() {
    scan();
    // Admin navigation replaces body-level siblings; no table-internal observation.
    new MutationObserver(scan).observe(document.body, { childList: true });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start, { once: true });
  else start();
}());
