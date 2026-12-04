(function () {
  'use strict';
  var stage = document.querySelector('.folio-file-stage');
  if (!stage || !document.body.classList.contains('theme-folio')) return;
  document.body.classList.add('folio-file-page');
  var tools = document.querySelector('.folio-file-tools'), header = document.querySelector('.folio-file-header');
  var primaryActions = header && header.querySelector('.folio-file-primary-actions'), topActions = document.querySelector('.folio-topbar-actions');
  // 只让操作常驻顶栏，文件标题随正文滚动，避免整张标题卡片盖住预览和页签。
  if (primaryActions && topActions && primaryActions.querySelector('a,button')) topActions.insertBefore(primaryActions, topActions.firstChild);
  var main = stage.parentElement, row = main && main.closest('.row');
  // 新旧发布布局都保留原节点：预览/工具并排，常显提示与红包单独通栏。
  if (row && main.parentElement === row) {
    var workspace = row.parentElement, side = workspace.querySelector('.folio-file-side');
    if (!side) side = Array.prototype.find.call(row.children, function (el) { return el !== main && /col-sm-/.test(el.className) && el.querySelector('.folio-file-notes,.folio-file-reward,.panel'); });
    row.classList.add('folio-file-layout'); main.classList.add('folio-file-main'); workspace.classList.add('folio-file-workspace');
    if (header && header.parentElement === main) workspace.insertBefore(header, row);
    if (tools) {
      var oldParent = tools.parentElement; row.appendChild(tools);
      if (oldParent !== main && oldParent !== side && oldParent !== row && !oldParent.children.length) oldParent.remove();
    }
    row.classList.toggle('folio-file-no-tools', !tools);
    if (side) {
      side.classList.add('folio-file-side', 'folio-file-support'); workspace.appendChild(side);
      // 兼容站长旧版奖励模板：只识别二维码面板，不把任意侧栏卡片折叠。
      Array.prototype.forEach.call(side.querySelectorAll('.panel.hidden-xs'), function (panel) {
        if (panel.querySelector('.panel-title .fa-qrcode')) panel.classList.remove('hidden-xs');
      });
      side.classList.toggle('folio-file-one-support', side.children.length === 1);
      side.hidden = !side.children.length;
      // 手机保持预览→常显提示/红包→工具的实际DOM顺序。
      var narrow = matchMedia('(max-width:767px)');
      function arrangeSupport() { (narrow.matches ? row : workspace).insertBefore(side, narrow.matches ? tools : null); }
      if (narrow.addEventListener) narrow.addEventListener('change', arrangeSupport); else narrow.addListener(arrangeSupport);
      arrangeSupport();
    }
    function measureChrome() {
      var topbar = document.querySelector('.folio-topbar'), notice = document.querySelector('.theme-announcement-bar');
      var top = (topbar ? topbar.getBoundingClientRect().height : 0) + (notice ? notice.getBoundingClientRect().height : 0);
      workspace.style.setProperty('--folio-view-top', top + 'px');
    }
    if (window.ResizeObserver) { var chromeObserver = new ResizeObserver(measureChrome); [document.querySelector('.folio-topbar'), document.querySelector('.theme-announcement-bar')].forEach(function (el) { if (el) chromeObserver.observe(el); }); }
    else window.addEventListener('resize', measureChrome);
    // 公告可能由页末脚本稍后插入，不能只测首次渲染时的高度。
    if (window.MutationObserver) {
      var chromeMountObserver = new MutationObserver(function () {
        var notice = document.querySelector('.theme-announcement-bar'); if (notice && chromeObserver) chromeObserver.observe(notice); measureChrome();
      });
      chromeMountObserver.observe(document.body, {childList:true});
    }
    measureChrome();
  }
  var expand = stage.querySelector('[data-folio-preview-expand]');
  var previewDialog = document.createElement('dialog');
  if (expand && typeof previewDialog.showModal === 'function') {
    previewDialog.className = 'folio-file-preview-dialog'; previewDialog.setAttribute('aria-labelledby', 'folio-preview-title');
    document.body.appendChild(previewDialog);
    var previewHome = null, previousOverflow = '', previewScroll = {x:0, y:0};
    function restorePreviewScroll() {
      var root = document.documentElement, behavior = root.style.scrollBehavior;
      root.style.scrollBehavior = 'auto'; window.scrollTo(previewScroll.x, previewScroll.y); root.style.scrollBehavior = behavior;
    }
    function expandedState(open) {
      expand.setAttribute('aria-pressed', String(open)); expand.querySelector('i').className = 'fa ' + (open ? 'fa-compress' : 'fa-expand');
      expand.querySelector('span').textContent = open ? '退出放大' : '放大预览';
    }
    expand.hidden = false;
    expand.addEventListener('click', function () {
      if (previewDialog.open) { previewDialog.close(); return; }
      previewScroll = {x:window.pageXOffset, y:window.pageYOffset};
      previewHome = document.createComment('folio-preview-position'); stage.parentElement.insertBefore(previewHome, stage);
      previewDialog.appendChild(stage);
      try { previewDialog.showModal(); }
      catch (error) {
        previewHome.parentNode.replaceChild(stage, previewHome); previewHome = null; restorePreviewScroll();
        var status = stage.querySelector('[data-folio-preview-status]'); if (status) status.textContent = '暂时无法放大预览，可在新窗口打开或下载查看。'; return;
      }
      previousOverflow = document.body.style.overflow; document.body.style.overflow = 'hidden'; expandedState(true); expand.focus();
    });
    previewDialog.addEventListener('close', function () {
      if (previewHome && previewHome.parentNode) previewHome.parentNode.replaceChild(stage, previewHome);
      previewHome = null; document.body.style.overflow = previousOverflow; expandedState(false); expand.focus({preventScroll:true}); restorePreviewScroll();
    });
  }
  var tabs = tools && tools.querySelector('.folio-file-tabs');
  var reward = document.querySelector('.folio-file-reward'), panels = tools && tools.querySelector('.folio-file-tab-content');
  // 后台启用且实际输出奖励时，才添加入口；移动原卡片，不复制二维码或配置。
  if (tabs && panels && reward && window.jQuery && jQuery.fn.tab && !document.getElementById('folio-reward-tab')) {
    var rewardItem = document.createElement('li'), rewardTab = document.createElement('a'), rewardIcon = document.createElement('i');
    rewardTab.id = 'folio-reward-tab'; rewardTab.href = '#folio-reward-panel'; rewardTab.setAttribute('data-toggle', 'tab');
    rewardTab.setAttribute('role', 'tab'); rewardTab.setAttribute('aria-controls', 'folio-reward-panel'); rewardTab.setAttribute('aria-selected', 'false');
    rewardTab.setAttribute('aria-label', '扫码领红包'); rewardTab.title = '扫码领红包';
    rewardIcon.className = 'fa fa-qrcode'; rewardIcon.setAttribute('aria-hidden', 'true');
    var rewardLabel = document.createElement('span'), rewardShortLabel = document.createElement('span');
    rewardLabel.className = 'folio-reward-label-full'; rewardLabel.textContent = '扫码领红包';
    rewardShortLabel.className = 'folio-reward-label-short'; rewardShortLabel.textContent = '领红包';
    rewardTab.appendChild(rewardIcon); rewardTab.appendChild(rewardLabel); rewardTab.appendChild(rewardShortLabel); rewardItem.appendChild(rewardTab); tabs.appendChild(rewardItem);
    var rewardPanel = document.createElement('section'); rewardPanel.id = 'folio-reward-panel'; rewardPanel.className = 'tab-pane folio-file-reward-pane';
    rewardPanel.setAttribute('role', 'tabpanel'); rewardPanel.setAttribute('aria-labelledby', rewardTab.id); rewardPanel.appendChild(reward); panels.appendChild(rewardPanel);
    if (side) { side.classList.toggle('folio-file-one-support', side.children.length === 1); side.hidden = !side.children.length; }
  }
  if (tabs) tabs.style.setProperty('--folio-file-tab-count', tabs.children.length);
  var shareButton = document.querySelector('.folio-file-share-button'), shareField = document.getElementById('folio-share-link');
  // 顶部复制不依赖当前页签是否显示，仍使用原Clipboard与成功反馈。
  if (shareButton && shareField) { shareButton.setAttribute('data-clipboard-text', shareField.value); shareButton.removeAttribute('data-clipboard-target'); }
  var context = document.querySelector('[data-folio-page-context]'), contextLinks = context && context.querySelector('[data-folio-page-links]');
  function markSection(href) {
    if (!contextLinks) return;
    Array.prototype.forEach.call(contextLinks.querySelectorAll('a'), function (link) {
      link.classList.toggle('active', link.getAttribute('href') === href);
      if (link.getAttribute('href') === href) link.setAttribute('aria-current', 'location'); else link.removeAttribute('aria-current');
    });
  }
  if (contextLinks) {
    contextLinks.textContent = '';
    var caption = context.querySelector('.folio-side-label'); if (caption) caption.textContent = '本文件';
    var sections = [{target:stage, label:stage.querySelector('h2').textContent.trim(), icon:'fa-eye'}];
    if (tabs) Array.prototype.forEach.call(tabs.querySelectorAll('a[href]'), function (tab) {
      var target = document.querySelector(tab.getAttribute('href')); if (target) sections.push({target:target, label:tab.getAttribute('aria-label') || tab.textContent.trim(), icon:'fa-angle-right', tab:tab});
    });
    sections.forEach(function (section, index) {
      if (!section.target.id) section.target.id = 'folio-file-section-' + index;
      var link = document.createElement('a'), icon = document.createElement('i');
      link.href = '#' + section.target.id; link.className = 'folio-context-link'; icon.className = 'fa ' + section.icon; icon.setAttribute('aria-hidden', 'true');
      link.appendChild(icon); link.appendChild(document.createTextNode(section.label));
      link.addEventListener('click', function (event) {
        event.preventDefault(); if (section.tab && window.jQuery) jQuery(section.tab).tab('show');
        if (window.jQuery && jQuery.fn.collapse && matchMedia('(max-width:1023px)').matches) jQuery('#folio-navigation.in').collapse('hide');
        section.target.scrollIntoView({block:'start'}); section.target.setAttribute('tabindex', '-1'); section.target.focus({preventScroll:true}); markSection(link.getAttribute('href'));
      });
      contextLinks.appendChild(link);
    });
    var summary = context.querySelector('[data-folio-context-summary-text]');
    if (summary && header) { summary.textContent = header.querySelector('h1').textContent; var summaryBox = context.querySelector('[data-folio-context-summary]'); if (summaryBox) summaryBox.hidden = false; }
    context.hidden = !sections.length; markSection('#' + stage.id);
  }
  if (tabs && window.jQuery) {
    jQuery(tabs).on('shown.bs.tab.folioFile', 'a', function () {
      Array.prototype.forEach.call(tabs.querySelectorAll('[role=tab]'), function (tab) { tab.setAttribute('aria-selected', String(tab.parentElement.classList.contains('active'))); });
      markSection(this.getAttribute('href'));
    });
    tabs.addEventListener('keydown', function (event) {
      if (!/^(ArrowLeft|ArrowRight|Home|End)$/.test(event.key) || event.target.getAttribute('role') !== 'tab') return;
      var links = Array.prototype.slice.call(tabs.querySelectorAll('[role=tab]')), index = links.indexOf(event.target);
      index = event.key === 'Home' ? 0 : event.key === 'End' ? links.length - 1 : (index + (event.key === 'ArrowLeft' ? -1 : 1) + links.length) % links.length;
      event.preventDefault(); links[index].focus(); jQuery(links[index]).tab('show');
    });
  }
})();
