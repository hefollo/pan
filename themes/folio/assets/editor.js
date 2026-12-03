(function () {
  'use strict';
  function init() {
  var root = document.querySelector('[data-folio-editor]'), editor = document.getElementById('file_content');
  if (!root || !editor || !document.body.classList.contains('theme-folio')) return;
  var config = document.getElementById('folio-editor-config'), panel = root.querySelector('.folio-editor-panel');
  var saveButton = document.getElementById('save_editor'), state = root.querySelector('[data-editor-state]');
  var status = root.querySelector('[data-editor-save-status]'), error = root.querySelector('[data-editor-error]');
  var savedContent = editor.value, busy = false, conversionPending = root.dataset.converted === '1';
  var maxBytes = config ? Number(config.dataset.maxBytes) : 0, lastSaved = '', frame = null, lineCount = 1;
  var findBar = root.querySelector('#folio-editor-search'), query = root.querySelector('#folio-editor-query');
  var matchLabel = root.querySelector('[data-editor-matches]'), matches = [], matchIndex = -1;
  var wrapButton = root.querySelector('[data-editor-wrap]'), fontSelect = root.querySelector('#folio-editor-font');
  var manualWrap = false, manualFont = false;
  function dirty() { return editor.value !== savedContent; }
  function bytes(value) { return new Blob([value]).size; }
  function formatBytes(value) { return value < 1024 ? value + ' B' : value < 1048576 ? (value / 1024).toFixed(1) + ' KB' : (value / 1048576).toFixed(2) + ' MB'; }
  function setState(kind, message) { state.dataset.editorState = kind; status.textContent = message; }
  function refreshSaveState() {
    var changed = dirty();
    root.querySelector('[data-editor-dirty]').hidden = !changed;
    saveButton.disabled = busy || !maxBytes || (!changed && !conversionPending);
    if (!busy) setState(changed ? 'dirty' : 'clean', changed ? '有未保存的更改' : lastSaved ? '已保存 · ' + lastSaved : '已载入，尚无修改');
  }
  function drawLines() {
    if (panel.classList.contains('is-wrapped')) return;
    var style = getComputedStyle(editor), height = parseFloat(style.lineHeight), padding = parseFloat(style.paddingTop);
    var first = Math.max(0, Math.floor((editor.scrollTop - padding) / height));
    var end = Math.min(lineCount, first + Math.ceil(editor.clientHeight / height) + 3), visible = [];
    for (var n = first + 1; n <= end; n++) visible.push(n);
    var lines = root.querySelector('[data-editor-lines]'); lines.textContent = visible.join('\n'); lines.style.top = (padding + first * height - editor.scrollTop) + 'px';
  }
  function cursor() {
    var before = editor.value.slice(0, editor.selectionStart), line = before.split('\n').length;
    var column = editor.selectionStart - before.lastIndexOf('\n');
    root.querySelector('[data-editor-position]').textContent = '行 ' + line + '，列 ' + column;
  }
  function refresh() {
    frame = null; lineCount = editor.value.split('\n').length;
    root.querySelector('[data-editor-line-count]').textContent = lineCount + ' 行';
    root.querySelector('[data-editor-bytes]').textContent = formatBytes(bytes(editor.value));
    refreshSaveState(); cursor(); drawLines();
  }
  function schedule() { if (frame === null) frame = requestAnimationFrame(refresh); }
  function setWrap(value) {
    panel.classList.toggle('is-wrapped', value); wrapButton.setAttribute('aria-pressed', String(value)); editor.wrap = value ? 'soft' : 'off'; drawLines();
  }
  function setFont(value) {
    root.style.setProperty('--editor-font-size', value + 'px'); root.style.setProperty('--editor-line-height', (value + 10) + 'px'); fontSelect.value = String(value); drawLines();
  }
  function resize() {
    var small = matchMedia('(max-width:767px)').matches;
    if (!manualFont) setFont(small ? 16 : 14);
    if (!manualWrap) setWrap(small);
    var topbar = document.querySelector('.folio-topbar'), top = topbar ? topbar.getBoundingClientRect().bottom : small ? 64 : 76;
    Array.prototype.forEach.call(document.querySelectorAll('[class*="notice"],[class*="marquee"],[class*="announce"]'), function (element) {
      var style = getComputedStyle(element), box = element.getBoundingClientRect();
      if ((style.position === 'sticky' || style.position === 'fixed') && box.height > 0 && box.top >= 0 && box.top <= top + 1) top = Math.max(top, box.bottom);
    });
    root.style.setProperty('--editor-sticky-top', Math.ceil(top + 8) + 'px'); drawLines();
  }
  function updateMatches() {
    matches = []; matchIndex = -1;
    var needle = query.value, text = editor.value, start = 0, index;
    if (needle) while ((index = text.indexOf(needle, start)) !== -1) { matches.push(index); start = index + needle.length; }
    matchLabel.textContent = !needle ? '' : matches.length ? matches.length + ' 处' : '无匹配';
    root.querySelector('[data-editor-next]').disabled = !matches.length; root.querySelector('[data-editor-previous]').disabled = !matches.length;
  }
  function chooseMatch(direction) {
    if (!matches.length) return;
    matchIndex = matchIndex < 0 ? direction < 0 ? matches.length - 1 : 0 : (matchIndex + direction + matches.length) % matches.length;
    var start = matches[matchIndex]; editor.focus(); editor.setSelectionRange(start, start + query.value.length);
    // 用同宽的原生文本框计算换行位置，不把文件内容解释为HTML。
    var mirror = document.createElement('textarea'), style = getComputedStyle(editor);
    ['fontFamily','fontSize','lineHeight','letterSpacing','padding','boxSizing','whiteSpace','overflowWrap','tabSize'].forEach(function (key) { mirror.style[key] = style[key]; });
    mirror.style.cssText += ';position:fixed;left:-100000px;top:0;height:0;min-height:0;border:0;overflow:hidden;visibility:hidden;width:' + editor.clientWidth + 'px';
    mirror.wrap = editor.wrap; mirror.value = editor.value.slice(0, start + query.value.length); mirror.setAttribute('aria-hidden', 'true'); mirror.tabIndex = -1;
    document.body.appendChild(mirror); editor.scrollTop = Math.max(0, mirror.scrollHeight - editor.clientHeight / 2); mirror.remove();
    matchLabel.textContent = (matchIndex + 1) + ' / ' + matches.length; cursor(); drawLines();
  }
  function showSearch(show) {
    findBar.hidden = !show; root.querySelector('[data-editor-find]').setAttribute('aria-expanded', String(show));
    if (show) { var selection = editor.value.slice(editor.selectionStart, editor.selectionEnd); if (selection && selection.length < 200 && selection.indexOf('\n') === -1) query.value = selection; updateMatches(); query.focus(); query.select(); }
    else editor.focus();
  }
  async function request(url, options, timeout) {
    var controller = new AbortController(), timer = setTimeout(function () { controller.abort(); }, timeout);
    try {
      var response = await fetch(url, Object.assign({credentials:'same-origin', signal:controller.signal}, options));
      if (!response.ok) throw new Error('请求未完成（HTTP ' + response.status + '），修改已保留。');
      try { return await response.json(); }
      catch (invalid) { throw new Error('服务返回了无效响应，修改已保留，请稍后重试。'); }
    } finally { clearTimeout(timer); }
  }
  function updateSidebar() {
    Array.prototype.forEach.call(document.querySelectorAll('[data-editor-meta-encoding]'), function (el) { el.textContent = document.getElementById('file_encoding_text').textContent; });
    Array.prototype.forEach.call(document.querySelectorAll('[data-editor-meta-size]'), function (el) { el.textContent = document.getElementById('file_size_text').textContent; });
  }
  async function save() {
    if (busy || !maxBytes || (!dirty() && !conversionPending)) return;
    var submitted = editor.value;
    if (bytes(submitted) > maxBytes) { error.textContent = '内容超过 ' + config.dataset.maxSize + ' 的编辑上限，请缩减后重试。'; error.hidden = false; setState('error', '内容过大，尚未保存'); return; }
    busy = true; saveButton.disabled = true; panel.setAttribute('aria-busy', 'true'); error.hidden = true; setState('saving', '正在保存…');
    try {
      var csrf = document.getElementById('csrf_token').value;
      try { var token = await request('ajax.php?act=csrf_token', {headers:{'X-Requested-With':'XMLHttpRequest'}}, 5000); if (token && token.csrf_token) csrf = token.csrf_token; } catch (ignored) {}
      document.getElementById('csrf_token').value = csrf;
      var data = await request('ajax.php?act=saveFileContent', {method:'POST', headers:{'X-Requested-With':'XMLHttpRequest'}, body:new URLSearchParams({id:document.getElementById('file_id').value, csrf_token:csrf, content:submitted})}, 20000);
      if (!data || data.code !== 0) throw new Error(data && typeof data.msg === 'string' ? data.msg : '保存未完成，修改仍保留在编辑区。');
      // 保存回包的hash是内容MD5，分享页需要原token，保留原查看地址。
      savedContent = submitted; conversionPending = false; lastSaved = new Date().toLocaleTimeString('zh-CN', {hour12:false});
      if (data.size) document.getElementById('file_size_text').textContent = data.size;
      document.getElementById('file_encoding_text').textContent = 'UTF-8'; var note = root.querySelector('[data-editor-conversion]'); if (note) note.hidden = true;
      updateSidebar();
    } catch (failure) {
      error.textContent = failure.name === 'AbortError' ? '保存请求超时，修改仍保留在编辑区，请确认网络后重试。' : failure instanceof TypeError ? '网络异常，修改仍保留在编辑区，请稍后重试。' : failure.message || '保存未完成，修改仍保留在编辑区。'; error.hidden = false;
    } finally {
      busy = false; panel.removeAttribute('aria-busy'); refresh();
      if (!error.hidden) setState('error', '保存未完成，请重试');
      else if (dirty()) setState('dirty', '上次提交已保存，仍有新的修改');
    }
  }
  editor.addEventListener('input', function () { error.hidden = true; schedule(); if (!findBar.hidden) updateMatches(); });
  editor.addEventListener('scroll', drawLines); editor.addEventListener('click', cursor); editor.addEventListener('keyup', cursor); editor.addEventListener('select', cursor);
  saveButton.addEventListener('click', save);
  wrapButton.addEventListener('click', function () { manualWrap = true; setWrap(!panel.classList.contains('is-wrapped')); });
  fontSelect.addEventListener('change', function () { manualFont = true; setFont(Number(fontSelect.value)); });
  root.querySelector('[data-editor-find]').addEventListener('click', function () { showSearch(findBar.hidden); });
  root.querySelector('[data-editor-search-close]').addEventListener('click', function () { showSearch(false); });
  query.addEventListener('input', updateMatches); root.querySelector('[data-editor-next]').addEventListener('click', function () { chooseMatch(1); }); root.querySelector('[data-editor-previous]').addEventListener('click', function () { chooseMatch(-1); });
  query.addEventListener('keydown', function (event) { if (event.key === 'Enter') { event.preventDefault(); chooseMatch(event.shiftKey ? -1 : 1); } });
  document.addEventListener('keydown', function (event) {
    if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's') { event.preventDefault(); save(); }
    if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'f' && document.activeElement === editor) { event.preventDefault(); showSearch(true); }
    if (event.key === 'Escape' && !findBar.hidden && root.contains(event.target)) { event.preventDefault(); showSearch(false); }
  });
  window.addEventListener('beforeunload', function (event) { if (dirty() || busy) { event.preventDefault(); event.returnValue = ''; } });
  window.addEventListener('resize', resize);
  var context = document.querySelector('[data-folio-page-context]'), list = context && context.querySelector('[data-folio-page-links]');
  if (list) {
    list.textContent = ''; var title = context.querySelector('.folio-side-label'); if (title) title.textContent = '编辑工作台';
    [document.getElementById('view_file_link'), root.querySelector('.folio-editor-back')].forEach(function (original) {
      var link = document.createElement('a'); link.className = 'folio-context-link'; link.href = original.href; link.textContent = original === document.getElementById('view_file_link') ? original.textContent.trim() : original.getAttribute('aria-label');
      if (original.target) { link.target = original.target; link.rel = 'noopener'; } list.appendChild(link);
    });
    var box = document.createElement('div'); box.className = 'folio-editor-sidebar-info';
    var dl = document.createElement('dl');
    [['格式',root.querySelector('.folio-editor-type').textContent.toUpperCase()],['编码',document.getElementById('file_encoding_text').textContent,'encoding'],['文件大小',document.getElementById('file_size_text').textContent,'size'],['编辑上限',config ? config.dataset.maxSize : '未提供']].forEach(function (entry) {
      var dt = document.createElement('dt'), dd = document.createElement('dd'); dt.textContent = entry[0]; dd.textContent = entry[1]; if (entry[2]) dd.setAttribute('data-editor-meta-' + entry[2], ''); dl.appendChild(dt); dl.appendChild(dd);
    });
    box.appendChild(dl); var shortcuts = document.createElement('div'); shortcuts.className = 'folio-editor-sidebar-shortcuts';
    ['Ctrl / ⌘ + S　保存文件','Ctrl / ⌘ + F　查找内容','Tab　移出编辑区'].forEach(function (label) { var p = document.createElement('p'); p.textContent = label; shortcuts.appendChild(p); });
    box.appendChild(shortcuts); list.appendChild(box); context.hidden = false;
  }
  resize(); refresh(); if (!maxBytes) { error.textContent = '编辑配置未加载，请刷新页面后重试。'; error.hidden = false; setState('error', '编辑配置未加载'); }
  }
  // 页脚的deferred配置节点晚于主题资源出现，待文档完整后再读取。
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init, {once:true}); else init();
})();
