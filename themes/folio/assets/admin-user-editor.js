/* Folio user editor: move the original fields, never replace IDs, values or save handlers. */
(function () {
  'use strict';
  if (window.FolioUserEditor) { window.FolioUserEditor.scan(); return; }
  var mounted = new WeakSet();
  function element(tag, className, value) {
    var node = document.createElement(tag);
    if (className) node.className = className;
    if (value != null) node.textContent = String(value);
    return node;
  }
  function scan() {
    if (!document.body || !document.body.classList.contains('admin-theme-folio')) return;
    var workspace = document.querySelector('.folio-admin-users');
    var modal = document.getElementById('modal-store');
    var form = modal && modal.querySelector('#form-store');
    var labels = workspace && workspace.querySelector('[data-folio-users-labels]');
    var editorLabels = workspace && workspace.querySelector('[data-folio-editor-labels]');
    if (!workspace || !modal || !form || !labels || mounted.has(modal)) return;
    var adjust = form.querySelector('#adjustBox'), addons = form.querySelector('#addonBox');
    if (!adjust || !addons || !form.querySelector('#level_id') || !form.querySelector('#uid')) return;
    mounted.add(modal);
    modal.classList.add('folio-user-editor');
    modal.setAttribute('aria-labelledby', 'modal-title');
    modal.setAttribute('aria-modal', 'true');
    var content = modal.querySelector('.modal-content');
    if (content) { content.classList.remove('animated'); content.classList.remove('flipInX'); }
    function label(key, fallback) { return (editorLabels || labels).getAttribute('data-' + key.replace(/_/g, '-')) || fallback || ''; }
    function groupFor(id) {
      var control = form.querySelector('#' + id);
      return control && control.closest('.form-group');
    }
    function groupLabel(id) {
      var group = groupFor(id), caption = group && group.querySelector('label');
      return caption ? caption.textContent.trim() : '';
    }
    function moveGroup(id, container) {
      var group = groupFor(id);
      if (!group) return;
      group.classList.add('folio-editor-field');
      var caption = group.querySelector('label');
      if (caption) caption.htmlFor = id;
      container.appendChild(group);
    }
    function shortSummary(details, key) {
      var summary = details.querySelector('summary');
      if (!summary) return;
      var original = summary.textContent.trim(), start = original.indexOf('（'), ending = original.lastIndexOf('）');
      var title = start > 0 ? original.slice(0, start) : original;
      summary.textContent = label(key, title);
      summary.classList.add('folio-editor-fold-heading');
      if (start >= 0 && ending > start) {
        var note = element('p', 'folio-editor-section-note', original.slice(start + 1, ending));
        summary.insertAdjacentElement('afterend', note);
      }
    }
    var main = element('section', 'folio-editor-main');
    var mainHeading = element('header', 'folio-editor-section-heading');
    mainHeading.appendChild(element('h3', '', label('editor_main_title', groupLabel('level_id'))));
    var mainHelp = label('editor_main_help');
    if (mainHelp) mainHeading.appendChild(element('p', '', mainHelp));
    main.appendChild(mainHeading);
    var mainFields = element('div', 'folio-editor-main-fields'); main.appendChild(mainFields);
    form.insertBefore(main, adjust);
    moveGroup('level_id', mainFields); moveGroup('expire_days', mainFields); moveGroup('expiretime', mainFields);
    var level = groupFor('level_id'); if (level) level.classList.add('folio-editor-field-wide');
    var days = groupFor('expire_days'), dayHelp = label('editor_days_help');
    if (days && dayHelp) {
      var dayControl = days.querySelector('#expire_days');
      dayControl.placeholder = '例如 30';
      var explanation = element('p', 'help-block folio-editor-days-help', dayHelp); explanation.id = 'folio-editor-days-help';
      dayControl.parentElement.appendChild(explanation); dayControl.setAttribute('aria-describedby', explanation.id);
    }
    var expiry = groupFor('expiretime'), expiryHelp = label('editor_expiry_help');
    var expiryNote = expiry && expiry.querySelector('.help-block');
    if (expiryNote && expiryHelp) expiryNote.textContent = expiryHelp;
    adjust.classList.add('folio-editor-adjustments'); shortSummary(adjust, 'editor_adjustment_title');
    var adjustments = element('div', 'folio-editor-adjustment-fields');
    ['upload_size', 'upload_limit', 'down_speed', 'space'].forEach(function (id) { moveGroup(id, adjustments); });
    adjust.appendChild(adjustments);
    addons.classList.add('folio-editor-addons'); shortSummary(addons, 'editor_addon_title');
    var addonGroups = element('div', 'folio-editor-addon-groups');
    [
      ['editor_bonus_title', 'bonus_limit', ['bonus_limit', 'bonus_expire']],
      ['editor_online_title', 'online_edit', ['online_edit', 'edit_expire']],
      ['editor_traffic_title', 'traffic_pack', ['traffic_pack', 'upload_traffic_pack']]
    ].forEach(function (spec) {
      var group = element('section', 'folio-editor-addon-group');
      group.appendChild(element('h4', '', label(spec[0], groupLabel(spec[1]))));
      spec[2].forEach(function (id) { moveGroup(id, group); }); addonGroups.appendChild(group);
    });
    addons.appendChild(addonGroups);
    var body = modal.querySelector('.modal-body'), rules = body && body.querySelector(':scope > .alert-info');
    if (rules) {
      var help = element('details', 'folio-editor-help');
      help.appendChild(element('summary', '', label('editor_help_title', rules.textContent.trim())));
      help.appendChild(rules); body.appendChild(help);
    }
    var header = modal.querySelector('.modal-header');
    var context = element('p', 'folio-editor-context'); context.id = 'folio-editor-user-context';
    if (header) header.appendChild(context);
    modal.setAttribute('aria-describedby', context.id);
    var footer = modal.querySelector('.modal-footer'), footerNote = label('editor_footer_note');
    if (footer && footerNote) footer.insertBefore(element('p', 'folio-editor-footer-note', footerNote), footer.firstChild);
    var close = modal.querySelector('.modal-header .close'), closeButton = footer && footer.querySelector('[data-dismiss="modal"]');
    if (close && closeButton) close.setAttribute('aria-label', closeButton.textContent.trim());
    form.querySelectorAll('.folio-editor-field .help-block').forEach(function (note, index) {
      var field = note.closest('.folio-editor-field'), control = field && field.querySelector('.form-control[id]');
      if (!control) return;
      if (!note.id) note.id = 'folio-editor-field-help-' + index;
      var previous = (control.getAttribute('aria-describedby') || '').split(/\s+/).filter(Boolean);
      if (previous.indexOf(note.id) < 0) previous.push(note.id);
      control.setAttribute('aria-describedby', previous.join(' '));
    });
    var opener = null;
    function syncContext() {
      var uid = Number(form.querySelector('#uid').value);
      var row = window.userRows && window.userRows[uid];
      context.textContent = (uid > 0 ? 'UID ' + uid : '') + (row && row.nickname ? ' · ' + String(row.nickname) : '');
      context.scrollTop = 0;
    }
    if (window.jQuery) {
      window.jQuery(modal).on('show.bs.modal.folioUserEditor', function () {
        if (!modal.contains(document.activeElement)) opener = document.activeElement;
        window.requestAnimationFrame(syncContext);
      }).on('shown.bs.modal.folioUserEditor', function () {
        syncContext(); if (body) body.scrollTop = 0;
        var first = form.querySelector('#level_id'); if (first) first.focus({ preventScroll: true });
      }).on('hidden.bs.modal.folioUserEditor', function () {
        if (opener && opener.isConnected) opener.focus({ preventScroll: true });
        else {
          var uid = Number(form.querySelector('#uid').value);
          var fallback = document.querySelector('.folio-admin-users a[href="javascript:setLevel(' + uid + ')"]') || document.querySelector('.folio-admin-users #searchToolbar input[name="kw"]');
          if (fallback) fallback.focus({ preventScroll: true });
        }
      });
    }
    // 自定义原生菜单会把 Escape 传给 Bootstrap，先让浏览器收起菜单，保留未保存的编辑。
    modal.addEventListener('keydown', function (event) {
      if (event.key === 'Escape' && window.CSS && CSS.supports('selector(select:open)') && modal.querySelector('select:open')) {
        event.stopPropagation();
      }
    }, true);
    modal.addEventListener('keydown', function (event) {
      if (event.key !== 'Tab') return;
      var fields = Array.prototype.filter.call(modal.querySelectorAll('a[href],button,input,select,textarea,summary,[tabindex]'), function (control) {
        return !control.disabled && control.type !== 'hidden' && control.tabIndex >= 0 && control.getClientRects().length > 0;
      });
      if (!fields.length) return;
      var first = fields[0], last = fields[fields.length - 1];
      if (event.shiftKey && (document.activeElement === first || document.activeElement === modal)) { event.preventDefault(); last.focus(); }
      else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
    });
  }
  window.FolioUserEditor = { scan: scan };
  function start() { scan(); new MutationObserver(scan).observe(document.body, { childList: true }); }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start, { once: true }); else start();
}());
