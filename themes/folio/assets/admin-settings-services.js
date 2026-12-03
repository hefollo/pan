/* Mail, membership and sales settings retain their original forms and handlers. */
(function () {
  'use strict';
  if (!window.FolioSettings) return;
  function element(tag, cls, value) {
    var node = document.createElement(tag);
    if (cls) node.className = cls;
    if (value != null) node.textContent = value;
    return node;
  }
  function grouped(ctx, form, groups) {
    if (!form) return;
    // groupFields also supports forms whose original fields are nested in Bootstrap rows.
    // Put the resulting sections before the untouched submit actions in the same form.
    var marker = document.createComment('Folio service field groups');
    form.insertBefore(marker, form.firstChild);
    ctx.groupFields(form, groups);
    Array.from(form.children).filter(function (node) { return node.classList.contains('folio-settings-fieldset'); }).forEach(function (section) {
      form.insertBefore(section, marker);
    });
    marker.remove();
    form.classList.add('folio-services-form');
    form.querySelectorAll('.row').forEach(function (row) {
      if (!row.children.length && !row.textContent.trim()) row.classList.add('folio-services-empty-row');
    });
  }
  function section(ctx, id, title, fields) { return { id: id, title: ctx.label(title), fields: fields }; }
  function mail(ctx) {
    var root = ctx.root;
    var sender = root.querySelector('#mail-sender form');
    grouped(ctx, sender, [section(ctx, 'sender', 'services_identity', ['mail_from', 'mail_from_name'])]);
    grouped(ctx, root.querySelector('#mail-registration form'), [
      section(ctx, 'verification', 'services_delivery', ['mail_captcha_open', 'mail_code_expire']),
      section(ctx, 'limits', 'services_limits', ['mail_send_interval', 'mail_daily_limit', 'mail_ip_daily_limit', 'mail_hour_limit', 'mail_site_daily']),
      section(ctx, 'domains', 'services_domains', ['mail_domain_mode', 'mail_domain_deny', 'mail_domain_allow'])
    ]);
    ['smtp', 'resend', 'brevo', 'sendgrid'].forEach(function (provider) {
      var fields = provider === 'smtp' ? ['mail_smtp_open', 'mail_smtp_host', 'mail_smtp_port', 'mail_smtp_secure', 'mail_smtp_user', 'mail_smtp_pass'] : ['mail_' + provider + '_open', 'mail_' + provider + '_key'];
      grouped(ctx, root.querySelector('#tab-' + provider + ' form'), [section(ctx, 'channel-' + provider, 'services_channels', fields)]);
    });
    var test = root.querySelector('#mail-test'), result = root.querySelector('#testResult');
    if (test) test.classList.add('folio-services-mail-test');
    if (result) { result.setAttribute('role', 'status'); result.setAttribute('aria-live', 'polite'); }
  }
  function noteFields(form, names) {
    var result = [];
    names.forEach(function (name) {
      var input = form.querySelector('[name="' + name + '"]'), field = input && input.closest('.form-group');
      var row = field && field.parentElement;
      if (!row || !row.classList.contains('row')) return;
      Array.from(row.children).forEach(function (other) {
        if (other === field || !other.classList.contains('form-group') || other.querySelector('input,select,textarea,button')) return;
        if (!other.id) other.id = 'folio-services-' + name + '-note';
        other.classList.add('folio-services-field-note'); result.push('#' + other.id);
      });
    });
    return result;
  }
  function labelsForTable(table) {
    return Array.from(table.querySelectorAll('thead tr:last-child th')).map(function (cell) { return cell.textContent.trim(); });
  }
  function rowActions(cell) {
    if (!cell || cell.querySelector(':scope>.folio-services-row-actions')) return;
    var actions = element('div', 'folio-services-row-actions');
    // Move complete POST forms, including hidden fields and confirmation handlers.
    while (cell.firstChild) actions.appendChild(cell.firstChild);
    cell.appendChild(actions);
  }
  function headingActions(root) {
    root.querySelectorAll('.panel-heading>.panel-title').forEach(function (title) {
      var forms = Array.from(title.querySelectorAll(':scope>form'));
      if (!forms.length) return;
      var heading = title.parentElement, actions = element('div', 'folio-services-heading-actions');
      forms.forEach(function (form) { actions.appendChild(form); });
      var toggle = heading.querySelector(':scope>.folio-services-field-toggle');
      heading.insertBefore(actions, toggle || null);
    });
  }
  function levels(ctx) {
    var root = ctx.root, form = root.querySelector('#levelForm');
    if (form) {
      var notes = noteFields(form, ['traffic', 'upload_traffic', 'space']);
      grouped(ctx, form, [
        section(ctx, 'identity', 'services_identity', ['name', 'sort', 'remark']),
        section(ctx, 'upload', 'services_level_limits', ['upload_limit', 'upload_size', 'down_speed', 'down_speed_unit']),
        section(ctx, 'capacity', 'services_capacity', ['traffic', 'upload_traffic', 'space'].concat(notes)),
        section(ctx, 'permissions', 'services_permissions', ['online_edit', 'folder', 'api', 'storage_all', 'no_review'])
      ]);
      root.addEventListener('click', function (event) {
        if (root.classList.contains('folio-levels-enhanced')) return;
        var editLink = event.target.closest('.level-edit');
        if (!editLink || !root.contains(editLink)) return;
        // The original delegated click fills the form later in this event turn.
        // Only position and focus the existing first field after that handler finishes.
        window.requestAnimationFrame(function () {
          if (!root.isConnected) return;
          var firstField = form.querySelector('[name="name"]');
          if (firstField) firstField.focus({ preventScroll: true });
          var firstSection = form.querySelector('.folio-settings-fieldset') || form;
          firstSection.scrollIntoView({ behavior: window.matchMedia('(prefers-reduced-motion:reduce)').matches ? 'auto' : 'smooth', block: 'start' });
        });
      });
    }
    var first = root.querySelector('.level-row'), table = first && first.closest('table');
    if (!table) return;
    table.classList.add('folio-services-level-table');
    var labels = labelsForTable(table), header = table.querySelector('thead');
    var groupRow = element('tr', 'folio-services-level-groups');
    [[labels[0], 1], [ctx.label('services_level_limits'), 3], [ctx.label('services_capacity'), 3], [ctx.label('services_permissions'), 5], [labels[12], 1], [labels[13], 1], [labels[14], 1]].forEach(function (spec) {
      var cell = element('th', '', spec[0]); cell.colSpan = spec[1]; cell.scope = 'colgroup'; groupRow.appendChild(cell);
    });
    if (header) header.insertBefore(groupRow, header.firstChild);
    table.querySelectorAll('tbody>.level-row').forEach(function (row) {
      var cells = Array.from(row.children), indexes = cells.length === 5 ? [0, 1, 12, 13, 14] : cells.map(function (_, index) { return index; });
      cells.forEach(function (cell, position) {
        var index = indexes[position]; cell.setAttribute('data-services-level-column', String(index));
        cell.setAttribute('data-services-label', cells.length === 5 && index === 1 ? ctx.label('services_permissions') : labels[index] || '');
        if (index === 14) rowActions(cell);
        if (index === 0 || index === 14 || (cells.length === 5 && index === 1)) return;
        var yes = cell.querySelector('i.fa-check');
        if (yes && index >= 7 && index <= 11) {
          yes.setAttribute('aria-hidden', 'true');
          cell.appendChild(element('span', 'folio-services-permission-text', ctx.label('services_enabled')));
        } else if (index >= 7 && index <= 11) {
          cell.appendChild(element('span', 'sr-only', ctx.label('services_disabled')));
        }
      });
    });
  }
  function payment(ctx) {
    var root = ctx.root;
    root.querySelectorAll('form').forEach(function (form) {
      if (form.querySelector('[name="pay_subject"]')) grouped(ctx, form, [section(ctx, 'display', 'services_identity', ['pay_subject', 'buy_notice'])]);
      if (form.querySelector('[name="alipay_appid"]')) grouped(ctx, form, [section(ctx, 'alipay', 'services_payment_credentials', ['alipay_open', 'alipay_appid', 'alipay_public_key', 'alipay_private_key'])]);
      if (form.querySelector('[name="epay_apiurl"]')) grouped(ctx, form, [
        section(ctx, 'epay-connection', 'services_payment_credentials', ['epay_open', 'epay_apiurl', 'epay_pid', 'epay_key']),
        section(ctx, 'epay-methods', 'services_channels', ['#epayType', 'epay_charset'])
      ]);
    });
    var form = root.querySelector('#planForm');
    if (form) {
      var edit = form.querySelector('.plan-kind-field[data-kind="edit"]');
      if (edit && !edit.id) edit.id = 'folio-services-plan-edit-grant';
      grouped(ctx, form, [
        section(ctx, 'identity', 'services_identity', ['name', 'category', 'price']),
        section(ctx, 'grant', 'services_plan_grant', ['kind', 'level_id', 'bonus', '#folio-services-plan-edit-grant', 'traffic', 'upload_traffic', 'space', 'days']),
        section(ctx, 'sale', 'services_plan_sale', ['remark', 'sort', 'enable'])
      ]);
    }
    var tbody = root.querySelector('#planTbody'), table = tbody && tbody.closest('table');
    if (!table) return;
    table.classList.add('folio-services-plan-table');
    var labels = labelsForTable(table), columns = ['id', 'name', 'category', 'kind', 'grant', 'price', 'days', 'sort', 'state', 'actions'];
    table.querySelectorAll('thead th').forEach(function (cell, index) { cell.setAttribute('data-services-plan-column', columns[index]); });
    var panel = table.closest('.panel'), heading = panel && panel.querySelector('.panel-heading');
    if (heading) {
      var toggle = element('button', 'btn btn-default folio-services-field-toggle', ctx.label('services_list_fields'));
      toggle.type = 'button'; toggle.setAttribute('aria-pressed', 'false');
      toggle.addEventListener('click', function () { toggle.setAttribute('aria-pressed', root.classList.toggle('folio-services-all-fields') ? 'true' : 'false'); });
      heading.appendChild(toggle);
    }
    function rows() {
      if (!root.isConnected) return;
      tbody.querySelectorAll(':scope>tr.plan-row').forEach(function (row) {
        if (row.hasAttribute('data-folio-services-ready')) return;
        row.setAttribute('data-folio-services-ready', '1');
        Array.from(row.children).forEach(function (cell, index) {
          cell.setAttribute('data-services-plan-column', columns[index]); cell.setAttribute('data-services-label', labels[index] || '');
          if (columns[index] === 'actions') rowActions(cell);
        });
      });
    }
    rows();
    new MutationObserver(rows).observe(tbody, { childList: true });
  }
  window.FolioSettings.register('services', function (ctx) {
    if (['mail', 'levels', 'payment'].indexOf(ctx.key) < 0) return;
    ctx.root.classList.add('folio-settings-services');
    ctx.root.setAttribute('data-folio-services', ctx.key);
    if (ctx.key === 'mail') mail(ctx);
    if (ctx.key === 'levels') levels(ctx);
    if (ctx.key === 'payment') payment(ctx);
    headingActions(ctx.root);
  });
}());
