(function () {
  'use strict';
  if (window.__folioLevelsLoaded || !window.FolioSettings) return;
  window.__folioLevelsLoaded = true;
  var current = null, frame = 0;
  function el(tag, cls, text) { var node = document.createElement(tag); if (cls) node.className = cls; if (text != null) node.textContent = text; return node; }
  function icon(name) { var node = el('i', 'fa ' + name); node.setAttribute('aria-hidden', 'true'); return node; }
  function moveContents(from, into) { while (from.firstChild) into.appendChild(from.firstChild); }
  // Display correction only. No form value or data-name is rewritten here.
  function displayText(raw) {
    try {
      var decoder = new TextDecoder('windows-1252'), reverse = {};
      for (var i = 0; i < 256; i++) reverse[decoder.decode(new Uint8Array([i]))] = i;
      var bytes = new Uint8Array(Array.from(raw).map(function (ch) { if (reverse[ch] === undefined) throw new Error('Not a reversible legacy sequence'); return reverse[ch]; }));
      var decoded = new TextDecoder('utf-8', {fatal: true}).decode(bytes);
      return decoder.decode(bytes) === raw && !/[\u0000-\u001f\u007f-\u009f]/.test(decoded) ? decoded : raw;
    } catch (ignore) { return raw; }
  }
  function cleanNodeText(node) {
    var walker = document.createTreeWalker(node, NodeFilter.SHOW_TEXT), nodes = [];
    while (walker.nextNode()) nodes.push(walker.currentNode);
    nodes.forEach(function (text) { text.nodeValue = displayText(text.nodeValue); });
  }
  function dispose() {
    window.removeEventListener('scroll', schedule); window.removeEventListener('resize', schedule);
    if (frame) cancelAnimationFrame(frame); frame = 0; current = null;
  }
  function updateSection() {
    frame = 0;
    if (!current || !current.root.isConnected || !current.editing) return;
    var top = current.nav.getBoundingClientRect().bottom + 12, active = current.sections[0];
    current.sections.forEach(function (item) { if (item.section.getBoundingClientRect().top <= top) active = item; });
    if (window.scrollY + window.innerHeight >= document.documentElement.scrollHeight - 2) active = current.sections[current.sections.length - 1];
    current.sections.forEach(function (item) { if (item === active) item.link.setAttribute('aria-current', 'location'); else item.link.removeAttribute('aria-current'); });
  }
  function schedule() { if (!frame) frame = requestAnimationFrame(updateSection); }
  window.FolioSettings.register('levels_workspace', function (ctx) {
    if (ctx.key !== 'levels') return;
    dispose();
    var root = ctx.root, form = root.querySelector('#levelForm'), first = root.querySelector('tr.level-row');
    if (!form || !first) return;
    var table = first.closest('table'), listPanel = table.closest('.panel'), formPanel = form.closest('.panel');
    if (!listPanel || !formPanel) return;
    root.classList.add('folio-levels-enhanced'); listPanel.classList.add('folio-levels-library'); formPanel.classList.add('folio-levels-editor');
    var state = current = {root: root, form: form, list: listPanel, editor: formPanel, editing: false, sections: [], proxies: [], cards: [], returnY: 0};
    var title = root.querySelector('h1'), description = root.querySelector('.folio-settings-description'), originalTitle = title.textContent, originalDescription = description.textContent;
    var defaults = {all:'全部等级',custom:'自建会员',builtin:'系统内置',search:'搜索等级',search_placeholder:'搜索等级名称或说明',create:'添加等级',import:'导入推荐',custom_title:'自建会员等级',custom_hint:'配置权益，并通过套餐出售',builtin_title:'系统内置等级',builtin_hint:'基础身份与管理员权限',builtin_badge:'内置',empty:'没有匹配的等级',result:'{n} 个结果',permissions:'功能权限',enabled:'已开启',disabled:'未开启',admin_title:'全部权益已开放',users:'用户',plans:'在售套餐',edit:'编辑权益',delete:'删除等级',back:'返回等级列表',editor_nav:'等级编辑分区',quota_help:'计量与额度说明',permission_help:'权限使用说明',edit_title:'编辑会员等级',create_title:'添加会员等级',edit_hint:'设置等级权益，保存后对该等级用户生效。'};
    function label(key) { return ctx.label('levels_' + key) || defaults[key] || key; }
    function textButton(text, glyph, cls) { var node = el('button', cls || '', ''); node.type = 'button'; if (glyph) node.appendChild(icon(glyph)); node.appendChild(el('span', '', text)); return node; }
    var rows = Array.from(table.querySelectorAll('tbody>tr.level-row')), headings = Array.from(table.querySelectorAll('thead tr:last-child th')).map(function (th) { return th.textContent.trim(); });
    var seed = listPanel.querySelector('form'), oldHeading = listPanel.querySelector(':scope>.panel-heading');
    var tools = el('div', 'folio-levels-toolbar'), filters = el('div', 'folio-levels-filters');
    var searchWrap = el('label', 'folio-levels-search'), search = el('input'); search.type = 'search'; search.placeholder = label('search_placeholder'); search.setAttribute('aria-label', label('search')); searchWrap.appendChild(icon('fa-search')); searchWrap.appendChild(search);
    var groupButtons = {}, selectedGroup = 'all';
    [['all', rows.length], ['custom', rows.filter(function (r) { return r.querySelector('.level-edit') && r.querySelector('.level-edit').dataset.type === '0'; }).length], ['builtin', rows.filter(function (r) { return !r.querySelector('.level-edit') || r.querySelector('.level-edit').dataset.type !== '0'; }).length]].forEach(function (spec) {
      var button = textButton(label(spec[0]), '', 'folio-levels-filter'); button.setAttribute('aria-pressed', spec[0] === 'all' ? 'true' : 'false'); button.appendChild(el('small', '', String(spec[1]))); filters.appendChild(button); groupButtons[spec[0]] = button;
      button.addEventListener('click', function () { selectedGroup = spec[0]; filterCards(); });
    });
    var actions = el('div', 'folio-levels-toolbar-actions'), create = textButton(label('create'), 'fa-plus', 'btn btn-primary'); actions.appendChild(create);
    if (seed) { seed.classList.remove('pull-right'); seed.style.margin = '0'; var seedButton = seed.querySelector('button'); seedButton.title = seedButton.textContent.trim(); seedButton.textContent = label('import'); actions.insertBefore(seed, create); }
    tools.appendChild(filters); tools.appendChild(searchWrap); tools.appendChild(actions); listPanel.insertBefore(tools, oldHeading);
    oldHeading.hidden = true; oldHeading.classList.add('folio-levels-old-heading');
    var sections = {};
    ['custom', 'builtin'].forEach(function (key) {
      var section = el('section', 'folio-levels-group'), header = el('header', 'folio-levels-group-heading'), groupTitle = el('h2', '', label(key + '_title'));
      groupTitle.appendChild(el('span', 'folio-levels-group-count', '')); header.appendChild(groupTitle); header.appendChild(el('p', '', label(key + '_hint'))); section.appendChild(header);
      var grid = el('div', 'folio-levels-grid'); section.appendChild(grid); listPanel.appendChild(section); sections[key] = {section: section, grid: grid, count: groupTitle.querySelector('span')};
    });
    var empty = el('div', 'folio-levels-empty'); empty.hidden = true; empty.appendChild(icon('fa-search')); empty.appendChild(el('strong', '', label('empty'))); listPanel.appendChild(empty);
    var originalFooter = listPanel.querySelector(':scope>.panel-footer'); if (originalFooter) listPanel.appendChild(originalFooter);
    rows.forEach(function (row) {
      var cells = Array.from(row.children), edit = row.querySelector('.level-edit'), type = edit ? Number(edit.dataset.type) : 3, builtin = type !== 0, admin = type === 3;
      var card = el('article', 'level-row folio-level-card' + (admin ? ' folio-level-admin' : '')); card.dataset.id = row.dataset.id; card.dataset.levelType = String(type);
      var header = el('header', 'folio-level-card-heading'), badge = el('span', 'folio-level-icon'); badge.appendChild(icon(admin ? 'fa-shield' : builtin ? 'fa-user-o' : 'fa-id-badge')); header.appendChild(badge);
      var identity = el('div', 'folio-level-identity'), name = cells[0].querySelector('b'), heading = el('h3', '', displayText(name ? name.textContent : ''));
      heading.id = 'folio-level-name-' + row.dataset.id; card.setAttribute('aria-labelledby', heading.id); identity.appendChild(heading); if (builtin) identity.appendChild(el('span', 'folio-level-builtin', label('builtin_badge')));
      var remark = cells[0].querySelector('small'); if (remark && remark.textContent.trim()) identity.appendChild(el('p', '', displayText(remark.textContent.trim()))); header.appendChild(identity); card.appendChild(header);
      if (admin) { var unlimited = el('div', 'folio-level-admin-benefits'); unlimited.appendChild(icon('fa-check-circle')); unlimited.appendChild(el('strong', '', label('admin_title'))); unlimited.appendChild(el('p', '', displayText(cells[1].textContent.trim()))); card.appendChild(unlimited); }
      else {
        var metrics = el('dl', 'folio-level-metrics');
        for (var i = 1; i <= 6; i++) { var metric = el('div'), value = el('dd'); metric.appendChild(el('dt', '', headings[i])); moveContents(cells[i], value); metric.appendChild(value); metrics.appendChild(metric); }
        card.appendChild(metrics);
        var permissions = el('ul', 'folio-level-permissions'); permissions.setAttribute('aria-label', label('permissions'));
        for (var j = 7; j <= 11; j++) { var enabled = !!cells[j].querySelector('.fa-check'), item = el('li', enabled ? 'is-enabled' : ''); item.appendChild(icon(enabled ? 'fa-check' : 'fa-minus')); item.appendChild(document.createTextNode(headings[j])); item.title = headings[j] + '：' + label(enabled ? 'enabled' : 'disabled'); permissions.appendChild(item); }
        card.appendChild(permissions);
      }
      var footer = el('footer', 'folio-level-card-footer'), counts = el('div', 'folio-level-counts');
      var userCell = cells[admin ? 2 : 12], planCell = cells[admin ? 3 : 13], actionCell = cells[admin ? 4 : 14];
      var users = el('span'); users.appendChild(icon('fa-user-o')); users.appendChild(el('strong', '', userCell.textContent.trim())); users.appendChild(document.createTextNode(' ' + label('users'))); counts.appendChild(users);
      var plans = el('span'); plans.appendChild(icon('fa-ticket')); plans.appendChild(document.createTextNode(planCell.textContent.trim())); if (!builtin) plans.appendChild(document.createTextNode(' ' + label('plans'))); counts.appendChild(plans); footer.appendChild(counts);
      var cardActions = el('div', 'folio-level-card-actions'); moveContents(actionCell, cardActions);
      if (edit) { edit.textContent = label('edit'); edit.setAttribute('aria-label', label('edit') + '：' + heading.textContent); }
      var remove = cardActions.querySelector('button[type=submit]'); if (remove) { remove.textContent = ''; remove.appendChild(icon('fa-trash-o')); remove.setAttribute('aria-label', label('delete') + '：' + heading.textContent); remove.title = label('delete'); }
      footer.appendChild(cardActions); card.appendChild(footer); sections[builtin ? 'builtin' : 'custom'].grid.appendChild(card);
      state.cards.push({card: card, group: builtin ? 'builtin' : 'custom', text: (heading.textContent + ' ' + (remark ? displayText(remark.textContent) : '')).toLowerCase()});
      row.remove();
    });
    table.closest('.table-responsive').hidden = true;
    var announcement = el('p', 'folio-levels-result'); announcement.setAttribute('role', 'status'); announcement.setAttribute('aria-live', 'polite'); announcement.setAttribute('aria-atomic', 'true'); tools.appendChild(announcement);
    function filterCards() {
      var query = search.value.trim().toLowerCase(), total = 0;
      state.cards.forEach(function (item) { item.card.hidden = !((selectedGroup === 'all' || item.group === selectedGroup) && item.text.indexOf(query) !== -1); if (!item.card.hidden) total++; });
      Object.keys(sections).forEach(function (key) { var count = state.cards.filter(function (item) { return item.group === key && !item.card.hidden; }).length; sections[key].section.hidden = !count; sections[key].count.textContent = String(count); });
      Object.keys(groupButtons).forEach(function (key) { groupButtons[key].setAttribute('aria-pressed', key === selectedGroup ? 'true' : 'false'); });
      announcement.textContent = label('result').replace('{n}', String(total)); empty.hidden = total !== 0;
    }
    search.addEventListener('input', filterCards); filterCards();
    // Editable display fields have no name. Original POST values stay byte-for-byte
    // unchanged until the administrator actually types in a visible display field.
    ['name', 'remark'].forEach(function (key) {
      var original = form.querySelector('[name="' + key + '"]'); if (!original) return;
      var input = el('input', 'form-control folio-level-display-input'); input.type = 'text'; input.id = (original.id || 'folio-level-' + key) + '-display'; input.maxLength = original.maxLength; input.placeholder = original.placeholder; input.setAttribute('data-levels-display-for', key);
      original.hidden = true; original.after(input); var caption = original.closest('.form-group').querySelector('label'); if (caption) caption.htmlFor = input.id;
      input.addEventListener('input', function () { original.value = input.value; original.dispatchEvent(new Event('input', {bubbles: true})); }); state.proxies.push({original: original, input: input, key: key});
    });
    function syncProxies() { state.proxies.forEach(function (entry) { entry.input.value = displayText(entry.original.value); entry.input.readOnly = entry.original.readOnly; entry.input.required = entry.key === 'name' && !entry.original.readOnly; }); var editingName = root.querySelector('#levelEditingName'); if (editingName) editingName.textContent = displayText(editingName.textContent); }
    var capacity = form.querySelector('.folio-settings-fieldset:has([name=space])');
    if (capacity) { var notes = Array.from(capacity.querySelectorAll('.folio-services-field-note')); if (notes.length) { var rules = el('details', 'folio-level-rules'); rules.appendChild(el('summary', '', label('quota_help'))); notes.forEach(function (note) { var blank = note.querySelector('label'); if (blank) blank.remove(); rules.appendChild(note); }); capacity.appendChild(rules); } }
    var flags = form.querySelector('.level-flags'), permissionHint = flags && flags.querySelector(':scope>.hint');
    if (permissionHint) { var help = el('details', 'folio-level-rules'); help.appendChild(el('summary', '', label('permission_help'))); help.appendChild(permissionHint); flags.appendChild(help); }
    var editorHeading = formPanel.querySelector(':scope>.panel-heading'), cancel = form.querySelector('#levelCancel'), formTitle = root.querySelector('#levelFormTitle');
    editorHeading.classList.add('folio-level-editor-heading'); formTitle.classList.add('sr-only'); cancel.textContent = label('back'); cancel.classList.add('folio-level-back'); editorHeading.insertBefore(cancel, editorHeading.firstChild);
    var nav = el('nav', 'folio-level-editor-nav'); nav.setAttribute('aria-label', label('editor_nav')); state.nav = nav; editorHeading.appendChild(nav);
    form.querySelectorAll('.folio-settings-fieldset').forEach(function (section, index) {
      if (!section.id) section.id = 'folio-level-section-' + index; var heading = section.querySelector('h3'), link = el('a', '', heading ? heading.textContent : ''); link.href = '#' + section.id; nav.appendChild(link); state.sections.push({section: section, link: link});
      link.addEventListener('click', function (event) { event.preventDefault(); var bar = document.querySelector('.folio-admin-topbar'), offset = (bar ? bar.getBoundingClientRect().bottom : 0) + editorHeading.getBoundingClientRect().height + 12; window.scrollTo({top: Math.max(0, window.scrollY + section.getBoundingClientRect().top - offset), behavior: 'auto'}); section.tabIndex = -1; section.focus({preventScroll: true}); updateSection(); });
    });
    function mode(editing, restore) {
      state.editing = editing; listPanel.hidden = editing; formPanel.hidden = !editing; root.classList.toggle('folio-levels-editing', editing);
      title.textContent = editing ? label(Number(form.querySelector('[name=id]').value) > 0 ? 'edit_title' : 'create_title') : originalTitle; description.textContent = editing ? label('edit_hint') : originalDescription;
      if (editing) { cancel.style.display = ''; syncProxies(); if (!restore) { var bar = document.querySelector('.folio-admin-topbar'); window.scrollTo({top: Math.max(0, window.scrollY + root.getBoundingClientRect().top - (bar ? bar.getBoundingClientRect().bottom : 0) - 16), behavior: 'auto'}); var firstField = state.proxies[0]; if (firstField) firstField.input.focus({preventScroll: true}); } }
      else if (!restore) { var url = new URL(location.href); if (url.searchParams.has('edit')) { url.searchParams.delete('edit'); history.replaceState(history.state, '', url.href); } window.scrollTo({top: state.returnY, behavior: 'auto'}); create.focus({preventScroll: true}); }
      form.dispatchEvent(new Event('change', {bubbles: true})); schedule();
    }
    create.addEventListener('click', function () { var y = window.scrollY; cancel.click(); state.returnY = y; mode(true, false); });
    root.addEventListener('click', function (event) {
      if (event.target.closest('.level-edit')) { state.returnY = window.scrollY; mode(true, true); requestAnimationFrame(function () { if (root.isConnected) mode(true, false); }); }
      if (event.target.closest('#levelCancel')) mode(false, false);
    });
    syncProxies(); mode(Number(form.querySelector('[name=id]').value) > 0, true);
    window.addEventListener('scroll', schedule, {passive: true}); window.addEventListener('resize', schedule);
  });
  new MutationObserver(function () { if (current && !current.root.isConnected) dispose(); }).observe(document.body, {childList: true});
})();
