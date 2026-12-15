(function () {
  'use strict';
  if (window.__folioAdminFilesLoaded) return;
  window.__folioAdminFilesLoaded = true;
  var currentRoot = null;
  var $ = window.jQuery;
  if (!$) return;

  function label(root, key) {
    var source = root.querySelector('[data-folio-files-labels]');
    return source ? source.getAttribute('data-' + key.replace(/_/g, '-')) || '' : '';
  }
  function textNode(tag, className, value) {
    var node = document.createElement(tag);
    if (className) node.className = className;
    node.textContent = value == null ? '' : String(value);
    return node;
  }
  function setText(node, value) {
    if (node && node.textContent !== value) node.textContent = value;
  }
  function tableOf(root) {
    var table = root && root.querySelector('#listTable');
    return table && $(table).data('bootstrap.table') ? table : null;
  }
  function prepareFilters(root) {
    var form = root.querySelector('#searchToolbar');
    var destination = root.querySelector('.folio-files-filter-panel');
    if (!form || !destination) return;
    if (form.parentElement !== destination) destination.appendChild(form);
    if (form.getAttribute('data-folio-files-filter-ready')) return;
    form.setAttribute('data-folio-files-filter-ready', '1');
    var names = ['type', 'kw', 'uid', 'dstatus', 'orderby'];
    var labels = ['search_mode', 'keyword', 'owner', 'status', 'sort'];
    var groups = {};
    names.forEach(function (name, index) {
      var control = form.querySelector('[name="' + name + '"]');
      if (!control) return;
      var group = control.closest('.form-group');
      if (!group) return;
      var oldLabels = group.querySelectorAll('label');
      for (var i = 0; i < oldLabels.length; i++) oldLabels[i].remove();
      if (!control.id) control.id = 'folio-files-filter-' + name;
      var fieldLabel = textNode('label', '', label(root, labels[index]));
      fieldLabel.htmlFor = control.id;
      group.insertBefore(fieldLabel, group.firstChild);
      groups[name] = group;
      if (name === 'kw') control.placeholder = label(root, 'search_placeholder');
    });
    var submit = form.querySelector('[type=submit]');
    var actions = submit && submit.closest('.form-group');
    var oldBatch = form.querySelector(':scope > .btn-group');
    if (oldBatch) oldBatch.classList.add('folio-files-original-batch');
    var query = textNode('div', 'folio-files-query-row', '');
    [groups.type, groups.kw, actions].forEach(function (node) { if (node) query.appendChild(node); });
    if (actions) actions.classList.add('folio-files-search-actions');
    var filters = textNode('div', 'folio-files-filter-row', '');
    [groups.uid, groups.dstatus, groups.orderby].forEach(function (node) { if (node) filters.appendChild(node); });
    filters.id = 'folio-files-advanced-filters';
    var filterToggle = textNode('button', 'folio-files-filter-toggle', '');
    filterToggle.type = 'button';
    filterToggle.setAttribute('aria-controls', filters.id);
    var glyph = textNode('i', 'fa fa-sliders', ''); glyph.setAttribute('aria-hidden', 'true');
    filterToggle.appendChild(glyph);
    filterToggle.appendChild(textNode('span', '', label(root, 'filters') || '筛选'));
    filterToggle.appendChild(textNode('span', 'folio-files-filter-count', ''));
    if (actions) actions.appendChild(filterToggle);
    var open = !!((groups.uid && groups.uid.querySelector('input').value) || (groups.orderby && groups.orderby.querySelector('select').value !== '0'));
    function toggleFilters(next) {
      filters.hidden = !next;
      filterToggle.setAttribute('aria-expanded', next ? 'true' : 'false');
    }
    toggleFilters(open);
    filterToggle.addEventListener('click', function () { toggleFilters(filters.hidden); });
    root.addEventListener('keydown', function (event) {
      if (event.key === 'Escape' && filters.contains(event.target)) { toggleFilters(false); filterToggle.focus(); }
    });
    form.insertBefore(query, form.firstChild);
    form.insertBefore(filters, query.nextSibling);
    form.addEventListener('change', function (event) {
      syncStatus(root);
    });
    form.addEventListener('input', function () { syncStatus(root); });
    form.addEventListener('submit', function () { syncStatus(root); });
    form.addEventListener('click', function (event) {
      var reset = event.target.closest('a[href^="javascript:searchClear"]');
      if (reset) window.setTimeout(function () { if (root.isConnected) syncStatus(root); }, 0);
    });
  }
  function syncStatus(root) {
    var select = root.querySelector('#searchToolbar [name=dstatus]');
    if (!select) return;
    root.querySelectorAll('[data-folio-file-status]').forEach(function (button) {
      var selected = button.getAttribute('data-folio-file-status') === select.value;
      button.classList.toggle('is-active', selected);
      button.setAttribute('aria-pressed', selected ? 'true' : 'false');
    });
    var form = root.querySelector('#searchToolbar'), badge = root.querySelector('.folio-files-filter-count');
    if (form && badge) {
      var owner = form.querySelector('[name=uid]'), sort = form.querySelector('[name=orderby]');
      var count = (owner && owner.value.trim() ? 1 : 0) + (sort && sort.value !== '0' ? 1 : 0) + (select.value !== '-1' ? 1 : 0);
      setText(badge, count ? String(count) : ''); badge.hidden = !count;
    }
  }
  function syncSelection(root, table) {
    if (!table) return;
    var selected = $(table).bootstrapTable('getSelections').length;
    var counter = root.querySelector('[data-folio-files-selected]');
    if (counter) {
      if (!counter.hasAttribute('data-folio-initial-text')) counter.setAttribute('data-folio-initial-text', counter.textContent);
      setText(counter, selected ? label(root, 'selected').replace('{n}', String(selected)) : counter.getAttribute('data-folio-initial-text'));
    }
    root.querySelectorAll('[data-folio-file-bulk],[data-folio-file-clear]').forEach(function (button) { button.disabled = !selected; });
    var selectPage = root.querySelector('[data-folio-file-select-page]');
    if (selectPage) selectPage.disabled = !$(table).bootstrapTable('getData').length;
    root.classList.toggle('folio-files-has-selection', selected > 0);
  }
  function fileIdentity(root, tr, row, fields) {
    if (tr.hasAttribute('data-folio-file-ready')) return;
    tr.setAttribute('data-folio-file-ready', '1');
    var cells = tr.children;
    var nameIndex = fields.indexOf('name');
    var thumbIndex = fields.indexOf('thumb');
    var info = nameIndex >= 0 && cells[nameIndex].querySelector('.admin-file-info');
    if (info) {
      var identity = textNode('div', 'folio-file-identity', '');
      if (thumbIndex >= 0 && cells[thumbIndex].firstElementChild) {
        var visual = textNode('div', 'folio-file-visual', '');
        var extension = String(row.type || '').toLowerCase();
        visual.dataset.kind = /^(jpg|jpeg|png|gif|webp|svg|bmp|avif)$/.test(extension) ? 'image' : /^(mp4|mkv|mov|webm|avi)$/.test(extension) ? 'video' : /^(mp3|wav|flac|aac|ogg)$/.test(extension) ? 'audio' : /^(zip|rar|7z|gz|tar)$/.test(extension) ? 'archive' : 'document';
        visual.appendChild(cells[thumbIndex].firstElementChild.cloneNode(true));
        identity.appendChild(visual);
      }
      info.parentNode.insertBefore(identity, info);
      identity.appendChild(info);
      var meta = textNode('div', 'folio-file-metadata', '');
      meta.appendChild(textNode('span', '', [row.type || '', row.size || ''].filter(Boolean).join(' · ')));
      meta.appendChild(textNode('span', '', label(root, 'file_id') + ' ' + String(row.id)));
      var owner = textNode('span', '', '');
      if (Number(row.uid) > 0) {
        var ownerLink = textNode('a', '', 'UID ' + String(row.uid));
        ownerLink.href = './user.php?type=1&kw=' + encodeURIComponent(row.uid);
        ownerLink.target = '_blank';
        ownerLink.rel = 'noopener';
        owner.appendChild(ownerLink);
      } else owner.textContent = label(root, 'guest');
      meta.appendChild(owner);
      info.appendChild(meta);
    }
    // 精简视图和完整字段各有一份缩略图。加载失败时保留原按钮，仍可尝试查看原图。
    tr.querySelectorAll('.admin-file-thumb img').forEach(function (image) {
      function fallback() {
        var button = image.parentElement;
        if (!button) return;
        var icon = textNode('i', 'fa fa-file-image-o', '');
        icon.setAttribute('aria-hidden', 'true');
        button.setAttribute('aria-label', button.title + ' ' + image.alt);
        image.replaceWith(icon);
      }
      if (image.complete && !image.naturalWidth) fallback();
      else image.addEventListener('error', fallback, {once:true});
    });
    var timeIndex = fields.indexOf('addtime');
    if (timeIndex >= 0) {
      var time = textNode('div', 'folio-file-time', '');
      time.appendChild(textNode('span', '', String(row.addtime || '')));
      time.appendChild(textNode('small', '', label(root, 'last_download') + ' ' + String(row.lasttime || '—')));
      cells[timeIndex].textContent = '';
      cells[timeIndex].appendChild(time);
    }
    var ipIndex = fields.indexOf('ip');
    if (ipIndex >= 0) {
      var activity = textNode('div', 'folio-file-activity', '');
      var ip = textNode('a', '', String(row.ip || '—'));
      ip.href = 'https://m.ip138.com/iplookup.asp?ip=' + encodeURIComponent(row.ip || '');
      ip.target = '_blank';
      ip.rel = 'noreferrer noopener';
      activity.appendChild(ip);
      var count = Number(row.count);
      activity.appendChild(textNode('small', '', label(root, 'downloads').replace('{n}', String(isFinite(count) ? count : 0))));
      cells[ipIndex].textContent = '';
      cells[ipIndex].appendChild(activity);
    }
  }
  function enhance(root, loaded) {
    if (!root || !root.isConnected) return;
    var table = tableOf(root);
    prepareFilters(root);
    syncStatus(root);
    if (!table) return;
    var tableWorkspace = table.closest('.bootstrap-table');
    var resultHeading = root.querySelector('[data-folio-files-results-heading]');
    var bulkBar = root.querySelector('[data-folio-files-bulk]');
    if (tableWorkspace && resultHeading && resultHeading.parentElement !== tableWorkspace) {
      tableWorkspace.insertBefore(resultHeading, tableWorkspace.firstChild);
      if (bulkBar) tableWorkspace.insertBefore(bulkBar, resultHeading.nextSibling);
    }
    var filterPanel = root.querySelector('.folio-files-filter-panel');
    if (tableWorkspace && filterPanel && filterPanel.parentElement !== tableWorkspace) tableWorkspace.insertBefore(filterPanel, bulkBar || resultHeading.nextSibling);
    var tabs = root.querySelector('.folio-files-status-nav'), context = root.querySelector('.folio-files-list-context');
    if (tabs && context && tabs.parentElement !== context) context.appendChild(tabs);
    var controls = root.querySelector('.folio-files-view-controls'), nativeToolbar = tableWorkspace && tableWorkspace.querySelector('.fixed-table-toolbar');
    if (nativeToolbar && controls && nativeToolbar.parentElement !== controls) controls.appendChild(nativeToolbar);
    if (controls && !controls.querySelector('[data-folio-file-refresh]')) {
      var refresh = textNode('button', 'folio-files-refresh', ''); refresh.type = 'button';
      refresh.setAttribute('data-folio-file-refresh', ''); refresh.setAttribute('aria-label', label(root, 'refresh') || '刷新文件'); refresh.title = refresh.getAttribute('aria-label');
      var refreshIcon = textNode('i', 'fa fa-refresh', ''); refreshIcon.setAttribute('aria-hidden', 'true'); refresh.appendChild(refreshIcon); controls.appendChild(refresh);
    }
    if (loaded) root.setAttribute('data-folio-files-loaded', '1');
    var headings = table.querySelectorAll('thead tr:last-child th');
    var fields = Array.from(headings).map(function (th) {
      var field = th.getAttribute('data-field') || 'selection';
      th.setAttribute('data-folio-field', field);
      return field;
    });
    var data = $(table).bootstrapTable('getData');
    var options = $(table).bootstrapTable('getOptions');
    var total = Number(options.totalRows);
    // The theme script can arrive after load-success. A populated table or a
    // completed empty view is authoritative only while its loader is closed.
    var loadingIndicator = tableWorkspace && tableWorkspace.querySelector('.fixed-table-loading');
    var isLoading = loadingIndicator && loadingIndicator.classList.contains('open');
    var hasEmptyResult = !!table.querySelector('.no-records-found');
    if (!isLoading && (data.length > 0 || total > 0 || hasEmptyResult)) root.setAttribute('data-folio-files-loaded', '1');
    table.querySelectorAll('tbody tr[data-index]').forEach(function (tr) {
      Array.from(tr.children).forEach(function (cell, index) { if (fields[index]) cell.setAttribute('data-folio-field', fields[index]); });
      var row = data[Number(tr.getAttribute('data-index'))];
      if (row) fileIdentity(root, tr, row, fields);
    });
    table.querySelectorAll('.admin-block-cur,.admin-block-opts>a').forEach(function (control) {
      control.setAttribute('role', 'button');
      control.setAttribute('tabindex', '0');
      control.setAttribute('aria-label', label(root, 'status') + '：' + control.textContent);
    });
    var empty = table.querySelector('.no-records-found td');
    if (empty && !empty.querySelector('.folio-files-empty')) {
      empty.textContent = '';
      var state = textNode('div', 'folio-files-empty', '');
      var icon = textNode('i', 'fa fa-search', '');
      icon.setAttribute('aria-hidden', 'true');
      state.appendChild(icon);
      state.appendChild(textNode('strong', '', label(root, 'empty_title')));
      state.appendChild(textNode('p', '', label(root, 'empty_text')));
      empty.appendChild(state);
    }
    if (root.hasAttribute('data-folio-files-loaded')) {
      setText(root.querySelector('[data-folio-files-result-count]'), label(root, 'total').replace('{n}', String(isFinite(total) ? total : data.length)));
    }
    syncSelection(root, table);
  }
  function initialize() {
    if (!document.body || !document.body.classList.contains('admin-theme-folio')) return null;
    var root = document.querySelector('.folio-admin-files');
    if (!root) { currentRoot = null; return null; }
    if (root === currentRoot) return root;
    currentRoot = root;
    var library = root.querySelector('.folio-files-library');
    var heading = root.querySelector('[data-folio-files-results-heading]');
    var bulk = root.querySelector('[data-folio-files-bulk]');
    if (library && heading) library.insertBefore(heading, library.firstChild);
    if (library && bulk) library.insertBefore(bulk, heading ? heading.nextSibling : library.firstChild);
    var view = 'list';
    try { if (window.localStorage.getItem('folio-admin-files-view') === 'cards') view = 'cards'; } catch (ignore) {}
    function setView(next) {
      root.classList.toggle('folio-files-card-view', next === 'cards');
      root.querySelectorAll('[data-folio-file-view]').forEach(function (button) { button.setAttribute('aria-pressed', button.getAttribute('data-folio-file-view') === next ? 'true' : 'false'); });
    }
    setView(view);
    root.addEventListener('click', function (event) {
      var stateButton = event.target.closest('.admin-block-cur');
      if (stateButton) window.setTimeout(function () {
        var group = stateButton.closest('.admin-block-pick');
        var currentOption = group && group.querySelector('.admin-block-opts>a.on');
        if (group && group.classList.contains('is-open') && currentOption) currentOption.focus();
      }, 0);
      var status = event.target.closest('[data-folio-file-status]');
      if (status) {
        var select = root.querySelector('#searchToolbar [name=dstatus]');
        var table = tableOf(root);
        if (select && table) {
          select.value = status.getAttribute('data-folio-file-status');
          syncStatus(root);
          $(table).bootstrapTable('refresh', {pageNumber: 1});
        }
        return;
      }
      if (event.target.closest('[data-folio-file-refresh]')) {
        var refreshTable = tableOf(root); if (refreshTable) $(refreshTable).bootstrapTable('refresh');
        return;
      }
      var viewButton = event.target.closest('[data-folio-file-view]');
      if (viewButton) {
        view = viewButton.getAttribute('data-folio-file-view');
        setView(view);
        try { window.localStorage.setItem('folio-admin-files-view', view); } catch (ignore) {}
        return;
      }
      var fields = event.target.closest('[data-folio-file-fields]');
      if (fields) {
        var expanded = root.classList.toggle('folio-files-show-all');
        fields.setAttribute('aria-pressed', expanded ? 'true' : 'false');
        return;
      }
      var bulkButton = event.target.closest('[data-folio-file-bulk]');
      if (bulkButton && !bulkButton.disabled && tableOf(root) && typeof window.operation === 'function') {
        window.operation(Number(bulkButton.getAttribute('data-folio-file-bulk')));
        return;
      }
      var clear = event.target.closest('[data-folio-file-clear]');
      if (clear && !clear.disabled && tableOf(root)) $(tableOf(root)).bootstrapTable('uncheckAll');
      var selectPage = event.target.closest('[data-folio-file-select-page]');
      if (selectPage && !selectPage.disabled && tableOf(root)) $(tableOf(root)).bootstrapTable('checkAll');
    });
    root.addEventListener('keydown', function (event) {
      var stateControl = event.target.closest('.admin-block-cur,.admin-block-opts>a');
      if (!stateControl) return;
      if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); stateControl.click(); }
      if (event.key === 'Escape') {
        var group = stateControl.closest('.admin-block-pick');
        if (group) {
          group.classList.remove('is-open');
          var current = group.querySelector('.admin-block-cur');
          if (current) current.focus();
        }
      }
    });
    prepareFilters(root);
    window.requestAnimationFrame(function () { enhance(root); });
    return root;
  }
  $(document).on('post-body.bs.table.folioFiles post-header.bs.table.folioFiles column-switch.bs.table.folioFiles load-success.bs.table.folioFiles', '.folio-admin-files #listTable', function (event) {
    var root = initialize();
    if (root && root.contains(this)) enhance(root, event.type === 'load-success');
  });
  $(document).on('check.bs.table.folioFiles uncheck.bs.table.folioFiles check-all.bs.table.folioFiles uncheck-all.bs.table.folioFiles', '.folio-admin-files #listTable', function () {
    var root = initialize();
    if (root && root.contains(this)) syncSelection(root, this);
  });
  function start() {
    initialize();
    // Dynamic admin navigation inserts siblings after its body-level marker.
    // Nested table updates are handled by table events, never by this observer.
    new MutationObserver(function () { initialize(); }).observe(document.body, {childList: true});
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start, {once: true});
  else start();
}());
