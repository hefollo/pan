(function () {
  'use strict';
  if (!window.FolioSettings) return;
  function el(tag, cls, text) { var n = document.createElement(tag); if (cls) n.className = cls; if (text != null) n.textContent = text; return n; }
  function remember(key, value) { try { sessionStorage.setItem('folio.appearance.' + key, value); } catch (_) {} }
  function recalled(key, fallback) { try { return sessionStorage.getItem('folio.appearance.' + key) || fallback; } catch (_) { return fallback; } }
  window.FolioSettings.register('appearance', function (ctx) {
    if (ctx.key !== 'appearance') return;
    var root = ctx.root, body = root.querySelector('.folio-settings-body'), form = root.querySelector('#themeSettingsForm');
    if (!body || !form) return;
    root.classList.add('folio-appearance-workspace');
    var tabs = el('nav', 'folio-appearance-tabs'); tabs.setAttribute('aria-label', '外观设置分区');
    var specs = [['appearance', '选择外观', body.querySelector('.appearance-form')], ['settings', '主题设置', form.closest('.theme-settings-panel')], ['packages', '主题包', body.querySelector('.theme-packages-panel')]];
    specs = specs.filter(function (s) { return !!s[2]; });
    function selectTab(key) {
      if (!specs.some(function (s) { return s[0] === key; })) key = specs[0][0];
      specs.forEach(function (s) { var active = s[0] === key; s[2].hidden = !active; s[3].classList.toggle('is-active', active); s[3].setAttribute('aria-pressed', String(active)); });
      remember('tab', key);
      // 继续使用公共保存栏，按当前可见的原表单选择保存范围。
      window.dispatchEvent(new Event('resize'));
    }
    specs.forEach(function (s, i) {
      var button = el('button', '', s[1]); button.type = 'button'; s[2].classList.add('folio-appearance-pane');
      if (!s[2].id) s[2].id = 'folio-appearance-pane-' + i;
      button.setAttribute('aria-controls', s[2].id); s[3] = button;
      button.addEventListener('click', function () { selectTab(s[0]); }); tabs.appendChild(button);
    });
    root.insertBefore(tabs, body);
    var tools = el('div', 'folio-theme-tools'), searchLabel = el('label', 'folio-theme-search'), search = el('input', 'form-control');
    search.type = 'search'; search.id = 'folio-theme-search'; search.placeholder = '搜索设置名称或说明'; searchLabel.htmlFor = search.id;
    var searchIcon = el('i', 'fa fa-search'); searchIcon.setAttribute('aria-hidden', 'true'); searchLabel.appendChild(searchIcon); searchLabel.appendChild(search);
    var total = el('span', 'folio-theme-count'); total.setAttribute('aria-live', 'polite'); tools.appendChild(searchLabel); tools.appendChild(total);
    var reset = form.querySelector('button[onclick="resetThemeSettings()"]');
    if (reset) tools.appendChild(reset);
    var editor = el('div', 'folio-theme-editor'), menu = el('nav', 'folio-theme-groups'), content = el('div', 'folio-theme-fields');
    menu.setAttribute('aria-label', '主题设置分类'); editor.appendChild(menu); editor.appendChild(content);
    var definitions = [
      ['visual', '样式与视图', '调整主色、底色、圆角与默认文件视图'],
      ['navigation', '导航与工作区', '管理工作区、账号与侧栏入口文案'],
      ['rights', '空间与权益', '调整侧栏空间、上传额度及会员信息标签'],
      ['upload', '上传与传输', '设置上传操作、选项与任务入口名称'],
      ['auth', '登录与注册', '配置登录、注册、密码和验证码文案'],
      ['buy', '套餐购买', '配置套餐筛选和权益展开文案'],
      ['admin', '后台总览', '调整快捷管理、分区及统计入口名称']
    ];
    var groups = {};
    definitions.forEach(function (d) {
      var section = el('section', 'folio-theme-group'), heading = el('header'), button = el('button', '');
      section.id = 'folio-theme-group-' + d[0]; heading.appendChild(el('h3', '', d[1])); heading.appendChild(el('p', '', d[2])); section.appendChild(heading);
      var grid = el('div', 'folio-theme-field-grid'); section.appendChild(grid); content.appendChild(section);
      button.type = 'button'; button.setAttribute('aria-controls', section.id); var name = el('span', '', d[1]), count = el('small'); button.appendChild(name); button.appendChild(count); menu.appendChild(button);
      groups[d[0]] = {section:section, grid:grid, button:button, count:count, fields:[]};
    });
    function groupFor(key) {
      if (/^(primary|primary_dark|canvas|radius|file_view)$/.test(key)) return 'visual';
      if (/^auth_/.test(key)) return 'auth';
      if (/^buy_/.test(key)) return 'buy';
      if (/^admin_/.test(key)) return 'admin';
      if (/^sidebar_(add_files|options|upload_tips|steps|upload_tasks)_label$/.test(key)) return 'upload';
      if (/^sidebar_(details|daily|file|traffic|upload|bonus|expire|plan)/.test(key)) return 'rights';
      return 'navigation';
    }
    var fields = Array.from(form.querySelectorAll('[data-theme-setting]'));
    fields.forEach(function (field) { var group = groups[groupFor(field.dataset.themeSetting)]; group.fields.push(field); group.grid.appendChild(field); });
    definitions.forEach(function (d) { var g = groups[d[0]]; g.count.textContent = String(g.fields.length); g.button.hidden = !g.fields.length; });
    var empty = el('p', 'folio-theme-empty', '没有匹配的设置，请换个关键词。'); empty.hidden = true; content.appendChild(empty);
    var activeGroup = recalled('group', 'visual');
    if (!groups[activeGroup] || !groups[activeGroup].fields.length) activeGroup = 'visual';
    function filter() {
      var query = search.value.trim().toLowerCase(), visible = 0;
      definitions.forEach(function (d) {
        var g = groups[d[0]], count = 0;
        g.fields.forEach(function (field) {
          var hit = !query || (field.textContent + ' ' + field.dataset.themeSetting).toLowerCase().indexOf(query) !== -1;
          field.hidden = !hit; if (hit) count++;
        });
        g.section.hidden = query ? !count : d[0] !== activeGroup;
        var selected = !query && d[0] === activeGroup;
        g.button.classList.toggle('is-active', selected); g.button.setAttribute('aria-pressed', String(selected));
        if (!g.section.hidden) visible += count;
      });
      empty.hidden = visible > 0; total.textContent = query ? '找到 ' + visible + ' 项' : '共 ' + fields.length + ' 项，当前分类 ' + visible + ' 项';
    }
    definitions.forEach(function (d) { groups[d[0]].button.addEventListener('click', function () { activeGroup = d[0]; remember('group', activeGroup); search.value = ''; filter(); }); });
    search.addEventListener('input', filter); search.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });
    var status = form.querySelector('.theme-settings-feedback'); form.insertBefore(tools, status ? status.nextSibling : form.firstChild); tools.after(editor);
    var actions = form.querySelector('button[type="submit"]').closest('.form-group');
    if (actions) actions.classList.add('folio-theme-original-actions');
    form.addEventListener('invalid', function (e) {
      var field = e.target.closest('[data-theme-setting]');
      if (field) { selectTab('settings'); activeGroup = groupFor(field.dataset.themeSetting); search.value = ''; filter(); }
    }, true);
    if (window.jQuery) jQuery(form).on('theme:settingsfeedback', function (e, detail) {
      var hint = root.querySelector('[data-folio-settings-hint]');
      if (hint && detail) { hint.textContent = detail.text; hint.classList.toggle('is-dirty', detail.error); }
    });
    filter(); selectTab(recalled('tab', 'appearance'));
  });
})();
