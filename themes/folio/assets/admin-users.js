(function () {
  'use strict';
  if (window.__folioAdminUsersLoaded) return;
  window.__folioAdminUsersLoaded = true;
  var $ = window.jQuery, currentRoot = null;
  var opened = null, popoverNumber = 0;
  if (!$) return;
  function label(root, key) {
    var source = root.querySelector('[data-folio-users-labels]');
    return source ? source.getAttribute('data-' + key.replace(/_/g, '-')) || '' : '';
  }
  function node(tag, cls, text) {
    var out = document.createElement(tag);
    if (cls) out.className = cls;
    out.textContent = text == null ? '' : String(text);
    return out;
  }
  function setText(element, text) { if (element && element.textContent !== text) element.textContent = text; }
  function closePopover(restoreFocus) {
    if (!opened) return;
    var previous = opened; opened = null;
    previous.content.hidden = true;
    if (previous.home.isConnected) previous.home.appendChild(previous.content);
    previous.panel.remove();
    previous.trigger.setAttribute('aria-expanded', 'false');
    previous.trigger.removeAttribute('aria-controls');
    if (restoreFocus && previous.trigger.isConnected) previous.trigger.focus({preventScroll: true});
  }
  function positionPopover() {
    if (!opened) return;
    var anchor = opened.trigger.getBoundingClientRect(), panel = opened.panel;
    var box = panel.getBoundingClientRect(), gap = 12;
    panel.style.left = Math.max(gap, Math.min(anchor.right - box.width, window.innerWidth - box.width - gap)) + 'px';
    panel.style.top = Math.max(gap, Math.min(anchor.bottom + 6, window.innerHeight - box.height - gap)) + 'px';
  }
  function openPopover(root, trigger, kind) {
    if (opened && opened.trigger === trigger) { closePopover(true); return; }
    closePopover(false);
    var home = trigger.parentElement, content = home.querySelector(kind === 'quota' ? '.folio-user-quota-body' : '.folio-user-more-body');
    if (!content) return;
    var panel = node('div', 'folio-user-popover is-' + kind, '');
    panel.id = 'folio-user-popover-' + (++popoverNumber);
    panel.setAttribute('role', kind === 'quota' ? 'dialog' : 'menu');
    panel.setAttribute('aria-label', label(root, kind === 'quota' ? 'quota_column' : 'more'));
    if (kind === 'quota') {
      var header = node('header', 'folio-user-popover-header', '');
      var title = node('div', '', '');
      title.appendChild(node('strong', '', label(root, 'quota_column')));
      title.appendChild(node('small', '', trigger.getAttribute('data-folio-user-context')));
      var close = node('button', 'folio-user-popover-close', '×');
      close.type = 'button'; close.setAttribute('aria-label', label(root, 'close_label'));
      close.addEventListener('click', function () { closePopover(true); });
      header.appendChild(title); header.appendChild(close); panel.appendChild(header);
    }
    content.hidden = false; panel.appendChild(content); document.body.appendChild(panel);
    opened = {panel: panel, content: content, home: home, trigger: trigger, root: root};
    trigger.setAttribute('aria-expanded', 'true'); trigger.setAttribute('aria-controls', panel.id);
    if (kind === 'menu') content.querySelectorAll('a').forEach(function (link) { link.setAttribute('role', 'menuitem'); });
    positionPopover();
    var first = panel.querySelector('button,a');
    if (first) first.focus({preventScroll: true});
  }
  function activeTable(root) {
    var table = root && root.querySelector('#listTable');
    return table && $(table).data('bootstrap.table') ? table : null;
  }
  function syncStatus(root) {
    var select = root.querySelector('#searchToolbar [name=dstatus]');
    if (!select) return;
    // The endpoint filters enable directly: 1 is enabled, 0 is blocked.
    // Only the legacy option captions were reversed; the request stays intact.
    Array.from(select.options).forEach(function (option) {
      if (option.value === '1') setText(option, label(root, 'normal'));
      if (option.value === '0') setText(option, label(root, 'blocked'));
    });
    root.querySelectorAll('[data-folio-user-status]').forEach(function (button) {
      var selected = button.getAttribute('data-folio-user-status') === select.value;
      button.classList.toggle('is-active', selected);
      button.setAttribute('aria-pressed', selected ? 'true' : 'false');
    });
  }
  function prepareFilters(root) {
    var form = root.querySelector('#searchToolbar'), slot = root.querySelector('.folio-users-filter-panel');
    if (!form || !slot) return;
    if (form.parentElement !== slot) slot.appendChild(form);
    if (form.hasAttribute('data-folio-users-ready')) return;
    form.setAttribute('data-folio-users-ready', '1');
    ['type', 'kw', 'dstatus'].forEach(function (name, i) {
      var control = form.querySelector('[name="' + name + '"]');
      var group = control && control.closest('.form-group');
      if (!group) return;
      group.setAttribute('data-folio-user-filter', name);
      group.querySelectorAll('label').forEach(function (old) { old.remove(); });
      if (!control.id) control.id = 'folio-users-filter-' + name;
      var fieldLabel = node('label', '', label(root, ['search_mode', 'keyword', 'status'][i]));
      fieldLabel.htmlFor = control.id;
      group.insertBefore(fieldLabel, group.firstChild);
      if (name === 'kw') control.placeholder = label(root, 'search_placeholder');
    });
    var submit = form.querySelector('[type=submit]');
    if (submit) submit.closest('.form-group').classList.add('folio-users-search-actions');
    form.addEventListener('change', function (event) { if (event.target.name === 'dstatus') syncStatus(root); });
    form.addEventListener('submit', function () { syncStatus(root); });
    form.addEventListener('click', function (event) {
      if (event.target.closest('a[href^="javascript:searchClear"]')) window.setTimeout(function () { if (root.isConnected) syncStatus(root); }, 0);
    });
  }
  function expireText(root, value) {
    if (!value) return label(root, 'permanent');
    var time = new Date(String(value).replace(/-/g, '/')).getTime();
    return String(value) + (isFinite(time) && time <= Date.now() ? ' ' + label(root, 'expired') : '');
  }
  function limitText(root, value, unit) {
    var n = parseInt(value, 10);
    return n === 0 ? label(root, 'unlimited') : String(n) + ' ' + unit;
  }
  function quotaGroup(title, lines, fallback) {
    var group = node('section', 'folio-user-quota-group', '');
    group.appendChild(node('h3', '', title));
    if (lines.length) {
      var list = node('ul', '', '');
      lines.forEach(function (text) { list.appendChild(node('li', '', text)); });
      group.appendChild(list);
    } else group.appendChild(node('p', 'folio-user-muted', fallback));
    return group;
  }
  function quotaContent(root, cell, row) {
    var original = node('div', 'folio-user-original-quota', '');
    while (cell.firstChild) original.appendChild(cell.firstChild);
    cell.appendChild(original);
    var enhanced = node('div', 'folio-user-quota', '');
    var usage = [];
    if (row.space_text) usage.push(label(root, 'storage_usage') + '：' + row.space_text);
    if (row.traffic_used) usage.push(label(root, 'share_usage') + '：' + row.traffic_used);
    if (row.upload_traffic_used) usage.push(label(root, 'upload_usage') + '：' + row.upload_traffic_used);
    var overrides = [];
    [['upload_size', 'upload_size', 'MB'], ['upload_limit', 'upload_limit', label(root, 'per_day')], ['space', 'personal_space', 'MB']].forEach(function (spec) {
      if (parseInt(row[spec[0]], 10) >= 0) overrides.push(label(root, spec[1]) + '：' + limitText(root, row[spec[0]], spec[2]));
    });
    var speed = parseInt(row.down_speed, 10);
    if (speed >= 0) overrides.push(label(root, 'down_speed') + '：' + (speed === 0 ? label(root, 'unlimited') : (speed >= 1024 ? String(Math.round(speed / 1024 * 10) / 10) + ' MB/s' : String(speed) + ' KB/s')));
    if (overrides.length) overrides.push(Number(row.level_id) > 0 ? label(root, 'follow_level_expiry') : label(root, 'expires') + '：' + expireText(root, row.expiretime));
    var addons = [];
    if (parseInt(row.bonus_limit, 10) > 0) addons.push(label(root, 'bonus') + ' +' + String(parseInt(row.bonus_limit, 10)) + ' · ' + expireText(root, row.bonus_expire));
    if (parseInt(row.online_edit, 10) === 1) addons.push(label(root, 'online_edit') + ' · ' + expireText(root, row.edit_expire));
    if (parseFloat(row.traffic_pack_gb) > 0) addons.push(label(root, 'share_pack') + '：' + row.traffic_pack_gb + ' GB · ' + label(root, 'permanent'));
    if (parseFloat(row.upload_traffic_pack_gb) > 0) addons.push(label(root, 'upload_pack') + '：' + row.upload_traffic_pack_gb + ' GB · ' + label(root, 'permanent'));
    if (Array.isArray(row.space_packs)) row.space_packs.forEach(function (pack) { addons.push(label(root, 'space_pack') + ' +' + String(pack.size) + ' · ' + String(pack.expire) + ' ' + label(root, 'expires')); });
    var details = node('div', 'folio-user-quota-details', '');
    var summary = node('button', 'folio-user-quota-trigger', '');
    summary.type = 'button'; summary.setAttribute('data-folio-user-popover', 'quota');
    summary.setAttribute('data-folio-user-context', (row.nickname || '') + ' · UID ' + row.uid);
    summary.setAttribute('aria-expanded', 'false'); summary.setAttribute('aria-haspopup', 'dialog');
    if (row.space_text) summary.appendChild(node('span', 'folio-user-space', row.space_text));
    summary.appendChild(node('span', 'folio-user-quota-caption', label(root, 'quota_details')));
    details.appendChild(summary);
    var body = node('div', 'folio-user-quota-body', '');
    body.hidden = true;
    body.appendChild(quotaGroup(label(root, 'adjustments'), overrides, label(root, 'none_adjustments')));
    body.appendChild(quotaGroup(label(root, 'addons'), addons, label(root, 'none_addons')));
    if (usage.length) body.appendChild(quotaGroup(label(root, 'usage'), usage, ''));
    details.appendChild(body);
    enhanced.appendChild(details);
    cell.appendChild(enhanced);
  }
  function enhanceRow(root, tr, row, roles) {
    if (tr.hasAttribute('data-folio-user-ready')) return;
    tr.setAttribute('data-folio-user-ready', '1');
    var cells = tr.children;
    var identityIndex = roles.indexOf('identity');
    if (identityIndex >= 0) {
      var cell = cells[identityIndex], avatar = cell.querySelector('.user-avatar'), nick = cell.querySelector('.user-nick');
      var identity = node('div', 'folio-user-identity', '');
      if (avatar) identity.appendChild(avatar);
      var words = node('div', 'folio-user-identity-words', '');
      if (nick) { if (!nick.textContent.trim()) nick.textContent = label(root, 'unnamed'); words.appendChild(nick); }
      else words.appendChild(node('span', 'user-nick', row.nickname || label(root, 'unnamed')));
      var meta = node('div', 'folio-user-identity-meta', '');
      meta.appendChild(node('span', 'folio-user-uid', 'UID ' + String(row.uid)));
      meta.appendChild(node('span', 'folio-user-login-type', row.type || '—'));
      words.appendChild(meta);
      identity.appendChild(words);
      cell.textContent = '';
      cell.appendChild(identity);
    }
    var quotaIndex = roles.indexOf('quota');
    if (quotaIndex >= 0) quotaContent(root, cells[quotaIndex], row);
    var levelIndex = roles.indexOf('level');
    if (levelIndex >= 0) {
      var levelCell = cells[levelIndex], gradeLink = levelCell.querySelector('a'), expiry = levelCell.querySelector('small');
      if (gradeLink) {
        gradeLink.classList.add('folio-user-level-name');
        if (expiry) gradeLink.appendChild(expiry);
        levelCell.querySelectorAll('br').forEach(function (br) { br.remove(); });
      }
    }
    var stateIndex = roles.indexOf('state');
    if (stateIndex >= 0) {
      var state = cells[stateIndex].querySelector('a');
      if (state) setText(state, label(root, Number(row.enable) === 1 ? 'normal' : 'blocked'));
    }
    var actionIndex = roles.indexOf('actions');
    if (actionIndex >= 0) {
      var actionCell = cells[actionIndex], actions = Array.from(actionCell.querySelectorAll('a'));
      var wrapper = node('div', 'folio-user-actions', ''), primary = node('div', 'folio-user-primary-actions', '');
      var more = node('div', 'folio-user-more', ''), moreBody = node('div', 'folio-user-more-body', '');
      var moreToggle = node('button', 'folio-user-more-toggle', label(root, 'more'));
      moreToggle.type = 'button'; moreToggle.setAttribute('data-folio-user-popover', 'menu');
      moreToggle.setAttribute('aria-expanded', 'false'); moreToggle.setAttribute('aria-haspopup', 'menu');
      moreBody.hidden = true; more.appendChild(moreToggle);
      actions.forEach(function (link) {
        var href = link.getAttribute('href') || '';
        if (href.indexOf('javascript:setLevel(') === 0) { setText(link, label(root, 'edit_label')); primary.appendChild(link); }
        else moreBody.appendChild(link);
      });
      wrapper.appendChild(primary);
      if (moreBody.children.length) { more.appendChild(moreBody); wrapper.appendChild(more); }
      actionCell.textContent = '';
      actionCell.appendChild(wrapper);
    }
  }
  function roleList(table) {
    var instance = $(table).data('bootstrap.table');
    var originalRoles = ['uid', 'identity', 'login', 'ips', 'dates', 'level', 'quota', 'state', 'actions'];
    // The legacy columns contain two "openid" fields. Their original column
    // positions, not a field-name index, identify avatar/name versus login ID.
    var columns = instance && instance.columns;
    if (!Array.isArray(columns)) return [];
    columns.forEach(function (column, index) { if (!column.folioUserRole) column.folioUserRole = originalRoles[index] || 'extra'; });
    return columns.filter(function (column) { return column.visible !== false; }).map(function (column) { return column.folioUserRole; });
  }
  function enhance(root, loaded) {
    if (!root || !root.isConnected) return;
    prepareFilters(root);
    syncStatus(root);
    var table = activeTable(root);
    if (!table) return;
    var workspace = table.closest('.bootstrap-table'), heading = root.querySelector('[data-folio-users-results-heading]') || root.folioUsersResultHeading;
    var toolbar = workspace && workspace.querySelector('.fixed-table-toolbar');
    if (toolbar && heading && heading.parentElement !== toolbar) toolbar.insertBefore(heading, toolbar.firstChild);
    var rows = $(table).bootstrapTable('getData'), options = $(table).bootstrapTable('getOptions'), total = Number(options.totalRows);
    var loading = workspace && workspace.querySelector('.fixed-table-loading.open');
    if (loaded || (!loading && (rows.length || total > 0 || table.querySelector('.no-records-found')))) root.setAttribute('data-folio-users-loaded', '1');
    var roles = roleList(table), headings = table.querySelectorAll('thead tr:last-child th');
    headings.forEach(function (th, index) {
      if (!roles[index]) return;
      th.setAttribute('data-folio-user-column', roles[index]);
      var key = {identity: 'identity', level: 'level_column', quota: 'quota_column', state: 'status', actions: 'actions_column'}[roles[index]];
      if (key) setText(th.querySelector('.th-inner'), label(root, key));
    });
    table.querySelectorAll('tbody tr[data-index]').forEach(function (tr) {
      Array.from(tr.children).forEach(function (cell, index) {
        if (roles[index]) cell.setAttribute('data-folio-user-column', roles[index]);
        if (headings[index]) cell.setAttribute('data-folio-user-label', headings[index].textContent.trim());
      });
      var row = rows[Number(tr.getAttribute('data-index'))];
      if (row && roles.length === tr.children.length) enhanceRow(root, tr, row, roles);
    });
    var empty = table.querySelector('.no-records-found td');
    if (empty && !empty.querySelector('.folio-users-empty')) {
      empty.textContent = '';
      var state = node('div', 'folio-users-empty', '');
      var icon = node('i', 'fa fa-user-o', ''); icon.setAttribute('aria-hidden', 'true');
      state.appendChild(icon); state.appendChild(node('strong', '', label(root, 'empty_title'))); state.appendChild(node('p', '', label(root, 'empty_text'))); empty.appendChild(state);
    }
    if (root.hasAttribute('data-folio-users-loaded') && !root.classList.contains('folio-users-has-error')) setText(root.querySelector('[data-folio-users-result-count]'), label(root, 'total').replace('{n}', String(isFinite(total) ? total : rows.length)));
  }
  function initialize() {
    if (!document.body || !document.body.classList.contains('admin-theme-folio')) return null;
    var root = document.querySelector('.folio-admin-users');
    if (!root) { closePopover(false); currentRoot = null; return null; }
    if (root === currentRoot) return root;
    closePopover(false); currentRoot = root;
    var library = root.querySelector('.folio-users-library'), heading = root.querySelector('[data-folio-users-results-heading]');
    root.folioUsersResultHeading = heading;
    if (library && heading) library.insertBefore(heading, library.firstChild);
    root.addEventListener('click', function (event) {
      var trigger = event.target.closest('[data-folio-user-popover]');
      if (trigger) { openPopover(root, trigger, trigger.getAttribute('data-folio-user-popover')); return; }
      var status = event.target.closest('[data-folio-user-status]');
      if (status) {
        var select = root.querySelector('#searchToolbar [name=dstatus]'), table = activeTable(root);
        if (select && table) { select.value = status.getAttribute('data-folio-user-status'); syncStatus(root); $(table).bootstrapTable('refresh', {pageNumber: 1}); }
      }
      var fields = event.target.closest('[data-folio-user-fields]');
      if (fields) fields.setAttribute('aria-pressed', root.classList.toggle('folio-users-show-all') ? 'true' : 'false');
      if (event.target.closest('[data-folio-users-retry]') && activeTable(root)) {
        root.classList.remove('folio-users-has-error'); root.querySelector('[data-folio-users-error]').hidden = true;
        setText(root.querySelector('[data-folio-users-result-count]'), label(root, 'loading'));
        $(activeTable(root)).bootstrapTable('refresh');
      }
    });
    prepareFilters(root); window.requestAnimationFrame(function () { enhance(root); }); return root;
  }
  $(document).on('post-body.bs.table.folioUsers post-header.bs.table.folioUsers column-switch.bs.table.folioUsers load-success.bs.table.folioUsers', '.folio-admin-users #listTable', function (event) {
    if (opened && !opened.trigger.isConnected) closePopover(false);
    var root = initialize(); if (!root || !root.contains(this)) return;
    if (event.type === 'load-success') { root.classList.remove('folio-users-has-error'); var error = root.querySelector('[data-folio-users-error]'); if (error) error.hidden = true; }
    enhance(root, event.type === 'load-success');
  });
  $(document).on('load-error.bs.table.folioUsers', '.folio-admin-users #listTable', function () {
    var root = initialize(); if (!root || !root.contains(this)) return;
    root.classList.add('folio-users-has-error'); var error = root.querySelector('[data-folio-users-error]'); if (error) error.hidden = false;
    setText(root.querySelector('[data-folio-users-result-count]'), label(root, 'error_summary'));
  });
  document.addEventListener('click', function (event) {
    if (!opened || event.target.closest('[data-folio-user-popover]')) return;
    if (!opened.panel.contains(event.target)) closePopover(false);
    else if (event.target.closest('a')) closePopover(false);
  });
  document.addEventListener('keydown', function (event) {
    if (!opened) return;
    if (event.key === 'Escape') { event.preventDefault(); closePopover(true); return; }
    if (event.key === 'Tab') { closePopover(true); return; }
    if (opened.panel.classList.contains('is-menu') && ['ArrowDown', 'ArrowUp', 'Home', 'End'].indexOf(event.key) >= 0) {
      event.preventDefault();
      var links = Array.from(opened.content.querySelectorAll('a')), index = links.indexOf(document.activeElement);
      if (event.key === 'Home') index = 0;
      else if (event.key === 'End') index = links.length - 1;
      else index = (index + (event.key === 'ArrowDown' ? 1 : -1) + links.length) % links.length;
      if (links[index]) links[index].focus();
    }
  });
  window.addEventListener('resize', positionPopover);
  document.addEventListener('scroll', function (event) { if (opened && !opened.panel.contains(event.target)) closePopover(false); }, true);
  function start() { initialize(); new MutationObserver(function () { if (opened && !opened.trigger.isConnected) closePopover(false); initialize(); }).observe(document.body, {childList: true}); }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start, {once: true}); else start();
}());
