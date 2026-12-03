(function () {
  'use strict';
  if (!window.FolioSettings || typeof window.FolioSettings.register !== 'function') return;

  function groupSelector(form, control, fallbackId) {
    var node = typeof control === 'string' ? form.querySelector(control) : control;
    var group = node && node.closest('.form-group');
    if (!group || !form.contains(group)) return null;
    if (!group.id) group.id = 'folio-basic-' + fallbackId;
    return '#' + group.id;
  }
  function noteGroup(form, text, fallbackId) {
    var groups = form.querySelectorAll('.form-group');
    for (var i = 0; i < groups.length; i++) {
      var label = groups[i].querySelector('label.control-label');
      if (label && label.textContent.trim() === text) return groupSelector(form, label, fallbackId);
    }
    return null;
  }
  function arrange(ctx, form, definitions) {
    if (!form) return;
    form.classList.add('folio-basic-form');
    var previous = new Set(form.querySelectorAll('section'));
    var groups = definitions.map(function (definition) {
      return {id: definition[0], title: ctx.label(definition[1]), fields: definition[2].filter(Boolean)};
    });
    ctx.groupFields(form, groups);
    form.querySelectorAll('section').forEach(function (section) {
      if (!previous.has(section)) section.classList.add('folio-basic-section');
    });
    // These were layout spacers between legacy rows; rich help text keeps its
    // own line breaks. Controls and hidden fields are never cloned or removed.
    Array.from(form.children).forEach(function (child) { if (child.tagName === 'BR') child.remove(); });
  }
  function wideField(form, selector) {
    var field = form.querySelector(selector), group = field && field.closest('.form-group');
    if (group) group.classList.add('folio-basic-wide');
  }
  function configureSite(ctx, form) {
    arrange(ctx, form, [
      ['brand', 'basic_brand', ['title', 'subtitle', '#siteIconFile', 'keywords', 'description']],
      ['public', 'basic_public', ['gg_file', 'violation_open', 'violation_notice', 'sponsor_open']],
      ['footer', 'basic_footer', ['footer_codes', 'runtime_open', 'runtime_start']],
      ['access', 'basic_access', ['filesearch', 'blackip_list']]
    ]);
    ['#siteIconFile', '[name=gg_file]', '[name=violation_notice]', '#footerCodesField', '#blackipField'].forEach(function (selector) { wideField(form, selector); });
  }
  function configureFile(ctx, form) {
    var quotaNote = noteGroup(form, '每日数量与单文件大小', 'quota-note');
    var editorNote = noteGroup(form, '在线编辑权限', 'editor-note');
    arrange(ctx, form, [
      ['types', 'basic_types', ['type_image', 'type_audio', 'type_video', 'type_block', 'name_block']],
      ['upload', 'basic_upload', ['forcelogin', 'upload_per_minute', 'upload_show_default', 'videoreview', quotaNote, editorNote]],
      ['folders', 'basic_folders', ['folder_open', '#folder_mode_row', 'folder_uids']]
    ]);
    ['[name=upload_show_default]', '#folder_open', '#folder_mode_row', '[name=folder_uids]'].forEach(function (selector) { wideField(form, selector); });
    if (quotaNote) wideField(form, quotaNote);
    if (editorNote) wideField(form, editorNote);
    // folder_mode_row and folder_uids_group retain their original inline style
    // and IDs. The original folder_open handler remains the only visibility owner.
  }
  function configureApi(ctx, form) {
    var accessNote = noteGroup(form, '访问权限', 'api-access-note');
    arrange(ctx, form, [['api', 'basic_api', ['api_open', accessNote, 'api_key_limit', 'api_key_expire_days', 'api_referer']]]);
    if (accessNote) wideField(form, accessNote);
    wideField(form, '[name=api_referer]');
    wideField(form, '[name=api_key_limit]');
  }
  function configureUser(ctx, form) {
    var styleGroup = groupSelector(form, '.login-btn-set', 'login-style');
    arrange(ctx, form, [
      ['login', 'basic_login', ['userlogin', 'login_qq', 'login_wx', 'mail_reg_open', 'login_apiurl', 'login_appid', 'login_appkey']],
      ['login-style', 'basic_login_style', [styleGroup]]
    ]);
    ['[name=login_qq]', '[name=login_apiurl]'].forEach(function (selector) { wideField(form, selector); });
    if (styleGroup) wideField(form, styleGroup);
  }
  function configureGreen(ctx, form) {
    // The three engines deliberately keep their existing ancestry. Inactive
    // engines disable all descendants, including the duplicate region fields.
    // Moving a credential outside #green_aliyun/#green_qcloud/#green_self would
    // change what gets submitted, so only the existing sections are styled.
    form.classList.add('folio-basic-form', 'folio-basic-green-form');
    form.querySelectorAll('.green-sec').forEach(function (section, index) {
      section.classList.add('folio-basic-green-section');
      if (!section.id) section.id = 'folio-basic-green-' + (index + 1);
      var heading = section.querySelector('.green-sec-h');
      if (heading) {
        heading.setAttribute('role', 'heading');
        heading.setAttribute('aria-level', '2');
        section.setAttribute('data-folio-basic-title', heading.firstChild ? heading.firstChild.textContent.trim() : heading.textContent.trim());
      }
    });
  }
  function configureScript(ctx, form) {
    if (!form) return;
    var main = form.querySelector('.script-panel-main');
    arrange(ctx, form, [
      ['announcement', 'basic_ads_notice', ['ads_enable', 'ads_notice_text']],
      ['ad-display', 'basic_ads_display', ['ads_image_width', 'ads_image_height', 'ads_image_fit', 'ads_per_view']]
    ]);
    wideField(form, '[name=ads_notice_text]');
    wideField(form, '[name=ads_image_width]');
    var displayField = form.querySelector('[name=ads_image_width]');
    var displaySection = displayField && displayField.closest('section');
    if (main && displaySection && displaySection.parentElement === form) displaySection.after(main);
    if (main) {
      main.classList.add('folio-basic-ad-editor');
      var title = main.querySelector('.panel-title');
      if (title) title.textContent = ctx.label('basic_ads_items');
    }
    var reward = form.querySelector('.script-panel-reward');
    if (reward) {
      reward.classList.add('folio-basic-reward');
      var rewardTitle = reward.querySelector('.panel-title');
      if (rewardTitle) rewardTitle.textContent = ctx.label('basic_reward');
    }
    var tbody = form.querySelector('#adRows');
    var table = tbody && tbody.closest('table');
    if (!tbody || !table) return;
    var titles = Array.from(table.querySelectorAll('thead th')).map(function (th) { return th.textContent.trim(); });
    function labelRows() {
      tbody.querySelectorAll('tr[data-ad-row]').forEach(function (row) {
        Array.from(row.children).forEach(function (cell, index) {
          if (titles[index]) cell.setAttribute('data-folio-ad-label', titles[index]);
        });
      });
    }
    labelRows();
    // Only rows added by the existing editor are observed. Attribute updates do
    // not trigger this observer, and no global handlers or form events are replaced.
    new MutationObserver(labelRows).observe(tbody, {childList: true});
  }

  window.FolioSettings.register('basic', function (ctx) {
    var keys = ['site', 'file', 'api', 'user', 'iptype', 'account', 'green', 'script'];
    if (!ctx || keys.indexOf(ctx.key) === -1) return;
    var root = ctx.root;
    root.classList.add('folio-settings-basic');
    root.setAttribute('data-folio-basic-key', ctx.key);
    var form = root.querySelector('form:not(#form-store)');
    if (!form) return;
    if (ctx.key === 'site') configureSite(ctx, form);
    else if (ctx.key === 'file') configureFile(ctx, form);
    else if (ctx.key === 'api') configureApi(ctx, form);
    else if (ctx.key === 'user') configureUser(ctx, form);
    else if (ctx.key === 'green') configureGreen(ctx, form);
    else if (ctx.key === 'script') configureScript(ctx, form);
    else if (ctx.key === 'account') arrange(ctx, form, [
      ['account', 'basic_account', ['user']],
      ['password', 'basic_password', ['oldpwd', 'newpwd', 'newpwd2']]
    ]);
    else if (ctx.key === 'iptype') arrange(ctx, form, [['ip-source', 'basic_ip', ['ip_type', 'ip_proxy_trust']]]);
  });
}());
