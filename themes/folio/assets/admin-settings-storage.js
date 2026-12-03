/* Storage settings adapter. Keep forms, authorization links and driver selectors intact. */
(function () {
  'use strict';
  if (!window.FolioSettings || window.FolioStorageSettingsLoaded) return;
  window.FolioStorageSettingsLoaded = true;
  var sequence = 0;
  function node(tag, cls, text) {
    var out = document.createElement(tag);
    if (cls) out.className = cls;
    if (text != null) out.textContent = String(text);
    return out;
  }
  function directGroups(form) {
    return Array.prototype.filter.call(form.children, function (child) { return child.classList.contains('form-group'); });
  }
  function groupForms(ctx, form, specs) {
    var original = form.querySelector('.form-group');
    if (!original) return;
    var marker = document.createComment('folio-storage-field-order'); original.parentElement.insertBefore(marker, original);
    var before = new Set(form.querySelectorAll(':scope > .folio-settings-fieldset'));
    ctx.groupFields(form, specs);
    form.querySelectorAll(':scope > .folio-settings-fieldset').forEach(function (section) {
      if (!before.has(section)) { section.classList.add('folio-storage-fieldset'); marker.parentElement.insertBefore(section, marker); }
    });
    marker.remove();
  }
  function fieldName(group) {
    var control = group.querySelector('input[name]:not([type="hidden"]),select[name],textarea[name]');
    return control ? control.name : '';
  }
  function credentialField(group, name) {
    var caption = group.querySelector(':scope > label');
    var text = caption ? caption.textContent : '';
    // Native drivers use short keys such as oss_ak, s3_sk and webdav_pass.
    // Field type and its visible label cover both those keys and extension drivers.
    return !!group.querySelector('input[type="password"]')
      || /(password|passwd|secret|token|access.?key|key.?id|username|user_name|client.?id|account|cookie|credential|authorization)/i.test(name)
      || /(?:^|[_\[])(?:ak|sk|pwd|pass|user|key)(?:$|[_\]])/i.test(name)
      || /(access\s*key|secret(?:\s*(?:key|id))?|api\s*key|client\s*(?:id|secret)|password|passwd|username|token|credential|authorization|密钥|密码|令牌|机密|账号|帐户|用户名|操作员)/i.test(text);
  }
  function classify(form, excluded) {
    var groups = { connection: [], credentials: [], options: [] };
    directGroups(form).forEach(function (group) {
      var name = fieldName(group);
      if (!name || excluded.indexOf(name) >= 0 || group.querySelector('button[type="submit"]')) return;
      if (!group.id) group.id = 'folio-storage-field-' + (++sequence);
      var category = credentialField(group, name) ? 'credentials' : /(endpoint|bucket|url|host|server|port|region|site|address|domain|path|prefix|root|drive)/i.test(name) ? 'connection' : 'options';
      groups[category].push('#' + group.id);
      if (group.querySelector('textarea') || /(endpoint|url|cookie)/i.test(name)) group.classList.add('folio-storage-wide-field');
    });
    return groups;
  }
  function parameterGroups(ctx, form, instance) {
    var fields = classify(form, instance ? ['name', 'min_tier', 'enabled'] : []), specs = [];
    if (instance) specs.push({ id: 'identity', title: ctx.label('storage_instance_basics'), fields: ['name', 'min_tier'] });
    ['connection', 'credentials', 'options'].forEach(function (key) { specs.push({ id: key, title: ctx.label('storage_' + key), fields: fields[key] }); });
    groupForms(ctx, form, specs);
    form.classList.add('folio-storage-parameter-form');
  }
  function notes(container, notesToMove, title) {
    if (!notesToMove.length) return;
    var details = node('details', 'folio-storage-notes');
    details.appendChild(node('summary', '', title));
    notesToMove[0].parentElement.insertBefore(details, notesToMove[0]);
    notesToMove.forEach(function (note) { details.appendChild(note); });
    if (details.parentElement !== container) container.appendChild(details);
  }
  function prepareStorage(ctx) {
    var root = ctx.root;
    root.classList.add('folio-storage-settings-adapter');
    var firstCard = root.querySelector('.stor-card'), typePanel = firstCard && firstCard.closest('.panel');
    var selection = firstCard && firstCard.closest('form');
    if (typePanel) typePanel.classList.add('folio-storage-type-panel');
    if (selection) {
      selection.classList.add('folio-storage-selection');
      var catalog = node('div', 'folio-storage-catalog');
      var chunks = Array.prototype.filter.call(selection.children, function (child) { return child.classList.contains('stor-grid') || child.classList.contains('stor-group-title'); });
      if (chunks.length) {
        selection.insertBefore(catalog, chunks[0]);
        // Group headings must remain directly before their grids: the old search relies on prev().
        chunks.forEach(function (chunk) { catalog.appendChild(chunk); });
        var heading = typePanel && typePanel.querySelector('.panel-title');
        catalog.setAttribute('role', 'radiogroup');
        if (heading) catalog.setAttribute('aria-label', heading.textContent.trim());
      }
      var search = selection.querySelector('#stor_search');
      if (search && search.placeholder) search.setAttribute('aria-label', search.placeholder);
    }
    var configBody = root.querySelector('.stor-config-body'), configPanel = configBody && configBody.closest('.panel');
    var multiSelect = root.querySelector('#storage_multi'), multiForm = multiSelect && multiSelect.closest('form'), multiPanel = multiForm && multiForm.closest('.panel');
    if (configPanel) configPanel.classList.add('folio-storage-config-panel');
    if (configPanel && multiPanel && configPanel.parentElement === multiPanel.parentElement) multiPanel.parentElement.insertBefore(configPanel, multiPanel);
    root.querySelectorAll('.stor-config').forEach(function (config) {
      config.querySelectorAll('form').forEach(function (form) { parameterGroups(ctx, form, false); });
      notes(config, Array.prototype.filter.call(config.children, function (child) {
        return child.classList.contains('stor-note') && !child.classList.contains('alert-danger');
      }), ctx.label('storage_driver_notes'));
    });
    if (multiForm) {
      multiForm.classList.add('folio-storage-multi-form');
      if (multiPanel) multiPanel.classList.add('folio-storage-multi-panel');
      var table = multiForm.querySelector('.stor-pool-table');
      if (table) {
        var scroll = node('div', 'folio-storage-pool-scroll'); table.parentElement.insertBefore(scroll, table); scroll.appendChild(table);
        var heads = Array.prototype.map.call(table.querySelectorAll('thead th'), function (th) { return th.textContent.trim(); });
        table.setAttribute('role', 'table');
        table.querySelectorAll('thead th').forEach(function (th) { th.setAttribute('role', 'columnheader'); });
        table.querySelectorAll('tbody tr').forEach(function (row) {
          row.setAttribute('role', 'row');
          Array.prototype.forEach.call(row.children, function (cell, index) { cell.setAttribute('data-folio-storage-column', heads[index] || ''); cell.setAttribute('role', 'cell'); });
          var check = row.querySelector('.pool-on'), name = row.children[1];
          if (check && name) {
            check.setAttribute('aria-label', heads[0] + ' · ' + name.textContent.trim());
            var toggle = node('label', 'folio-storage-pool-toggle'); check.parentElement.insertBefore(toggle, check); toggle.appendChild(check);
          }
          var tier = row.querySelector('.pool-tier');
          if (tier && name) tier.setAttribute('aria-label', heads[2] + ' · ' + name.textContent.trim());
        });
      }
      notes(multiForm, Array.prototype.filter.call(multiForm.children, function (child) { return child.classList.contains('stor-note'); }), ctx.label('storage_policy_notes'));
      var finalAction = Array.prototype.find.call(multiForm.children, function (child) { return child.classList.contains('form-group') && child.querySelector('button[type="submit"]'); });
      var explanation = multiForm.querySelector('.folio-storage-notes');
      if (explanation && finalAction) multiForm.insertBefore(explanation, finalAction);
    }
    var transfer = root.querySelector('#transfer_panel'), transferForm = transfer && transfer.querySelector('form');
    if (transfer) transfer.classList.add('folio-storage-transfer-panel');
    if (transferForm) groupForms(ctx, transferForm, [
      { id: 'transfer', title: ctx.label('storage_transfer'), fields: ['#row_upload', '#row_down', '#row_domain'] },
      { id: 'speed', title: ctx.label('storage_speed'), fields: ['#row_speed'] }
    ]);
  }
  function prepareInstances(ctx) {
    var root = ctx.root;
    root.classList.add('folio-storage-instances-adapter');
    var saveMarker = root.querySelector('form input[name="action"][value="save"]'), saveForm = saveMarker && saveMarker.form;
    var panelBody = saveForm && saveForm.closest('.panel-body');
    if (!saveForm || !panelBody) return;
    var panel = panelBody.closest('.panel'); if (panel) panel.classList.add('folio-storage-instances-panel');
    var table = panelBody.querySelector('.table-responsive'), listing = node('section', 'folio-storage-instance-list');
    var listHeading = node('header', 'folio-storage-instance-list-heading'); listHeading.appendChild(node('h3', '', ctx.label('storage_instance_list'))); listing.appendChild(listHeading);
    if (table) {
      table.parentElement.insertBefore(listing, table); listing.appendChild(table);
      var newLink = Array.prototype.find.call(panelBody.children, function (child) { return child.tagName === 'A' && child.getAttribute('href') === './storage_instances.php'; });
      if (newLink) listHeading.appendChild(newLink);
      var actualTable = table.querySelector('table');
      if (actualTable) {
        actualTable.classList.add('folio-storage-instance-table'); actualTable.setAttribute('role', 'table');
        var headings = Array.prototype.map.call(actualTable.querySelectorAll('thead th'), function (th) { th.setAttribute('role', 'columnheader'); return th.textContent.trim(); });
        var rows = actualTable.querySelectorAll('tbody tr');
        rows.forEach(function (row) {
          row.setAttribute('role', 'row');
          Array.prototype.forEach.call(row.children, function (cell, index) { cell.setAttribute('role', 'cell'); cell.setAttribute('data-folio-instance-column', headings[index] || ''); });
          if (row.children[4]) row.children[4].classList.add('folio-storage-instance-row-actions');
        });
        if (!rows.length) {
          var emptyRow = node('tr', 'folio-storage-instance-empty'), emptyCell = node('td', '', ctx.label('storage_instance_empty'));
          emptyCell.colSpan = 5; emptyRow.appendChild(emptyCell); actualTable.querySelector('tbody').appendChild(emptyRow);
        }
      }
    }
    var editor = node('section', 'folio-storage-instance-editor');
    var title = Array.prototype.find.call(panelBody.children, function (child) { return child.tagName === 'H4'; });
    var typeForm = Array.prototype.find.call(panelBody.children, function (child) { return child.tagName === 'FORM' && child.method.toLowerCase() === 'get'; });
    panelBody.insertBefore(editor, title || saveForm);
    if (title) editor.appendChild(title);
    if (typeForm) { typeForm.classList.add('folio-storage-instance-type'); editor.appendChild(typeForm); }
    editor.appendChild(saveForm);
    Array.prototype.forEach.call(panelBody.children, function (child) { if (child.tagName === 'HR' || child.tagName === 'BR') child.classList.add('folio-storage-layout-spacer'); });
    parameterGroups(ctx, saveForm, true);
    var enabled = saveForm.querySelector('[name="enabled"]'), finalGroup = enabled && enabled.closest('.form-group');
    if (finalGroup) finalGroup.classList.add('folio-storage-instance-final');
  }
  window.FolioSettings.register('storage', function (ctx) {
    if (!ctx || (ctx.key !== 'storage' && ctx.key !== 'instances')) return;
    if (ctx.key === 'storage') prepareStorage(ctx); else prepareInstances(ctx);
  });
}());
