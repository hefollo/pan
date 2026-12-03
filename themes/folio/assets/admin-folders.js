/* Folio's read-only directory view keeps every server-rendered navigation URL. */
(function () {
  'use strict';
  if (window.folioAdminFoldersLoaded) return;
  window.folioAdminFoldersLoaded = true;
  var initialized = new WeakSet();

  function init() {
    var root = document.querySelector('body.admin-theme-folio .folio-admin-folders');
    if (!root || initialized.has(root)) return;
    initialized.add(root);
    var intro = root.querySelector('[data-folio-folders-intro]');
    if (!intro) return;
    var title = intro.querySelector('[data-folio-folder-title]');
    var current = root.querySelector('.folder-browser-heading h3');
    var folderInput = root.querySelector('input[name="folder"]');
    if (title && current && folderInput && Number(folderInput.value) > 0) title.textContent = current.textContent;
    var folders = root.querySelector('.folder-table');
    var views = intro.querySelector('.folio-folder-views');
    if (folders) {
      if (views) views.hidden = false;
      folders.setAttribute('role', 'table');
      var headers = Array.prototype.slice.call(folders.querySelectorAll('thead th'));
      var ownerIndex = headers.findIndex(function (th) { return th.classList.contains('folder-col-user'); });
      headers.forEach(function (th) { th.setAttribute('role', 'columnheader'); });
      folders.querySelectorAll('tbody tr').forEach(function (row) {
        var cells = Array.prototype.slice.call(row.children);
        var countIndex = ownerIndex >= 0 ? 3 : 2;
        row.setAttribute('role', 'row');
        cells.forEach(function (cell, index) {
          cell.setAttribute('role', 'cell');
          cell.dataset.folioColumn = headers[index] ? headers[index].textContent.trim() : '';
        });
        cells[0].classList.add('folio-folder-cell-id');
        cells[1].classList.add('folio-folder-cell-name');
        if (ownerIndex >= 0) cells[ownerIndex].classList.add('folio-folder-cell-owner');
        cells[countIndex].classList.add('folio-folder-cell-count');
        cells[countIndex + 1].classList.add('folio-folder-cell-share');
        cells[countIndex + 2].classList.add('folio-folder-cell-time');
        var link = row.querySelector('a.folder-entry');
        if (link) {
          row.tabIndex = 0;
          row.setAttribute('aria-label', link.textContent.trim());
          row.addEventListener('dblclick', function (event) {
            if (event.target.closest('a,button,input,select,textarea,label')) return;
            link.click();
          });
          row.addEventListener('keydown', function (event) {
            if (event.key !== 'Enter' || event.target !== row) return;
            event.preventDefault();
            link.click();
          });
        }
      });
      var mode = 'grid';
      try { mode = localStorage.getItem('folio.admin.folders.view') === 'list' ? 'list' : 'grid'; } catch (error) { /* Storage is optional. */ }
      function setView(value) {
        root.dataset.folioFolderView = value;
        intro.querySelectorAll('[data-folio-folder-view]').forEach(function (button) {
          button.setAttribute('aria-pressed', button.dataset.folioFolderView === value ? 'true' : 'false');
        });
      }
      setView(mode);
      intro.addEventListener('click', function (event) {
        var button = event.target.closest('[data-folio-folder-view]');
        if (!button) return;
        setView(button.dataset.folioFolderView);
        try { localStorage.setItem('folio.admin.folders.view', button.dataset.folioFolderView); } catch (error) { /* Storage is optional. */ }
      });
    }
    var files = root.querySelector('.folder-file-table');
    if (files) {
      var fileHeaders = Array.prototype.slice.call(files.querySelectorAll('thead th'));
      files.setAttribute('role', 'table');
      fileHeaders.forEach(function (th) { th.setAttribute('role', 'columnheader'); });
      files.querySelectorAll('tbody tr').forEach(function (row) {
        row.setAttribute('role', 'row');
        Array.prototype.forEach.call(row.children, function (cell, index) {
          cell.setAttribute('role', 'cell');
          cell.dataset.folioColumn = fileHeaders[index] ? fileHeaders[index].textContent.trim() : '';
          cell.classList.add('folio-folder-file-' + index);
        });
      });
    }
    root.classList.add('folio-folders-ready');
  }

  function start() {
    init();
    // Dynamic admin navigation swaps direct body children. Internal card updates
    // do not wake this observer, so this cannot re-trigger its own DOM changes.
    new MutationObserver(function (records) {
      if (records.some(function (record) { return record.addedNodes.length > 0; })) init();
    }).observe(document.body, { childList: true });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start, { once: true });
  else start();
}());
