(function () {
  'use strict';
  if (window.FolioAdminReplace) { window.FolioAdminReplace.scan(); return; }
  var active = null;

  function html(value) {
    return String(value == null ? '' : value).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  function safeUrl(value) {
    try {
      var url = new URL(String(value || ''), window.location.href);
      return url.origin === window.location.origin && /^https?:$/.test(url.protocol) ? html(url.href) : '';
    } catch (e) { return ''; }
  }
  function text(node, value) { if (node && node.textContent !== String(value)) node.textContent = value; }
  function cleanup() {
    if (!active) return;
    clearTimeout(active.timer);
    if (active.request) active.request.abort();
    if (window.jQuery) window.jQuery(active.table).off('.folioReplace');
    active = null;
  }
  function mount(root) {
    var $ = window.jQuery, table = root.querySelector('#listTable'), form = root.querySelector('#searchToolbar');
    if (!$ || !table || !form) return;
    var labelNode = root.querySelector('[data-folio-replace-labels]');
    if (!labelNode) return;
    var state = active = { root: root, table: table, form: form, timer: null, request: null, tries: 0 };
    function label(key) { return labelNode.getAttribute('data-label-' + key) || ''; }
    function tabs() {
      var value = $(form).find('[name="checked"]').val();
      root.querySelectorAll('[data-folio-replace-filter]').forEach(function (button) {
        var selected = button.getAttribute('data-folio-replace-filter') === value;
        button.classList.toggle('is-active', selected);
        button.setAttribute('aria-pressed', selected ? 'true' : 'false');
      });
    }
    function pending(value) {
      if (!Number.isFinite(Number(value))) return;
      var badge = root.querySelector('[data-folio-replace-pending]');
      text(root.querySelector('[data-folio-replace-pending-count]'), Math.max(0, Number(value)));
      if (badge) badge.hidden = false;
    }
    var notice = root.querySelector('.folio-replace-notice .alert');
    if (notice) {
      var count = notice.querySelector('b'), match = count && count.textContent.match(/\d+/);
      if (match) pending(match[0]);
      notice.textContent = '';
      var icon = document.createElement('i'); icon.className = 'fa fa-info-circle'; icon.setAttribute('aria-hidden', 'true');
      var message = document.createElement('span'); message.textContent = label('notice');
      notice.appendChild(icon); notice.appendChild(message);
    }
    var bulk = form.querySelector('[onclick="checkAll()"]'), bulkSlot = root.querySelector('[data-folio-replace-bulk]');
    if (bulk && bulkSlot) {
      text(bulk, label('bulk'));
      bulkSlot.appendChild(bulk);
    }
    var fields = [['kw', 'search'], ['checked', 'state'], ['source', 'source']];
    fields.forEach(function (field) {
      var input = form.querySelector('[name="' + field[0] + '"]');
      if (!input) return;
      var group = input.closest('.form-group'), id = 'folio-replace-' + field[0];
      input.id = id;
      var caption = document.createElement('label'); caption.htmlFor = id; caption.textContent = label(field[1]);
      group.insertBefore(caption, group.firstChild);
      group.classList.add('folio-replace-field', 'folio-replace-field-' + field[0]);
      if (field[0] === 'kw') input.placeholder = label('search-placeholder');
    });
    Array.prototype.forEach.call(form.children, function (group) {
      if (!group.querySelector('input,select,button,a')) group.hidden = true;
      if (group.querySelector('[type="submit"]')) group.classList.add('folio-replace-search-actions');
    });
    root.addEventListener('click', function (event) {
      var filter = event.target.closest('[data-folio-replace-filter]');
      if (filter && root.contains(filter)) {
        $(form).find('[name="checked"]').val(filter.getAttribute('data-folio-replace-filter'));
        tabs();
        if ($(table).data('bootstrap.table')) $(table).bootstrapTable('refresh', { pageNumber: 1 });
      }
      var action = event.target.closest('[data-folio-replace-action]');
      if (!action || !root.contains(action) || active !== state || !root.isConnected) return;
      var id = Number(action.getAttribute('data-id')), value = Number(action.getAttribute('data-value'));
      if (!Number.isSafeInteger(id) || id <= 0) return;
      var name = action.getAttribute('data-folio-replace-action');
      if (name === 'check' && typeof window.setChecked === 'function') window.setChecked(id, value);
      if (name === 'block' && typeof window.setBlock === 'function') window.setBlock(id, value);
      if (name === 'delete-file' && typeof window.delFile === 'function') window.delFile(id);
      if (name === 'delete-log' && typeof window.delLog === 'function') window.delLog(id);
    });
    form.addEventListener('change', tabs);
    form.addEventListener('reset', function () { setTimeout(tabs, 0); });
    tabs();

    function button(action, id, value, caption, className) {
      return '<button type="button" class="btn ' + className + '" data-folio-replace-action="' + action + '" data-id="' + Number(id) + '" data-value="' + Number(value) + '">' + html(caption) + '</button>';
    }
    function record(value, row) {
      var id = Number(row.id), fileId = Number(row.file_id), exists = Number(row.file_exists) === 1;
      var reviewed = Number(row.checked) === 1, source = row.source === 'edit' ? label('edit') : label('upload');
      var status = !exists ? label('deleted') : Number(row.block) === 1 ? label('blocked') : Number(row.block) === 2 ? label('pending-file') : label('normal');
      var statusClass = !exists ? 'is-deleted' : Number(row.block) === 1 ? 'is-blocked' : Number(row.block) === 2 ? 'is-pending' : 'is-normal';
      var who = Number(row.uid) > 0 ? 'UID ' + Number(row.uid) : label('guest');
      var out = '<article class="folio-replace-record' + (reviewed ? ' is-reviewed' : '') + '">';
      out += '<header class="folio-replace-record-meta"><h2>' + html(label('record')) + ' <span>#' + html(id) + '</span></h2><span class="folio-replace-source">' + html(source) + '</span><span class="folio-replace-review-state' + (reviewed ? ' is-reviewed' : '') + '"><i class="fa ' + (reviewed ? 'fa-check-circle-o' : 'fa-clock-o') + '" aria-hidden="true"></i>' + html(reviewed ? label('checked') : label('unchecked')) + '</span><time>' + html(row.addtime) + '</time></header>';
      out += '<div class="folio-replace-comparison" role="group" aria-label="' + html(label('snapshot-note')) + '"><div class="folio-replace-snapshot is-before"><span class="folio-replace-snapshot-label">' + html(label('before')) + '</span><strong title="' + html(row.old_name) + '">' + html(row.old_name || label('unknown')) + '</strong><small>' + html(row.old_size_text || '—') + '<span>·</span>' + html(row.old_type || label('unknown')) + '</small></div>';
      out += '<span class="folio-replace-change-arrow" aria-hidden="true"><i class="fa fa-long-arrow-right"></i></span><div class="folio-replace-snapshot is-after"><span class="folio-replace-snapshot-label">' + html(label('after')) + '</span><strong title="' + html(row.new_name) + '">' + html(row.new_name || label('unknown')) + '</strong><small>' + html(row.new_size_text || '—') + '<span>·</span>' + html(row.new_type || label('unknown')) + '</small></div></div>';
      out += '<footer class="folio-replace-record-footer"><div class="folio-replace-current-context"><span class="folio-replace-person"><i class="fa fa-user-o" aria-hidden="true"></i>' + html(who) + '</span><a class="folio-replace-ip" href="https://m.ip138.com/iplookup.asp?ip=' + html(encodeURIComponent(row.ip || '')) + '" target="_blank" rel="noopener noreferrer">' + html(row.ip) + '</a><span class="folio-replace-file-state ' + statusClass + '">' + html(label('current')) + ' · ' + html(status) + '</span></div><div class="folio-replace-record-actions">';
      if (exists) {
        var pageUrl = safeUrl(row.pageurl), viewUrl = safeUrl(row.viewurl);
        if (pageUrl) out += '<a href="' + pageUrl + '" target="_blank" rel="noopener" class="btn folio-replace-view">' + html(label('view')) + '<i class="fa fa-external-link" aria-hidden="true"></i></a>';
        if (viewUrl && Number(row.is_image) === 1) out += '<button type="button" class="btn js-preview" data-src="' + viewUrl + '">' + html(label('preview')) + '</button>';
      }
      out += button('check', id, reviewed ? 0 : 1, reviewed ? label('uncheck') : label('check'), reviewed ? 'folio-replace-secondary' : 'btn-primary');
      out += '<details class="folio-replace-more"><summary aria-label="' + html(label('more') + ' · ' + label('record') + ' #' + id) + '"><i class="fa fa-ellipsis-h" aria-hidden="true"></i></summary><div>';
      if (exists) {
        out += button('block', fileId, Number(row.block) === 1 ? 0 : 1, Number(row.block) === 1 ? label('unblock') : label('block'), 'folio-replace-danger');
        out += button('delete-file', fileId, 0, label('delete-file'), 'folio-replace-danger');
      }
      out += button('delete-log', id, 0, label('delete-log'), 'folio-replace-secondary');
      return out + '</div></details></div></footer></article>';
    }
    function refreshPending(data) {
      if (active !== state || !root.isConnected) return;
      var checked = $(form).find('[name="checked"]').val(), kw = $(form).find('[name="kw"]').val(), source = $(form).find('[name="source"]').val();
      if (checked === '0' && !kw && source === '-1') { pending(data.total); return; }
      if (state.request) state.request.abort();
      state.request = $.ajax({ url: 'ajax.php?act=replaceList', type: 'POST', dataType: 'json', data: { checked: 0, source: -1, kw: '', offset: 0, limit: 0 } }).done(function (result) {
        if (active === state && root.isConnected && result && result.total != null) pending(result.total);
      });
    }
    function initializeTable() {
      if (active !== state || !root.isConnected) return;
      var instance = $(table).data('bootstrap.table');
      if (!instance) {
        if (++state.tries < 100) state.timer = setTimeout(initializeTable, 100);
        return;
      }
      var heading = document.createElement('div'); heading.className = 'folio-replace-records-heading';
      var title = document.createElement('h2'); title.textContent = label('records');
      var total = document.createElement('span'); total.className = 'folio-replace-results'; total.setAttribute('role', 'status'); total.setAttribute('aria-live', 'polite');
      heading.appendChild(title); heading.appendChild(total);
      root.querySelector('.folio-replace-records').insertBefore(heading, root.querySelector('.folio-replace-records').firstChild);
      $(table).on('load-success.bs.table.folioReplace', function (event, data) {
        if (active !== state || !root.isConnected || !data) return;
        text(total, label('total-prefix') + (Number(data.total) || 0) + label('total-suffix'));
        tabs(); refreshPending(data);
      }).on('post-body.bs.table.folioReplace', function () { tabs(); });
      table.setAttribute('aria-label', label('records'));
      $(table).bootstrapTable('refreshOptions', {
        classes: 'table folio-replace-event-table', showHeader: false, showColumns: false, showToggle: false,
        columns: [{ field: '_folio_record', title: label('records'), formatter: record }],
        formatNoMatches: function () { return '<div class="folio-replace-empty"><i class="fa fa-check-circle-o" aria-hidden="true"></i><strong>' + html(label('empty-title')) + '</strong><p>' + html(label('empty-text')) + '</p></div>'; }
      });
    }
    initializeTable();
  }
  function scan() {
    var root = document.querySelector('body.admin-theme-folio .folio-admin-replace');
    if (active && active.root === root) return;
    cleanup();
    if (root) mount(root);
  }
  window.FolioAdminReplace = { scan: scan };
  function start() {
    scan();
    // 后台只替换 body 中动态标记之后的同级节点；不观察表格内部，避免渲染自触发。
    new MutationObserver(scan).observe(document.body, { childList: true });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start, { once: true });
  else start();
}());
