(function () {
  'use strict';
  if (window.__folioPlansLoaded || !window.FolioSettings) return;
  window.__folioPlansLoaded = true;
  var current = null;
  function el(tag, cls, text) { var n = document.createElement(tag); if (cls) n.className = cls; if (text != null) n.textContent = text; return n; }
  // 只修正能够严格往返的历史误编码显示，原data属性、表单值和数据库不变。
  function display(raw) {
    try {
      var legacy = new TextDecoder('windows-1252'), reverse = {};
      for (var i = 0; i < 256; i++) reverse[legacy.decode(new Uint8Array([i]))] = i;
      var bytes = new Uint8Array(Array.from(raw).map(function (c) { if (reverse[c] === undefined) throw Error('Not reversible'); return reverse[c]; }));
      var text = new TextDecoder('utf-8', {fatal: true}).decode(bytes);
      return legacy.decode(bytes) === raw && !/[\u0000-\u001f\u007f-\u009f]/.test(text) ? text : raw;
    } catch (ignore) { return raw; }
  }
  function textNodes(node) { var w = document.createTreeWalker(node, NodeFilter.SHOW_TEXT), a = []; while (w.nextNode()) a.push(w.currentNode); a.forEach(function (n) { n.nodeValue = display(n.nodeValue); }); }
  function dispose() { if (current) { current.observer.disconnect(); if (current.frame) cancelAnimationFrame(current.frame); current = null; } }
  window.FolioSettings.register('plans_catalog', function (ctx) {
    if (ctx.key !== 'payment') return;
    dispose();
    var root = ctx.root, tbody = root.querySelector('#planTbody'), table = tbody && tbody.closest('table'), panel = table && table.closest('.panel');
    if (!panel || panel.dataset.folioPlansReady) return;
    panel.dataset.folioPlansReady = '1'; panel.classList.add('folio-plans-catalog'); root.classList.add('folio-plans-enhanced');
    var defaults = {type:'套餐类型',category:'套餐分类',all:'全部',uncategorized:'未分类',search:'搜索套餐',placeholder:'搜索名称、分类、权益或 ID',state:'上架状态',any_state:'全部状态',enabled:'已上架',disabled:'已下架',legacy:'旧版停售',reset:'重置筛选',expand:'展开全部',collapse:'收起全部',result:'找到 {n} / {total} 个套餐',empty:'没有符合条件的套餐',empty_hint:'调整分类、状态或关键词后再试。',group:'分类：{name}',items:'{n} 个套餐'};
    function label(key) { return ctx.label('plans_' + key) || defaults[key] || key; }
    function button(text, cls) { var n = el('button', cls, text); n.type = 'button'; return n; }
    var tools = el('div', 'folio-plans-tools'), filters = el('div', 'folio-plans-filters'), types = el('div', 'folio-plans-chip-list'), cats = el('div', 'folio-plans-chip-list');
    [[types, 'type'], [cats, 'category']].forEach(function (spec) { var row = el('div', 'folio-plans-filter-row'); row.appendChild(el('span', 'folio-plans-filter-label', label(spec[1]))); spec[0].setAttribute('role', 'group'); spec[0].setAttribute('aria-label', label(spec[1])); row.appendChild(spec[0]); filters.appendChild(row); });
    var searchRow = el('div', 'folio-plans-search-row'), searchLabel = el('label', 'folio-plans-search'), search = el('input'); search.type = 'search'; search.placeholder = label('placeholder'); search.setAttribute('aria-label', label('search')); searchLabel.appendChild(el('span', 'sr-only', label('search'))); searchLabel.appendChild(search); searchRow.appendChild(searchLabel);
    var stateLabel = el('label', 'folio-plans-state'), status = el('select'); stateLabel.appendChild(el('span', 'sr-only', label('state'))); status.setAttribute('aria-label', label('state'));
    [['all','any_state'],['1','enabled'],['0','disabled'],['legacy','legacy']].forEach(function (s) { var option = el('option', '', label(s[1])); option.value = s[0]; status.appendChild(option); }); stateLabel.appendChild(status); searchRow.appendChild(stateLabel);
    var reset = button(label('reset'), 'folio-plans-reset'); searchRow.appendChild(reset); var groupActions = el('div', 'folio-plans-group-actions'), expand = button(label('expand')), collapse = button(label('collapse')); groupActions.appendChild(expand); groupActions.appendChild(collapse); searchRow.appendChild(groupActions);
    var result = el('p', 'folio-plans-result'); result.setAttribute('role', 'status'); result.setAttribute('aria-live', 'polite'); result.setAttribute('aria-atomic', 'true'); tools.appendChild(filters); tools.appendChild(searchRow); tools.appendChild(result); panel.insertBefore(tools, table.closest('.table-responsive'));
    cats.classList.add('folio-plans-category-chips');
    var categorySelect = el('select','folio-plans-category-select'); categorySelect.setAttribute('aria-label',label('category')); cats.after(categorySelect);
    var state = current = {root:root,frame:0,observer:null}, records = [], groups = [], typeFilter = null, categoryFilter = null, collapsed = new Set(), typeButtons = [], categoryButtons = [], categoryValues = [null];
    categorySelect.addEventListener('change',function () { categoryFilter = categoryValues[Number(categorySelect.value)]; collapsed.clear(); filter(); });
    function makeChip(container, value, text, count, list, kind) {
      var b = button('', 'folio-plans-chip'); b.dataset.planFilter = kind; b.dataset.planValue = value == null ? '*' : value; b.appendChild(el('span', '', text)); b.appendChild(el('small', '', String(count))); b.setAttribute('aria-pressed', 'false'); container.appendChild(b); list.push({value:value,node:b});
      b.addEventListener('click', function () { if (kind === 'type') typeFilter = value; else categoryFilter = value; collapsed.clear(); filter(); });
    }
    function filter() {
      var q = search.value.trim().toLowerCase(), matches = 0;
      groups.forEach(function (g) {
        var visible = g.items.filter(function (r) { return (typeFilter === null || r.kind === typeFilter) && (categoryFilter === null || r.category === categoryFilter) && (status.value === 'all' || r.status === status.value) && (!q || r.text.indexOf(q) !== -1); });
        var folded = collapsed.has(g.key); g.row.hidden = !visible.length; g.button.setAttribute('aria-expanded', folded ? 'false' : 'true'); g.count.textContent = label('items').replace('{n}', String(visible.length));
        g.items.forEach(function (r) { r.row.hidden = folded || visible.indexOf(r) === -1; }); matches += visible.length;
      });
      typeButtons.forEach(function (b) { b.node.setAttribute('aria-pressed', b.value === typeFilter ? 'true' : 'false'); }); categoryButtons.forEach(function (b) { b.node.setAttribute('aria-pressed', b.value === categoryFilter ? 'true' : 'false'); });
      categorySelect.value = String(Math.max(0,categoryValues.indexOf(categoryFilter)));
      empty.hidden = matches !== 0; result.textContent = label('result').replace('{n}', String(matches)).replace('{total}', String(records.length));
      reset.disabled = !q && typeFilter === null && categoryFilter === null && status.value === 'all' && !collapsed.size;
      expand.disabled = !collapsed.size; collapse.disabled = !groups.some(function (g) { return !g.row.hidden && !collapsed.has(g.key); });
    }
    var empty = el('tr', 'folio-plan-owned folio-plans-empty'), emptyCell = el('td'); emptyCell.colSpan = 10; emptyCell.appendChild(el('strong', '', label('empty'))); emptyCell.appendChild(el('p', '', label('empty_hint'))); empty.appendChild(emptyCell);
    function rebuild() {
      state.frame = 0; if (!root.isConnected) return;
      records = []; groups = []; typeButtons = []; categoryButtons = []; var categories = new Map(), kinds = new Map();
      tbody.querySelectorAll(':scope>.folio-plan-owned').forEach(function (n) { n.remove(); });
      Array.from(tbody.children).forEach(function (row) {
        if (!row.matches('.plan-row')) { row.hidden = true; return; }
        var cells = row.cells, edit = row.querySelector('.plan-edit'), rawCategory = edit ? edit.dataset.category : (cells[2].querySelector('.text-muted') ? '' : cells[2].textContent.trim()), kind = edit ? edit.dataset.kind : 'legacy';
        var category = rawCategory || '', categoryName = category ? display(category) : label('uncategorized');
        [cells[1],cells[2],cells[4]].forEach(textNodes); row.dataset.folioPlanGrouped = '1';
        var record = {row:row,category:category,kind:kind,status:edit ? edit.dataset.enable : 'legacy',text:(row.dataset.id+' '+[cells[1],cells[2],cells[3],cells[4]].map(function (c) { return c.textContent; }).join(' ')).toLowerCase()}; records.push(record);
        if (!categories.has(category)) categories.set(category,{key:category,title:categoryName,items:[]}); categories.get(category).items.push(record);
        if (!kinds.has(kind)) kinds.set(kind,{title:cells[3].textContent.trim(),count:0}); kinds.get(kind).count++;
      });
      if (typeFilter !== null && !kinds.has(typeFilter)) typeFilter = null; if (categoryFilter !== null && !categories.has(categoryFilter)) categoryFilter = null;
      Array.from(collapsed).forEach(function (key) { if (!categories.has(key)) collapsed.delete(key); });
      types.textContent = ''; cats.textContent = ''; categorySelect.textContent = ''; categoryValues = [null];
      var allCategory = el('option','',label('all')+' ('+records.length+')'); allCategory.value = '0'; categorySelect.appendChild(allCategory);
      makeChip(types,null,label('all'),records.length,typeButtons,'type'); makeChip(cats,null,label('all'),records.length,categoryButtons,'category');
      kinds.forEach(function (k,key) { makeChip(types,key,k.title,k.count,typeButtons,'type'); });
      categories.forEach(function (g) {
        makeChip(cats,g.key,g.title,g.items.length,categoryButtons,'category');
        categoryValues.push(g.key); var categoryOption = el('option','',g.title+' ('+g.items.length+')'); categoryOption.value = String(categoryValues.length-1); categorySelect.appendChild(categoryOption);
        g.row = el('tr', 'folio-plan-owned folio-plan-group'); var cell = el('td'); cell.colSpan = 10; g.button = button('', 'folio-plan-group-toggle'); g.button.setAttribute('aria-label',label('group').replace('{name}',g.title)); var chevron = el('i','fa fa-angle-down'); chevron.setAttribute('aria-hidden','true'); g.button.appendChild(chevron); g.button.appendChild(el('strong','',g.title)); g.count = el('span'); g.button.appendChild(g.count); cell.appendChild(g.button); g.row.appendChild(cell); tbody.appendChild(g.row); g.items.forEach(function (r) { tbody.appendChild(r.row); }); groups.push(g);
        g.button.addEventListener('click', function () { if (collapsed.has(g.key)) collapsed.delete(g.key); else collapsed.add(g.key); filter(); });
      });
      tbody.appendChild(empty); filter();
    }
    search.addEventListener('input', function () { collapsed.clear(); filter(); }); status.addEventListener('change', function () { collapsed.clear(); filter(); }); reset.addEventListener('click', function () { search.value = ''; status.value = 'all'; typeFilter = categoryFilter = null; collapsed.clear(); filter(); }); expand.addEventListener('click', function () { collapsed.clear(); filter(); }); collapse.addEventListener('click', function () { groups.forEach(function (g) { if (!g.row.hidden) collapsed.add(g.key); }); filter(); });
    rebuild();
    state.observer = new MutationObserver(function (changes) {
      var replaced = changes.some(function (m) { return Array.from(m.addedNodes).concat(Array.from(m.removedNodes)).some(function (n) { return n.nodeType === 1 && !n.matches('.folio-plan-owned') && ((n.matches('.plan-row') && !n.dataset.folioPlanGrouped) || (!n.matches('.plan-row') && n.tagName === 'TR')); }); });
      if (replaced && !state.frame) state.frame = requestAnimationFrame(rebuild);
    }); state.observer.observe(tbody,{childList:true});
  });
  new MutationObserver(function () { if (current && !current.root.isConnected) dispose(); }).observe(document.body,{childList:true});
})();
