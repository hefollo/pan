(function () {
  'use strict';
  if (window.FolioSettings) { window.FolioSettings.scan(); return; }
  var adapters = {}, current = null, serial = 0, navigationFrame = 0;
  function dispose() {
    if (!current) return;
    if (current.navResize) current.navResize.disconnect();
    if (current.saveObserver) current.saveObserver.disconnect();
    document.documentElement.style.scrollPaddingTop = current.previousScrollPadding;
    document.documentElement.style.scrollPaddingBottom = current.previousScrollBottom;
    current = null;
  }
  function navigationOffset(ctx) {
    var header = document.querySelector('.folio-admin-topbar');
    return (header ? header.getBoundingClientRect().bottom : 0) + (ctx.nav && !ctx.nav.hidden ? ctx.nav.offsetHeight : 0) + 16;
  }
  function updateNavigation(ctx) {
    if (!ctx || current !== ctx || !ctx.nav || !ctx.root.isConnected) return;
    var entries = (ctx.sections || []).filter(function (entry) { return entry.section.getClientRects().length > 0; });
    (ctx.sections || []).forEach(function (entry) { entry.link.hidden = entries.indexOf(entry) < 0; });
    ctx.nav.hidden = entries.length < 2;
    var offset = navigationOffset(ctx), active = entries[0];
    document.documentElement.style.scrollPaddingTop = offset + 'px';
    entries.forEach(function (entry) { if (entry.section.getBoundingClientRect().top <= offset + 2) active = entry; });
    if (window.scrollY > 0 && window.scrollY + window.innerHeight >= document.documentElement.scrollHeight - 2) active = entries[entries.length - 1];
    (ctx.sections || []).forEach(function (entry) {
      var selected = entry === active;
      entry.link.classList.toggle('is-current', selected);
      if (selected) entry.link.setAttribute('aria-current', 'location'); else entry.link.removeAttribute('aria-current');
    });
    if (active && ctx.activeSection !== active.section) {
      ctx.activeSection = active.section;
      var left = active.link.offsetLeft, right = left + active.link.offsetWidth;
      if (left < ctx.nav.scrollLeft) ctx.nav.scrollLeft = left;
      else if (right > ctx.nav.scrollLeft + ctx.nav.clientWidth) ctx.nav.scrollLeft = right - ctx.nav.clientWidth;
    }
  }
  function scheduleNavigation() {
    if (navigationFrame) return;
    navigationFrame = requestAnimationFrame(function () { navigationFrame = 0; updateNavigation(current); updateSaveBar(current); });
  }
  function el(tag, cls, text) { var n = document.createElement(tag); if (cls) n.className = cls; if (text != null) n.textContent = text; return n; }
  function groupFields(form, groups) {
    if (!form) return;
    var used = new Set(), first = form.querySelector('.form-group'), marker = el('span');
    marker.hidden = true;
    while (first && first.parentElement !== form) first = first.parentElement;
    form.insertBefore(marker, first || null);
    groups.forEach(function (spec) {
      var fields = [];
      (spec.fields || []).forEach(function (name) {
        var control = name.charAt(0) === '#' ? form.querySelector(name) : Array.from(form.querySelectorAll('[name]')).find(function (n) { return n.name === name; });
        var field = control && control.closest('.form-group');
        if (field && field.closest('form') === form && !used.has(field)) { used.add(field); fields.push(field); }
      });
      if (!fields.length) return;
      var section = el('section', 'folio-settings-fieldset');
      section.id = 'folio-setting-group-' + (++serial);
      var title = el('h3', '', spec.title); title.id = section.id + '-title';
      section.setAttribute('aria-labelledby', title.id); section.appendChild(title);
      // 字段只在原表单内移动，hidden、事件与提交归属继续由原页面管理。
      form.insertBefore(section, marker);
      fields.forEach(function (field) { section.appendChild(field); });
    });
    marker.remove();
  }
  function labels(root) {
    var values = {};
    root.querySelectorAll('[data-folio-settings-labels]').forEach(function (source) {
      Array.from(source.attributes).forEach(function (a) { if (a.name.indexOf('data-label-') === 0) values[a.name.slice(11).replace(/-/g, '_')] = a.value; });
    });
    return function (key) { return values[key] || ''; };
  }
  function formState(root) {
    return JSON.stringify(Array.from(root.querySelectorAll('.folio-settings-body form')).filter(function (form) {
      if (form.matches('.form-inline,#searchToolbar')) return false;
      return form.querySelector('input[name]:not([type="hidden"]):not([type="submit"]):not([type="button"]):not([type="file"]),select[name],textarea[name]');
    }).map(function (form) {
      return Array.from(form.querySelectorAll('input[name],select[name],textarea[name]')).filter(function (input) {
        return input.type !== 'file' && input.type !== 'submit' && input.type !== 'button';
      }).map(function (input) { return [input.name, input.value, !!input.checked, !!input.disabled]; }).sort(function (a,b) { return JSON.stringify(a).localeCompare(JSON.stringify(b)); });
    }));
  }
  function updateDirty(ctx) {
    if (current !== ctx || ctx.initialState == null) return;
    var hint = ctx.root.querySelector('[data-folio-settings-hint]');
    if (!hint) return;
    var dirty = formState(ctx.root) !== ctx.initialState;
    hint.textContent = ctx.label(dirty ? 'dirty_hint' : 'save_hint'); hint.classList.toggle('is-dirty', dirty);
  }
  function updateSaveBar(ctx) {
    if (!ctx || current !== ctx || !ctx.saveBar || !ctx.root.isConnected) return;
    var entries = ctx.saveEntries.filter(function (entry) { return entry.form.isConnected && entry.form.getClientRects().length > 0; });
    ctx.saveBar.hidden = !entries.length;
    ctx.root.classList.toggle('folio-settings-has-save', !!entries.length);
    if (!entries.length) { ctx.root.style.removeProperty('--folio-save-space'); document.documentElement.style.scrollPaddingBottom = ctx.previousScrollBottom; return; }
    var chosen = entries.find(function (entry) { return entry.form === ctx.pinnedSave; });
    if (!chosen) {
      var offset = navigationOffset(ctx);
      chosen = entries.find(function (entry) { var r = entry.form.getBoundingClientRect(); return r.bottom > offset && r.top < window.innerHeight; }) || entries[entries.length - 1];
    }
    ctx.selectedSave = chosen;
    var scopes = new Map();
    entries.forEach(function (entry) {
      var panel = entry.form.closest('.panel'), heading = panel && panel.querySelector('.panel-title');
      if (heading) entry.scope = heading.textContent.trim();
      scopes.set(entry.scope, (scopes.get(entry.scope) || 0) + 1);
      var label = entry.source.textContent.trim() || entry.source.value;
      entry.caption = entry.scope + (entry.scope === label ? '' : ' · ' + label);
    });
    entries.forEach(function (entry) {
      // 右侧按钮已经显示动作。范围重名时再补充动作，避免窄屏把实际保存对象挤掉。
      var caption = scopes.get(entry.scope) > 1 ? entry.caption : entry.scope;
      if (entry.option.textContent !== caption) entry.option.textContent = caption;
    });
    ctx.saveEntries.forEach(function (entry) { entry.option.hidden = entries.indexOf(entry) < 0; entry.option.disabled = entry.option.hidden; });
    ctx.saveSelect.hidden = entries.length < 2;
    ctx.saveSelect.value = chosen.option.value;
    ctx.saveTitle.hidden = entries.length > 1;
    ctx.saveTitle.textContent = chosen.scope;
    var text = chosen.source.textContent.trim() || chosen.source.value;
    if (ctx.saveButton.textContent !== text) ctx.saveButton.textContent = text;
    ctx.saveButton.disabled = chosen.source.disabled;
    ctx.saveButton.title = chosen.caption;
    var bounds = ctx.root.getBoundingClientRect();
    ctx.saveBar.style.left = bounds.left + 'px'; ctx.saveBar.style.width = bounds.width + 'px';
    var space = window.innerHeight - ctx.saveBar.getBoundingClientRect().top + 16;
    ctx.root.style.setProperty('--folio-save-space', space + 'px');
    document.documentElement.style.scrollPaddingBottom = space + 'px';
  }
  function prepareSaveBar(ctx, body) {
    if (!ctx.saveBar) {
      var bar = el('div', 'folio-settings-savebar'); bar.hidden = true;
      bar.setAttribute('role', 'region'); bar.setAttribute('aria-label', ctx.label('save_scope'));
      var meta = el('div', 'folio-settings-save-meta'), title = el('strong');
      var select = el('select', 'form-control'); select.setAttribute('aria-label', ctx.label('save_scope'));
      var button = el('button', 'btn btn-primary'); button.type = 'button';
      meta.appendChild(title); meta.appendChild(select);
      var hint = ctx.root.querySelector('[data-folio-settings-hint]'); if (hint) meta.appendChild(hint);
      bar.appendChild(meta); bar.appendChild(button); ctx.root.appendChild(bar);
      ctx.saveBar = bar; ctx.saveTitle = title; ctx.saveSelect = select; ctx.saveButton = button;
      select.addEventListener('change', function () {
        var entry = ctx.saveEntries.find(function (item) { return item.option.value === select.value; });
        if (entry) { ctx.pinnedSave = entry.form; updateSaveBar(ctx); }
      });
      button.addEventListener('click', function () {
        var entry = ctx.selectedSave;
        // 点击原按钮，继续走原校验、submitter、表单处理器及保存结果提示。
        if (entry && entry.form.isConnected && !entry.source.disabled) entry.source.click();
      });
      ctx.saveObserver = new MutationObserver(scheduleNavigation);
      if (ctx.navResize) ctx.navResize.observe(bar);
    }
    ctx.saveEntries = [];
    ctx.saveSelect.textContent = '';
    ctx.saveObserver.disconnect();
    body.querySelectorAll('form').forEach(function (form) {
      if (form.method.toLowerCase() !== 'post' || form.matches('.form-inline,#searchToolbar') || form.closest('.modal,table,.panel-heading')) return;
      if (!form.querySelector('input[name]:not([type="hidden"]):not([type="submit"]):not([type="file"]),select[name],textarea[name]')) return;
      var source = Array.from(form.querySelectorAll('button,input')).find(function (button) { return button.type === 'submit' && /保存|修改|添加等级|添加套餐/.test(button.textContent || button.value); });
      if (!source) return;
      source.classList.add('folio-settings-docked-submit');
      var actionGroup = source.closest('.folio-settings-form-actions');
      if (actionGroup) actionGroup.classList.add('folio-settings-docked-actions');
      var panel = form.closest('.panel'), heading = panel && panel.querySelector('.panel-title');
      var scope = heading ? heading.textContent.trim() : ctx.root.querySelector('h1').textContent.trim();
      var option = el('option'); option.value = String(ctx.saveEntries.length); ctx.saveSelect.appendChild(option);
      ctx.saveEntries.push({form: form, source: source, scope: scope, option: option});
      ctx.saveObserver.observe(source, {attributes: true, attributeFilter: ['disabled','value'], childList: true, subtree: true});
    });
    updateSaveBar(ctx);
  }
  function finish(ctx) {
    var root = ctx.root, body = root.querySelector('.folio-settings-body');
    if (!body) return;
    body.querySelectorAll('form').forEach(function (form) {
      form.classList.add('folio-settings-form');
      form.querySelectorAll('.form-group').forEach(function (group) {
        // 搜索工具条的提交按钮属于筛选操作，不能套用保存区的分隔和留白。
        var saveActions = !form.matches('.form-inline,#searchToolbar') && group.querySelector('button[type="submit"],input[type="submit"]') && !group.querySelector('input:not([type="submit"]):not([type="hidden"]),select,textarea');
        group.classList.toggle('folio-settings-form-actions', !!saveActions);
        var caption = group.querySelector('label'), control = group.querySelector('.form-control:not([type="hidden"])');
        if (caption && control && !caption.htmlFor) { if (!control.id) control.id = 'folio-setting-field-' + (++serial); caption.htmlFor = control.id; }
      });
      // 原表单为排版插入的空行不再影响新分组间距。
      Array.from(form.children).forEach(function (child) { if (child.tagName === 'BR') child.classList.add('folio-settings-spacer'); });
    });
    var panels = Array.from(body.querySelectorAll('.panel')).filter(function (p) { return !p.parentElement.closest('.panel'); });
    if (panels.length === 1 && body.querySelector('.folio-settings-fieldset')) {
      // 标题包含返回/管理动作时必须保留，不能为去重把真实入口一起隐藏。
      var heading = panels[0].querySelector(':scope > .panel-heading');
      panels[0].classList.toggle('folio-settings-single-panel', !heading || !heading.querySelector('a,button,form'));
    }
    var details = Array.from(body.querySelectorAll('.folio-settings-fieldset,.green-sec,.folio-storage-instance-list'));
    var sections = panels.length > 1 ? panels.concat(details.filter(function (section) { return !panels.some(function (panel) { return panel.contains(section); }); })) : (details.length ? details : panels);
    sections.sort(function (a,b) { return a === b ? 0 : a.compareDocumentPosition(b) & Node.DOCUMENT_POSITION_FOLLOWING ? -1 : 1; });
    var nav = root.querySelector('[data-folio-settings-sections]');
    if (!nav) return;
    nav.textContent = ''; nav.hidden = sections.length < 2; ctx.nav = nav; ctx.sections = [];
    sections.forEach(function (section) {
      var heading = section.querySelector('.panel-heading h3,.panel-heading h2,h3,h2,h4,.green-sec-h');
      if (!heading || !heading.textContent.trim()) return;
      if (!section.id) section.id = 'folio-settings-section-' + (++serial);
      var caption = heading.cloneNode(true);
      caption.querySelectorAll('form,button,small').forEach(function (n) { n.remove(); });
      var link = el('a', '', caption.textContent.trim()); link.href = '#' + section.id;
      link.addEventListener('click', function (event) {
        event.preventDefault();
        var top = section.getBoundingClientRect().top + window.scrollY - navigationOffset(ctx);
        window.scrollTo({top: Math.max(0, top), behavior: window.matchMedia('(prefers-reduced-motion:reduce)').matches ? 'auto' : 'smooth'});
      });
      nav.appendChild(link);
      ctx.sections.push({section: section, link: link});
    });
    if (!ctx.navResize && window.ResizeObserver) { ctx.navResize = new ResizeObserver(scheduleNavigation); ctx.navResize.observe(nav); }
    prepareSaveBar(ctx, body);
    var preview = document.getElementById('panPreviewBar');
    if (preview && preview.parentElement !== root.querySelector('.folio-settings-intro')) root.querySelector('.folio-settings-intro').appendChild(preview);
    scheduleNavigation();
    if (ctx.initialState == null) requestAnimationFrame(function () { if (current === ctx && ctx.initialState == null) ctx.initialState = formState(root); });
  }
  function apply(ctx, name) {
    if (ctx.applied.has(name)) return;
    ctx.applied.add(name); adapters[name](ctx);
  }
  function scan() {
    var root = document.querySelector('body.admin-theme-folio .folio-settings-workspace');
    if (!root) { dispose(); return; }
    if (current && current.root === root) return;
    dispose();
    var intro = root.querySelector('[data-folio-settings-key]');
    current = {root: root, key: intro ? intro.getAttribute('data-folio-settings-key') : '', label: labels(root), groupFields: groupFields, applied: new Set(), previousScrollPadding: document.documentElement.style.scrollPaddingTop, previousScrollBottom: document.documentElement.style.scrollPaddingBottom};
    var ctx = current;
    Object.keys(adapters).forEach(function (name) { apply(ctx, name); });
    finish(ctx);
    function changed() { requestAnimationFrame(function () { updateDirty(ctx); updateNavigation(ctx); updateSaveBar(ctx); }); }
    root.addEventListener('focusin', function (event) {
      var form = event.target.closest('form');
      if (form && ctx.saveEntries && ctx.saveEntries.some(function (entry) { return entry.form === form; })) { ctx.pinnedSave = form; updateSaveBar(ctx); }
    });
    root.addEventListener('input', changed);
    root.addEventListener('change', changed);
    root.addEventListener('click', changed);
  }
  window.FolioSettings = {
    register: function (name, callback) { adapters[name] = callback; if (current) { apply(current, name); finish(current); } else scan(); },
    scan: scan
  };
  window.addEventListener('scroll', scheduleNavigation, {passive: true});
  window.addEventListener('resize', scheduleNavigation);
  function start() { scan(); new MutationObserver(scan).observe(document.body, {childList: true}); }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start, {once: true}); else start();
}());
