(function () {
  'use strict';
  if (window.__folioShortcutsLoaded) return;
  window.__folioShortcutsLoaded = true;
  var dialog = null, root = null, opener = null, selected = [], catalog = [], baseline = '', saving = false, moving = -1;
  function el(tag, cls, text) {
    var node = document.createElement(tag);
    if (cls) node.className = cls;
    if (text !== undefined) node.textContent = text;
    return node;
  }
  function icon(name) { var node = el('i', 'fa ' + (/^fa-[a-z0-9-]+$/.test(name) ? name : 'fa-link')); node.setAttribute('aria-hidden', 'true'); return node; }
  function button(label, glyph, action) {
    var node = el('button', 'folio-shortcuts-icon'); node.type = 'button'; node.setAttribute('aria-label', label); node.title = label;
    node.appendChild(icon(glyph)); node.addEventListener('click', action); return node;
  }
  function request(action, data) {
    var opts = {credentials: 'same-origin', headers: {'Accept': 'application/json'}};
    if (data) { opts.method = 'POST'; opts.body = new URLSearchParams(data); }
    return fetch('./ajax.php?act=' + action, opts).then(function (res) {
      if (!res.ok) throw new Error('请求失败，请稍后重试');
      return res.json();
    }).then(function (data) { if (!data || data.code !== 0) throw new Error(data && data.msg || '读取失败，请重新登录后重试'); return data; });
  }
  function message(text, error) {
    if (!dialog) return;
    var node = dialog.querySelector('[data-shortcuts-status]'); node.textContent = text; node.classList.toggle('is-error', !!error);
  }
  function findCards(nodes, found) {
    (nodes || []).forEach(function (node) { if (node.block === 'theme.admin_shortcuts') found.push(node); findCards(node.children, found); });
    return found;
  }
  function close() {
    if (!dialog || saving) return;
    var old = dialog; dialog = null; old.close(); old.remove(); document.documentElement.classList.remove('folio-shortcuts-open');
    if (opener && opener.isConnected && opener.getClientRects().length) opener.focus();
    else if (root && root.isConnected) { var trigger = root.querySelector('[data-folio-shortcuts-customize]'); if (trigger) trigger.focus(); }
  }
  function move(from, to) {
    if (saving || to < 0 || to >= selected.length) return;
    selected.splice(to, 0, selected.splice(from, 1)[0]); render();
    dialog.querySelectorAll('.folio-shortcuts-selected-card')[to].querySelector('button').focus();
    message('已调整顺序，保存后生效');
  }
  function render() {
    var area = dialog.querySelector('[data-shortcuts-selected]'), choices = dialog.querySelector('[data-shortcuts-catalog]');
    area.textContent = ''; choices.textContent = '';
    dialog.querySelector('[data-shortcuts-count]').textContent = selected.length + ' / 12';
    if (!selected.length) area.appendChild(el('p', 'folio-shortcuts-empty', '还没有管理卡片，从下方选择添加。'));
    selected.forEach(function (item, index) {
      var card = el('li', 'folio-shortcuts-selected-card');
      var handle = button('拖动或使用右侧按钮调整顺序：' + item.label, 'fa-bars', function () { message('可拖动此手柄，或点击上移、下移按钮'); });
      handle.draggable = true; handle.classList.add('folio-shortcuts-drag');
      handle.addEventListener('dragstart', function (event) { moving = index; event.dataTransfer.effectAllowed = 'move'; event.dataTransfer.setData('text/plain', String(index)); card.classList.add('is-dragging'); });
      handle.addEventListener('dragend', function () { moving = -1; card.classList.remove('is-dragging'); });
      card.addEventListener('dragover', function (event) { if (moving >= 0) { event.preventDefault(); event.dataTransfer.dropEffect = 'move'; } });
      card.addEventListener('drop', function (event) { if (moving >= 0) { event.preventDefault(); var from = moving; moving = -1; move(from, index); } });
      card.appendChild(handle); card.appendChild(icon(item.icon));
      var title = el('span', 'folio-shortcuts-card-title'); title.appendChild(el('strong', '', item.label)); title.appendChild(el('small', '', item.description || item.href)); card.appendChild(title);
      var actions = el('span', 'folio-shortcuts-card-actions');
      var up = button('上移 ' + item.label, 'fa-angle-up', function () { move(index, index - 1); }); up.disabled = index === 0 || saving; actions.appendChild(up);
      var down = button('下移 ' + item.label, 'fa-angle-down', function () { move(index, index + 1); }); down.disabled = index === selected.length - 1 || saving; actions.appendChild(down);
      var remove = button('移除 ' + item.label, 'fa-times', function () {
        selected.splice(index, 1); render();
        var controls = dialog.querySelectorAll('.folio-shortcuts-selected-card button');
        (controls.length ? controls[Math.min(index * 4, controls.length - 1)] : dialog.querySelector('[data-shortcuts-search]')).focus();
        message('已移除，保存后生效');
      }); remove.disabled = saving; actions.appendChild(remove); card.appendChild(actions); area.appendChild(card);
    });
    var query = dialog.querySelector('[data-shortcuts-search]').value.trim().toLowerCase();
    catalog.filter(function (item) { return (item.label + ' ' + item.description).toLowerCase().indexOf(query) !== -1; }).forEach(function (item) {
      var label = el('label', 'folio-shortcuts-choice'), check = el('input'); check.type = 'checkbox'; check.checked = selected.some(function (it) { return it.href === item.href; }); check.disabled = saving;
      check.addEventListener('change', function () {
        if (check.checked && selected.length >= 12) { check.checked = false; message('最多选择12张卡片，请先移除一张', true); return; }
        if (check.checked) { var added = Object.assign({}, item); delete added.hidden; selected.push(added); } else selected = selected.filter(function (it) { return it.href !== item.href; });
        render();
        Array.prototype.some.call(choices.querySelectorAll('input'), function (input) { if (input.dataset.href === item.href) { input.focus(); return true; } return false; });
        message('选择已更新，保存后同步到快捷管理');
      }); check.dataset.href = item.href;
      label.appendChild(icon(item.icon)); var text = el('span'); text.appendChild(el('strong', '', item.label)); text.appendChild(el('small', '', item.description)); label.appendChild(text); label.appendChild(check); choices.appendChild(label);
    });
    if (!choices.children.length) choices.appendChild(el('p', 'folio-shortcuts-empty', '没有匹配的管理卡片'));
  }
  function apply(items) {
    var nav = root.querySelector('.folio-overview-shortcuts nav');
    nav.textContent = '';
    items.forEach(function (item) {
      var link = el('a'); link.setAttribute('href', item.href); if (item.blank) { link.target = '_blank'; link.rel = 'noopener noreferrer'; }
      var badge = el('span', 'folio-overview-shortcut-icon'); badge.appendChild(icon(item.icon)); link.appendChild(badge);
      var text = el('span'); text.appendChild(el('strong', '', item.label)); if (item.description) text.appendChild(el('small', '', item.description)); link.appendChild(text); link.appendChild(icon('fa-angle-right')); nav.appendChild(link);
    });
    document.dispatchEvent(new CustomEvent('folio:shortcuts-updated'));
  }
  function save() {
    if (saving) return;
    saving = true; var snapshot = selected.map(function (item) { return Object.assign({}, item); });
    dialog.querySelectorAll('button,input,summary').forEach(function (node) { if ('disabled' in node) node.disabled = true; });
    var submit = dialog.querySelector('[data-shortcuts-save]'); submit.textContent = '保存中…'; message('正在保存快捷管理…');
    request('adminShortcutsSave', {items: JSON.stringify(snapshot), base: baseline}).then(function () {
      saving = false; apply(snapshot); close();
    }).catch(function (error) {
      saving = false; dialog.querySelectorAll('button,input').forEach(function (node) { node.disabled = false; }); render();
      submit.textContent = '保存'; message(error.message, true);
    });
  }
  function open(trigger) {
    if (dialog) return;
    root = document.querySelector('.folio-overview');
    if (!root || !root.querySelector('.folio-overview-shortcuts')) return;
    opener = trigger; selected = []; catalog = []; dialog = el('dialog', 'folio-shortcuts-dialog'); dialog.setAttribute('aria-labelledby', 'folio-shortcuts-dialog-title');
    // 固定结构不插入用户提供的HTML；卡片内容全部通过textContent填充。
    dialog.innerHTML = '<header><div><span class="folio-shortcuts-kicker">工作区 / 快捷管理</span><h2 id="folio-shortcuts-dialog-title">自定义管理卡片</h2><p>选择常用入口，保存后同步到侧边栏。</p></div></header><div class="folio-shortcuts-scroll"><section><div class="folio-shortcuts-section-head"><h3>已选卡片</h3><span data-shortcuts-count>0 / 12</span></div><p class="folio-shortcuts-hint">拖动手柄或使用上下按钮调整显示顺序</p><ol data-shortcuts-selected></ol></section><section><div class="folio-shortcuts-section-head"><h3>选择卡片</h3></div><label class="folio-shortcuts-search"><i class="fa fa-search" aria-hidden="true"></i><input type="search" data-shortcuts-search placeholder="搜索管理入口" aria-label="搜索管理卡片"></label><div class="folio-shortcuts-catalog" data-shortcuts-catalog></div></section><details class="folio-shortcuts-new"><summary>添加自定义链接卡片</summary><form><label>卡片名称<input name="label" maxlength="64" required autocomplete="off"></label><label>跳转链接<input name="href" maxlength="500" required placeholder="./file.php 或 https://example.com" autocomplete="off"></label><label>卡片说明<input name="description" maxlength="160" autocomplete="off"></label><label class="folio-shortcuts-blank"><input type="checkbox" name="blank"> 在新窗口打开</label><button type="submit" class="btn">添加卡片</button></form></details></div><footer><p role="status" aria-live="polite" data-shortcuts-status>正在读取卡片…</p><div><button type="button" class="btn" data-shortcuts-cancel>取消</button><button type="button" class="btn btn-primary" data-shortcuts-save disabled>保存</button></div></footer>';
    var exit = button('关闭自定义快捷管理', 'fa-times', close); exit.classList.add('folio-shortcuts-close'); dialog.querySelector('header').appendChild(exit);
    dialog.addEventListener('cancel', function (event) { event.preventDefault(); close(); });
    dialog.addEventListener('click', function (event) { if (event.target === dialog) { var rect = dialog.getBoundingClientRect(); if (event.clientX < rect.left || event.clientX > rect.right || event.clientY < rect.top || event.clientY > rect.bottom) close(); } });
    dialog.querySelector('[data-shortcuts-cancel]').addEventListener('click', close); dialog.querySelector('[data-shortcuts-save]').addEventListener('click', save);
    dialog.querySelector('[data-shortcuts-search]').addEventListener('input', function () { if (catalog.length) render(); });
    dialog.querySelector('form').addEventListener('submit', function (event) {
      event.preventDefault(); if (saving) return;
      var form = event.currentTarget, href = form.elements.href.value.trim(), label = form.elements.label.value.trim();
      if (!label || /[\x00-\x20\x7f]/.test(href) || !/^(https?:\/\/[^\s"'<>\\]+|(?![A-Za-z][A-Za-z0-9+.\-]*:|\/\/)[^\s"'<>\\]+)$/.test(href)) { message('请填写卡片名称及有效的站内链接或 http(s) 地址', true); return; }
      if (selected.length >= 12) { message('最多选择12张卡片，请先移除一张', true); return; }
      if (catalog.some(function (item) { return item.href === href; })) { message('该链接已有卡片，请在选择列表中勾选', true); return; }
      var item = {label: label, href: href, description: form.elements.description.value.trim(), icon: 'fa-link'}; if (form.elements.blank.checked) item.blank = 1;
      catalog.push(item); selected.push(Object.assign({}, item)); form.reset(); render(); message('已添加卡片，保存后生效');
    });
    dialog.querySelector('.folio-shortcuts-scroll').inert = true;
    document.body.appendChild(dialog); dialog.showModal(); document.documentElement.classList.add('folio-shortcuts-open');
    var instance = dialog;
    request('layoutGet&theme=folio&page=admin%2Findex').then(function (data) {
      if (dialog !== instance) return;
      if (data.draft !== null) throw new Error('总览有未发布的布局草稿，请先到「页面布局」发布或丢弃草稿，再自定义');
      var cards = findCards(data.published || data.default, []);
      if (cards.length !== 1) throw new Error('请在「页面布局」保留一张常用管理入口卡片后，再自定义');
      var def = (data.blocks || []).filter(function (item) { return item.id === 'theme.admin_shortcuts'; })[0];
      var field = def && def.schema.filter(function (item) { return item.key === 'items'; })[0];
      baseline = cards[0].config && cards[0].config.items !== undefined ? cards[0].config.items : field && field.default || '[]';
      var original = JSON.parse(baseline); selected = original.filter(function (item) { return !item.hidden; }); catalog = [];
      var groups = {files: '文件与目录', users: '用户与记录', settings: '站点设置'};
      document.querySelectorAll('.navbar-nav [data-folio-admin-group] .dropdown-menu a[href]').forEach(function (link) {
        var group = link.closest('[data-folio-admin-group]'), key = group.dataset.folioAdminGroup;
        if (!groups[key]) return;
        var glyph = link.querySelector('i'), match = glyph && glyph.className.match(/\bfa-(?!fw\b)[a-z0-9-]+/);
        catalog.push({label: link.textContent.trim(), href: link.getAttribute('href'), description: groups[key], icon: match ? match[0] : 'fa-link'});
      });
      original.forEach(function (item) { var at = catalog.findIndex(function (it) { return it.href === item.href; }); if (at < 0) catalog.push(item); else catalog[at] = item; });
      render(); instance.querySelector('.folio-shortcuts-scroll').inert = false; instance.querySelector('[data-shortcuts-save]').disabled = false; message('勾选添加卡片，取消会放弃本次修改');
    }).catch(function (error) { if (dialog === instance) message(error.message, true); });
  }
  document.addEventListener('click', function (event) { var trigger = event.target.closest('[data-folio-shortcuts-customize]'); if (trigger) { event.preventDefault(); open(trigger); } });
  new MutationObserver(function () { if (dialog && root && !root.isConnected && !saving) close(); }).observe(document.body, {childList: true});
})();
