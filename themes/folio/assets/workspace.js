(function () {
  'use strict';
  if (!document.body.classList.contains('theme-folio') || document.body.classList.contains('folio-share')) return;
  var body = document.body, activeRow = null, returnFocus = null;
  var personalFiles = !!document.querySelector('.usercenter') || new URLSearchParams(location.search).get('m') === 'mine';
  var previewRun = 0, previewAbort = null;
  var inspectorPanel = document.querySelector('.folio-inspector'), inspectorFrame = 0, inspectorObserver = null, titleDisclosure = null;
  function all(sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); }
  function text(sel, row) { var el = row.querySelector(sel); return el ? el.textContent.trim() : ''; }
  function fill(key, value) { var el = document.querySelector('[data-folio-details-' + key + ']'); if (el) { el.textContent = value || '未提供'; if (key === 'name') el.title = value || ''; } }
  function prepareDetailsTitle() {
    var name = document.querySelector('[data-folio-details-name]'); if (!name) return;
    var disclosure = name.closest('.folio-details-title');
    // 已发布的旧模板也使用同一个可展开标题，保留原名称节点。
    if (!disclosure) {
      disclosure = document.createElement('details'); disclosure.className = 'folio-details-title';
      var summary = document.createElement('summary'), icon = document.createElement('i'); icon.className = 'fa fa-angle-down'; icon.setAttribute('aria-hidden','true');
      name.parentNode.insertBefore(disclosure, name); summary.appendChild(name); summary.appendChild(icon); disclosure.appendChild(summary);
    }
    if (titleDisclosure !== disclosure) {
      if (titleDisclosure) titleDisclosure.removeEventListener('toggle', scheduleInspector);
      titleDisclosure = disclosure; titleDisclosure.addEventListener('toggle', scheduleInspector);
    }
    titleDisclosure.open = false;
  }
  function prepareDetailsBody() {
    var content = inspectorPanel && inspectorPanel.querySelector('[data-folio-details-content]');
    if (!content || content.querySelector('.folio-details-body')) return;
    var scroll = document.createElement('div'); scroll.className = 'folio-details-body';
    content.insertBefore(scroll, content.firstChild);
    all(':scope > *', content).forEach(function (el) { if (el !== scroll && !el.classList.contains('folio-details-actions')) scroll.appendChild(el); });
  }
  function syncInspectorBounds() {
    inspectorFrame = 0;
    if (!inspectorPanel) return;
    if (!matchMedia('(min-width:1280px)').matches) {
      inspectorPanel.style.removeProperty('--folio-inspector-top'); inspectorPanel.style.removeProperty('--folio-inspector-max-height'); return;
    }
    var top = 0;
    all('.folio-topbar,.theme-announcement-bar').forEach(function (el) {
      var rect = el.getBoundingClientRect(), style = getComputedStyle(el);
      if (rect.height && (style.position === 'fixed' || style.position === 'sticky')) top = Math.max(top, (parseFloat(style.top) || 0) + rect.height);
    });
    top = Math.ceil(top) + 12;
    // 限在文件区域与视口内，滚到分页末尾时也不被父区域挤到公告后面。
    var bottom = Math.min(innerHeight - 16, inspectorPanel.parentElement.getBoundingClientRect().bottom - 1);
    inspectorPanel.style.setProperty('--folio-inspector-top', top + 'px');
    inspectorPanel.style.setProperty('--folio-inspector-max-height', Math.max(0, Math.floor(bottom - top)) + 'px');
  }
  function scheduleInspector() { if (inspectorPanel && !inspectorFrame) inspectorFrame = requestAnimationFrame(syncInspectorBounds); }
  function closeMenus(except) { all('.folio-more[open]').forEach(function (el) { if (el !== except) el.open = false; }); }
  function positionMenu(details) {
    var menu = details.querySelector('.folio-more-menu'), trigger = details.querySelector('summary'); if (!menu || !trigger) return;
    var host = details.closest('.folio-files-main,.folio-browser'), bounds = host && host.getBoundingClientRect();
    var left = Math.max(12, bounds ? bounds.left + 8 : 12), right = Math.min(innerWidth - 12, bounds ? bounds.right - 8 : innerWidth - 12);
    var top = 8, bottom = innerHeight - (matchMedia('(max-width:767px)').matches ? 76 : 12);
    all('.folio-topbar,.theme-announcement-bar').forEach(function (el) { top = Math.max(top, el.getBoundingClientRect().bottom + 8); });
    menu.style.position = 'fixed'; menu.style.right = 'auto'; menu.style.bottom = 'auto';
    menu.style.maxWidth = Math.max(1, right - left) + 'px'; menu.style.maxHeight = Math.max(44, bottom - top) + 'px';
    var anchor = trigger.getBoundingClientRect(), width = menu.offsetWidth, height = menu.offsetHeight;
    details._folioMenuAnchor = {left:anchor.left, top:anchor.top, width:innerWidth, height:innerHeight};
    var y = anchor.top - height - 8 >= top ? anchor.top - height - 8 : anchor.bottom + 8;
    menu.style.left = Math.max(left, Math.min(anchor.right - width, right - width)) + 'px';
    menu.style.top = Math.max(top, Math.min(y, bottom - height)) + 'px';
  }
  function menuToggled() {
    if (this.open) { closeMenus(this); positionMenu(this); }
    else { delete this._folioMenuAnchor; var menu = this.querySelector('.folio-more-menu'); if (menu) ['position','left','top','right','bottom','max-width','max-height'].forEach(function (key) { menu.style.removeProperty(key); }); }
  }
  function menuScrolled(event) {
    var insideMenu = event.target.closest && event.target.closest('.folio-more-menu'); if (insideMenu) return;
    all('.folio-more[open]').forEach(function (el) {
      var saved = el._folioMenuAnchor, anchor = el.querySelector('summary').getBoundingClientRect();
      if (saved && (Math.abs(saved.left - anchor.left) > 1 || Math.abs(saved.top - anchor.top) > 1)) el.open = false;
    });
  }
  function menuResized() { all('.folio-more[open]').forEach(function (el) { var saved = el._folioMenuAnchor; if (saved && (saved.width !== innerWidth || saved.height !== innerHeight)) el.open = false; }); }
  function openFolder(row) {
    var link = row && row.querySelector('a.fd-link[href]');
    if (link) link.click();
  }
  function actionLabel(action) {
    if (action.querySelector('.folio-action-label')) return;
    var title = action.title || '操作', parts = title.match(/^(.+?)[（(]([^）)]+)[）)]$/);
    action.setAttribute('aria-label', action.getAttribute('aria-label') || title);
    var label = document.createElement('span'); label.className = 'folio-action-label'; label.textContent = parts ? parts[1] : title;
    if (parts) { var note = document.createElement('small'); note.className = 'folio-action-note'; note.textContent = parts[2]; label.appendChild(note); }
    action.appendChild(label);
  }
  function responsiveActions() {
    var compact = body.classList.contains('folio-list') && matchMedia('(max-width:767px)').matches;
    all('.folio-browser tr[data-folio-ready]').forEach(function (row) {
      var actions = row._folioActions, acts = row.querySelector('.uc-acts,.file-actions'); if (!actions || !acts) return;
      if (row._folioCompact === compact) return;
      row._folioCompact = compact;
      var details = acts.querySelector('.folio-more'), menu = details.querySelector('.folio-more-menu'), info = row.querySelector('[data-folio-info]');
      details.open = false; details.hidden = !compact && actions.length <= 2;
      actions.forEach(function (action, index) {
        if (compact || index >= 2) menu.appendChild(action);
        else acts.insertBefore(action, details);
      });
      (compact ? menu : acts).appendChild(info);
    });
  }
  function storedView() {
    var fallback = body.getAttribute('data-folio-default-view') === 'list' ? 'list' : 'grid';
    try { var saved = localStorage.getItem('folio.fileView'); if (saved === 'grid' || saved === 'list') return saved; } catch (e) {}
    return fallback;
  }
  function view(mode, remember) {
    body.classList.toggle('folio-grid', mode === 'grid'); body.classList.toggle('folio-list', mode === 'list');
    responsiveActions();
    scheduleInspector();
    all('[data-folio-view]').forEach(function (el) { el.setAttribute('aria-pressed', String(el.dataset.folioView === mode)); });
    if (remember) { try { localStorage.setItem('folio.fileView', mode); } catch (e) {} }
  }
  function closeDetails(restore) {
    clearPreview();
    body.classList.remove('folio-inspector-open'); body.classList.add('folio-inspector-closed');
    var panel = document.querySelector('.folio-inspector'); if (panel) { panel.removeAttribute('role'); panel.removeAttribute('aria-modal'); }
    all('[data-folio-toggle-details]').forEach(function (el) { el.setAttribute('aria-expanded', 'false'); });
    if (restore && returnFocus && document.contains(returnFocus)) returnFocus.focus();
  }
  function openDetails(trigger) {
    returnFocus = trigger || document.activeElement;
    body.classList.remove('folio-inspector-closed'); body.classList.add('folio-inspector-open');
    all('[data-folio-toggle-details]').forEach(function (el) { el.setAttribute('aria-expanded', 'true'); });
    if (activeRow) renderPreview(activeRow);
    scheduleInspector();
    var panel = document.querySelector('.folio-inspector');
    if (panel && window.matchMedia('(max-width:1279px)').matches) { panel.setAttribute('role', 'dialog'); panel.setAttribute('aria-modal', 'true'); if (trigger) panel.querySelector('[data-folio-close-details]').focus(); }
  }
  function showDetails(row, trigger) {
    activeRow = row;
    prepareDetailsTitle();
    prepareDetailsBody();
    if (inspectorPanel) { inspectorPanel.scrollTop = 0; var detailsBody = inspectorPanel.querySelector('.folio-details-body'); if (detailsBody) detailsBody.scrollTop = 0; }
    if (titleDisclosure) titleDisclosure.scrollTop = 0;
    all('.folio-selected').forEach(function (el) { el.classList.remove('folio-selected'); el.removeAttribute('aria-selected'); });
    row.classList.add('folio-selected'); row.setAttribute('aria-selected', 'true');
    var name = row.dataset.folioName, folder = row.classList.contains('fd-row');
    fill('name', name); fill('type', folder ? '文件夹' : (row.dataset.folioExtension || '文件').toUpperCase());
    fill('size', text('.uc-col-size,.fl-size', row) || row.dataset.size);
    fill('time', text('.uc-col-time,.fl-time', row) || row.dataset.time);
    fill('state', folder ? '虚拟目录' : (text('.uc-col-state', row) || (row.dataset.lock === '1' ? '需要访问密码' : '公开文件')));
    var actions = document.querySelector('[data-folio-details-actions]');
    if (actions) {
      actions.textContent = '';
      all('.uc-acts a[href],.file-actions a[href]', row).slice(0, 2).forEach(function (link) {
        var a = document.createElement('a'); a.href = link.href; a.textContent = link.title || (folder ? '打开文件夹' : '打开文件'); a.className = 'uc-btn';
        if (link.target) { a.target = link.target; a.rel = 'noopener'; }
        a.addEventListener('click', function (e) { if (!e.ctrlKey && !e.metaKey && !e.shiftKey && !e.altKey) { e.preventDefault(); link.click(); } });
        actions.appendChild(a);
      });
    }
    var empty = document.querySelector('[data-folio-details-empty]'), content = document.querySelector('[data-folio-details-content]');
    if (empty) empty.hidden = true; if (content) content.hidden = false;
    openDetails(trigger);
    if (trigger && window.matchMedia('(max-width: 1279px)').matches) {
      var close = document.querySelector('.folio-inspector [data-folio-close-details]'); if (close) close.focus();
    }
  }
  function clearPreview() {
    previewRun++;
    if (previewAbort) { previewAbort.abort(); previewAbort = null; }
    var art = document.querySelector('[data-folio-details-icon]'); if (!art) return;
    all('img,video,audio', art).forEach(function (media) {
      media.onload = media.onerror = media.onloadedmetadata = null;
      if (media.pause) media.pause();
      media.removeAttribute('src');
      if (media.load) media.load();
    });
    art.textContent = ''; art.classList.remove('is-media','is-text','is-audio'); art.removeAttribute('aria-busy');
  }
  function renderPreview(row) {
    clearPreview();
    var art = document.querySelector('[data-folio-details-icon]'); if (!art) return;
    var run = previewRun, kind = row.dataset.previewKind, src = row.dataset.preview;
    art.removeAttribute('aria-hidden'); art.dataset.kind = row.dataset.folioKind;
    function current() { return run === previewRun && activeRow === row && document.contains(art); }
    function fallback(message) {
      if (!current()) return;
      art.textContent = ''; art.classList.remove('is-media','is-text','is-audio'); art.setAttribute('aria-busy','false');
      var icon = document.createElement('i'); icon.className = 'fa ' + (row.dataset.folioIcon || 'fa-file-o'); icon.setAttribute('aria-hidden','true'); art.appendChild(icon);
      var note = document.createElement('span'); note.className = 'folio-preview-message'; note.textContent = message; note.setAttribute('role','status'); art.appendChild(note);
    }
    var restricted = row.classList.contains('folio-password-ready') || row.classList.contains('is-blocked') || row.querySelector('.uc-col-state .uc-badge-danger');
    if (restricted || !src || !/^(image|video|audio|text)$/.test(kind || '')) {
      fallback(row.classList.contains('fd-row') ? '文件夹' : row.classList.contains('folio-password-ready') ? '输入密码后可在文件页查看' : restricted ? '当前文件暂不可预览' : '打开文件页查看更多'); return;
    }
    try { var url = new URL(src, location.href); if (url.origin !== location.origin || !/^https?:$/.test(url.protocol)) throw new Error('preview origin'); src = url.href; }
    catch (e) { fallback('预览暂不可用'); return; }
    art.setAttribute('aria-busy','true');
    var status = document.createElement('span'); status.className = 'folio-preview-message'; status.setAttribute('role','status'); status.textContent = '正在加载预览…'; art.appendChild(status);
    function loaded() { if (current()) { status.remove(); art.setAttribute('aria-busy','false'); } }
    if (kind === 'image') {
      var link = document.createElement('a'), viewLink = row.dataset.view || (row.querySelector('a[title="查看"]') || {}).href;
      link.className = 'folio-preview-image-link';
      if (viewLink) { link.href = viewLink; link.setAttribute('aria-label','打开' + row.dataset.folioName + '的完整预览'); }
      var img = document.createElement('img'); img.alt = row.dataset.folioName; img.decoding = 'async'; img.onload = loaded; img.onerror = function () { fallback('图片预览加载失败，请打开文件页查看'); };
      link.appendChild(img); art.prepend(link); art.classList.add('is-media'); img.src = src; return;
    }
    if (kind === 'video' || kind === 'audio') {
      var media = document.createElement(kind); media.controls = true; media.preload = 'metadata'; media.setAttribute('aria-label',row.dataset.folioName + '的预览');
      if (kind === 'video') media.playsInline = true;
      else { var audioIcon = document.createElement('i'); audioIcon.className = 'fa fa-file-audio-o'; audioIcon.setAttribute('aria-hidden','true'); art.prepend(audioIcon); }
      media.onloadedmetadata = loaded; media.onerror = function () { fallback('浏览器无法预览此文件，请打开文件页查看'); };
      art.prepend(media); art.classList.add(kind === 'audio' ? 'is-audio' : 'is-media'); media.src = src; return;
    }
    var controller = window.AbortController ? new AbortController() : null; previewAbort = controller;
    fetch(src, { credentials:'same-origin', headers:{'Accept':'text/plain, */*; q=0.01'}, signal:controller ? controller.signal : undefined })
      .then(function (response) {
        if (!response.ok || !/^text\/plain\b/i.test(response.headers.get('Content-Type') || '')) throw new Error('preview response');
        if (!response.body || !window.TextDecoder) return response.text();
        var reader = response.body.getReader(), decoder = new TextDecoder(), value = '';
        function read() { return reader.read().then(function (chunk) {
          if (chunk.done) return value + decoder.decode();
          value += decoder.decode(chunk.value, {stream:true});
          if (value.length > 4000) { reader.cancel(); return value; }
          return read();
        }); }
        return read();
      }).then(function (value) {
        if (!current()) return;
        previewAbort = null; art.textContent = ''; art.classList.add('is-text'); art.setAttribute('aria-busy','false');
        var pre = document.createElement('pre'); pre.tabIndex = 0; pre.setAttribute('aria-label',row.dataset.folioName + '的内容预览'); pre.textContent = value ? value.slice(0,4000) + (value.length > 4000 ? '\n\n…仅预览前 4000 个字符' : '') : '文件内容为空'; art.appendChild(pre);
      }).catch(function (error) { if (error.name !== 'AbortError') fallback('内容读取失败，请打开文件页查看'); });
  }
  function decorate() {
    var table = document.querySelector('.folio-browser .uc-filelist,.folio-browser .filelist'); if (!table) return;
    var rows = all('tbody>tr', table).filter(function (row) { return row.dataset.id || row.dataset.name || row.classList.contains('fd-row'); });
    // 为原表头标注实际列语义，兼容已发布模板及操作列在左/右的布局。
    var headings = all('thead tr:first-child > th', table);
    var sample = rows.find(function (row) { return !row.classList.contains('fd-row') && row.children.length === headings.length; }) || rows.find(function (row) { return row.children.length === headings.length; });
    if (sample) {
      var columns = {'fl-num':'number', 'uc-col-check':'check', 'fl-name':'name', 'uc-col-name':'name', 'fl-size':'size', 'uc-col-size':'size', 'fl-type':'type', 'uc-col-state':'state', 'fl-time':'time', 'uc-col-time':'time', 'fl-ip':'ip', 'filelist-actions-cell':'actions', 'uc-col-act':'actions'};
      headings.forEach(function (heading, index) {
        Object.keys(columns).some(function (key) {
          if (!sample.children[index].classList.contains(key)) return false;
          heading.classList.add('folio-col-' + columns[key]); return true;
        });
      });
      table.setAttribute('data-folio-columns', '');
    }
    rows.forEach(function (row) {
      if (row.dataset.folioReady) return;
      var nameCell = row.querySelector('.uc-col-name,.fl-name'); if (!nameCell) return;
      var name = text('.uc-name', row) || nameCell.textContent.trim(), folder = row.classList.contains('fd-row');
      // 三种原列表使用不同状态字段；只读取保护状态，不读取或输出密码。
      var protectedFile = !folder && (row.dataset.lock === '1' || row.dataset.haspwd === '1' || !!row.querySelector('.filelist-lock,.uc-col-state .fa-lock'));
      var ext = folder ? '' : name.split('.').pop().toLowerCase();
      var kind = folder ? 'folder' : /^(jpg|jpeg|png|gif|webp|svg|avif|heic)$/.test(ext) ? 'image' : /^(zip|rar|7z|tar|gz)$/.test(ext) ? 'archive' : /^(mp4|mkv|mov|avi|webm)$/.test(ext) ? 'video' : /^(mp3|wav|ogg|flac|m4a)$/.test(ext) ? 'audio' : ext === 'pdf' ? 'pdf' : 'document';
      var icons = { folder:'fa-folder', image:'fa-file-image-o', archive:'fa-file-archive-o', video:'fa-file-video-o', audio:'fa-file-audio-o', pdf:'fa-file-pdf-o', document:'fa-file-text-o' };
      row.dataset.folioReady = '1'; row.dataset.folioName = name; row.dataset.folioKind = kind; row.dataset.folioExtension = ext; row.dataset.folioIcon = icons[kind];
      row.tabIndex = 0; row.setAttribute('aria-label', name + (protectedFile ? '，需要访问密码' : '') + (folder ? '，双击或按回车打开文件夹' : '，按回车查看详情'));
      // 公共列表的文件名可能是文本或链接；保留原节点，仅为手机截断建立容器。
      if (nameCell.classList.contains('fl-name')) {
        var title = document.createElement('span'); title.className = 'folio-file-title';
        Array.prototype.slice.call(nameCell.childNodes).forEach(function (node) { if (node.nodeType !== 1 || !node.classList.contains('fa')) title.appendChild(node); });
        nameCell.appendChild(title);
      }
      var visual = document.createElement('span'); visual.className = 'folio-file-visual'; visual.setAttribute('aria-hidden', 'true');
      var icon = document.createElement('i'); icon.className = 'fa ' + icons[kind]; visual.appendChild(icon);
      var badge = document.createElement('span'); badge.className = 'folio-file-extension'; badge.textContent = folder ? 'FOLDER' : ext.slice(0, 7).toUpperCase() || 'FILE'; visual.appendChild(badge);
      nameCell.insertBefore(visual, nameCell.firstChild);
      if (protectedFile) {
        var lock = document.createElement('span'); lock.className = 'folio-password-badge'; lock.title = '需要访问密码';
        var lockIcon = document.createElement('i'); lockIcon.className = 'fa fa-lock'; lockIcon.setAttribute('aria-hidden', 'true');
        lock.appendChild(lockIcon); lock.appendChild(document.createTextNode('需密码'));
        nameCell.insertBefore(lock, visual); row.classList.add('folio-password-ready');
      }
      var meta = document.createElement('span'); meta.className = 'folio-mobile-meta';
      var size = document.createElement('span'); size.textContent = text('.uc-col-size,.fl-size', row); meta.appendChild(size);
      all('.uc-col-state .uc-badge,.fl-type .file-type-badge', row).forEach(function (badge) {
        if (badge.querySelector('.fa-lock')) return;
        meta.appendChild(badge.cloneNode(true));
      });
      nameCell.appendChild(meta);
      var acts = row.querySelector('.uc-acts,.file-actions');
      if (acts) {
        var existing = all(':scope > a,:scope > button', acts), extra = existing.slice(2); row._folioActions = existing;
        existing.forEach(actionLabel);
        var details = document.createElement('details'); details.className = 'folio-more';
        var summary = document.createElement('summary'); summary.setAttribute('aria-label', name + '的更多操作'); summary.title = '更多操作'; summary.innerHTML = '<i class="fa fa-ellipsis-h" aria-hidden="true"></i>';
        var menu = document.createElement('div'); menu.className = 'folio-more-menu';
        extra.forEach(function (action) { menu.appendChild(action); });
        details.addEventListener('toggle', menuToggled);
        details.appendChild(summary); details.appendChild(menu); acts.appendChild(details);
        var info = document.createElement('button'); info.type = 'button'; info.className = 'folio-file-info'; info.dataset.folioInfo = '1'; info.title = '文件详情'; info.setAttribute('aria-label', name + '的详情'); info.innerHTML = '<i class="fa fa-info-circle" aria-hidden="true"></i>'; acts.appendChild(info);
        actionLabel(info);
      }
    });
    all('[data-folio-row-count]').forEach(function (el) { el.textContent = '本页 ' + rows.length + ' 项'; });
    var types = document.querySelector('[data-folio-types]'), section = document.querySelector('[data-folio-type-section]');
    if (types) { types.textContent = ''; all('.uc-filters a,.layout-filters a').forEach(function (a) { var clone = a.cloneNode(true); clone.className = 'folio-type-link' + (a.classList.contains('active') ? ' active' : ''); types.appendChild(clone); }); if (section) section.hidden = !types.children.length; }
    var folders = document.querySelector('[data-folio-folders]'), folderSection = document.querySelector('[data-folio-folder-section]');
    if (folders) { folders.textContent = ''; rows.filter(function (r) { return r.classList.contains('fd-row'); }).forEach(function (row) { var link = row.querySelector('.fd-link'); if (!link) return; var a = document.createElement('a'); a.href = link.href; a.className = 'folio-folder-link'; var i = document.createElement('i'); i.className = 'fa fa-folder-o'; i.setAttribute('aria-hidden','true'); a.appendChild(i); a.appendChild(document.createTextNode(row.dataset.folioName)); folders.appendChild(a); }); if (folderSection) folderSection.hidden = !folders.children.length; }
    view(body.classList.contains('folio-list') ? 'list' : storedView());
  }
  body.classList.add('folio-enhanced'); view(storedView()); decorate();
  var path = location.pathname.split('/').pop();
  body.classList.toggle('folio-upload-page', path === 'upload.php');
  var labels = { 'file.php':'文件查看', 'upload.php':'上传工作区', 'user.php':'我的网盘', 'buy.php':'购买套餐', 'api.php':'上传 API', 'sponsor.php':'赞助名单', 'violation.php':'违规公示', 'login.php':'账号登录', 'edit.php':'在线编辑', 'help.php':'帮助中心' };
  var label = labels[path] || '文件广场';
  all('[data-folio-location]').forEach(function (el) { el.textContent = label; });
  function onClick(event) {
    var target = event.target, viewButton = target.closest('[data-folio-view]');
    var menuAction = target.closest('.folio-more-menu .uc-act,.folio-more-menu .file-action,.folio-more-menu [data-folio-info]');
    var detailsTrigger = menuAction && menuAction.closest('.folio-more').querySelector('summary');
    if (menuAction) { var actionMenu = menuAction.closest('.folio-more'); if (actionMenu) actionMenu.open = false; }
    if (viewButton) { view(viewButton.dataset.folioView, true); return; }
    if (target.closest('[data-folio-close-details]')) { closeDetails(true); return; }
    if (target.closest('[data-folio-toggle-details]')) { if (body.classList.contains('folio-inspector-open')) closeDetails(true); else openDetails(target.closest('button')); return; }
    var row = target.closest('.folio-browser tbody tr');
    // 小屏上先弹详情会挡住文件夹的第二次点击；详情仍可用独立按钮打开。
    if (row && row.classList.contains('fd-row') && !target.closest('[data-folio-info]') && matchMedia('(max-width:1279px)').matches) return;
    if (row && row.dataset.folioReady && (target.closest('[data-folio-info]') || !target.closest('a,button,input,summary,details'))) showDetails(row, detailsTrigger || target.closest('button') || null);
    all('.folio-more[open]').forEach(function (details) { if (!details.contains(target)) details.open = false; });
  }
  function onDoubleClick(event) {
    if (event.defaultPrevented || event.target.closest('a,button,input,label,select,textarea,summary,details')) return;
    var row = event.target.closest('.folio-browser tbody tr.fd-row');
    if (!row || row.classList.contains('fd-dragging')) return;
    event.preventDefault();
    openFolder(row);
  }
  function onKeyDown(event) {
    if (event.key === 'Escape') {
      var openMenu = document.querySelector('.folio-more[open]');
      if (openMenu) { event.preventDefault(); openMenu.open = false; openMenu.querySelector('summary').focus(); return; }
    }
    if (event.key === 'Escape') { closeDetails(true); all('.folio-more[open]').forEach(function (d) { d.open = false; }); }
    if (event.key === 'Enter' && event.target.matches('.folio-browser tbody tr[data-folio-ready]')) {
      event.preventDefault();
      if (event.target.classList.contains('fd-row')) openFolder(event.target);
      else showDetails(event.target, event.target);
    }
    if (event.key === 'Tab' && body.classList.contains('folio-inspector-open') && matchMedia('(max-width:1279px)').matches) {
      var panel = document.querySelector('.folio-inspector'); if (!panel || !panel.contains(document.activeElement)) return;
      var focusable = all('a[href],button:not([disabled]),video[controls],audio[controls],pre[tabindex]', panel).filter(function (e) { return e.getClientRects().length; });
      var first = focusable[0], last = focusable[focusable.length - 1];
      if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
      else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
    }
  }
  document.addEventListener('click', onClick);
  document.addEventListener('dblclick', onDoubleClick);
  document.addEventListener('keydown', onKeyDown);
  function resized() { menuResized(); responsiveActions(); scheduleInspector(); }
  window.addEventListener('resize', resized);
  window.addEventListener('scroll', scheduleInspector, {passive:true});
  window.addEventListener('scroll', menuScrolled, true);
  function refreshed() {
    clearPreview();
    activeRow = null; returnFocus = null;
    var empty = document.querySelector('[data-folio-details-empty]'), content = document.querySelector('[data-folio-details-content]');
    if (empty) empty.hidden = false; if (content) content.hidden = true;
    if (personalFiles) closeDetails(false);
    decorate();
    scheduleInspector();
  }
  var table = document.querySelector('.folio-browser .uc-filelist,.folio-browser .filelist');
  if (table) body.classList.add('folio-has-files');
  if (table && personalFiles) closeDetails(false);
  else if (table && window.matchMedia('(min-width:1280px)').matches) openDetails(null);
  if (inspectorPanel) {
    scheduleInspector();
    if (window.ResizeObserver) { inspectorObserver = new ResizeObserver(scheduleInspector); all('.folio-topbar,.theme-announcement-bar').forEach(function (el) { inspectorObserver.observe(el); }); }
  }
  var observer = table && window.MutationObserver ? new MutationObserver(refreshed) : null;
  if (observer) observer.observe(table, { childList:true });
  if (window.jQuery) jQuery(document).on('pan:listrefresh.folio', refreshed);
  if (window.FolioPageLife) window.FolioPageLife.add(function () {
    clearPreview();
    if (inspectorFrame) cancelAnimationFrame(inspectorFrame);
    if (inspectorObserver) inspectorObserver.disconnect();
    if (titleDisclosure) titleDisclosure.removeEventListener('toggle', scheduleInspector);
    window.removeEventListener('scroll', scheduleInspector);
    if (inspectorPanel) { inspectorPanel.style.removeProperty('--folio-inspector-top'); inspectorPanel.style.removeProperty('--folio-inspector-max-height'); }
    document.removeEventListener('click', onClick); document.removeEventListener('dblclick', onDoubleClick); document.removeEventListener('keydown', onKeyDown);
    closeMenus(); window.removeEventListener('resize', resized); window.removeEventListener('scroll', menuScrolled, true);
    if (observer) observer.disconnect(); if (window.jQuery) jQuery(document).off('pan:listrefresh.folio', refreshed);
  });
})();
