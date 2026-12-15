(function () {
  'use strict';
  if (!window.jQuery || window.FolioTableMenus) return;
  window.FolioTableMenus = true;
  var $ = window.jQuery, opened = null, frame = 0;
  // 翻页与改变每页条数都会重新创建跳页控件，保留插件绑定的输入框和按钮。
  function labelPagination(table) {
    var group = table.querySelector('.fixed-table-pagination .page-jump-to');
    if (!group) return;
    var input = group.querySelector('input'), button = group.querySelector('button');
    var pages = group.parentElement.querySelector('ul.pagination');
    if (input) input.setAttribute('aria-label', '跳转到第几页');
    if (button && button.textContent.trim() === 'GO') button.textContent = '跳转';
    if (!pages) return;
    pages.querySelectorAll('li>a').forEach(function (link) {
      var item = link.parentElement;
      if (item.classList.contains('page-pre')) link.setAttribute('aria-label', '上一页');
      else if (item.classList.contains('page-next')) link.setAttribute('aria-label', '下一页');
      else if (/^\d+$/.test(link.textContent.trim())) link.setAttribute('aria-label', '第 ' + link.textContent.trim() + ' 页');
      if (item.classList.contains('active')) {
        link.setAttribute('aria-current', 'page');
        if (input && Number(input.max) > 3) link.dataset.folioPages = input.max;
      }
    });
  }
  $(document).on('post-body.bs.table.folioTableMenus page-change.bs.table.folioTableMenus', 'body.admin-theme-folio .bootstrap-table table', function (event) {
    var list = this, table = list.closest('.bootstrap-table');
    requestAnimationFrame(function () {
      if (!table || !table.isConnected) return;
      labelPagination(table);
      // 长列表翻页后从首行继续浏览。全屏模式的滚动容器是表格外框。
      if (event.type !== 'page-change') return;
      if (table.classList.contains('fullscreen')) table.scrollTop = 0;
      else if (table.getBoundingClientRect().top < 0) table.scrollIntoView({block:'start', inline:'nearest'});
      if (document.activeElement === document.body || document.activeElement.closest('.fixed-table-pagination')) {
        if (!list.hasAttribute('tabindex')) list.tabIndex = -1;
        list.focus({preventScroll:true});
      }
    });
  });
  document.querySelectorAll('body.admin-theme-folio .bootstrap-table').forEach(labelPagination);
  function clear() {
    if (!opened) return;
    opened.menu.classList.remove('folio-table-column-menu');
    if (opened.style == null) opened.menu.removeAttribute('style'); else opened.menu.setAttribute('style', opened.style);
    opened.menu.removeAttribute('data-folio-menu-side'); opened = null;
  }
  function position() {
    if (!opened) return;
    if (!opened.group.isConnected || !opened.group.classList.contains('open')) { clear(); return; }
    var menu = opened.menu, trigger = opened.trigger, rect = trigger.getBoundingClientRect();
    var fullscreen = !!trigger.closest('.bootstrap-table.fullscreen');
    var toolbar = (trigger.closest('.folio-files-library') || trigger.closest('.fixed-table-toolbar')).getBoundingClientRect();
    var header = document.querySelector('.folio-admin-topbar'), rail = document.querySelector('.folio-admin-rail');
    var top = fullscreen ? 8 : (header ? header.getBoundingClientRect().bottom : 0) + 8;
    var bottom = window.innerHeight - 8;
    if (!fullscreen && window.innerWidth < 768 && rail) bottom = Math.min(bottom, rail.getBoundingClientRect().top - 8);
    var saveBar = document.querySelector('.folio-settings-savebar:not([hidden])');
    if (!fullscreen && saveBar && saveBar.getClientRects().length) bottom = Math.min(bottom, saveBar.getBoundingClientRect().top - 8);
    if (rect.bottom <= top || rect.top >= bottom) { $(trigger).dropdown('toggle'); return; }
    var leftBound = Math.max(8, toolbar.left), rightBound = Math.min(window.innerWidth - 8, toolbar.right);
    var width = Math.min(260, rightBound - leftBound);
    menu.style.width = width + 'px';
    menu.style.left = Math.max(leftBound, Math.min(rect.right - width, rightBound - width)) + 'px';
    var below = bottom - rect.bottom - 6, above = rect.top - top - 6;
    var up = below < Math.min(180, menu.scrollHeight) && above > below;
    menu.style.maxHeight = Math.max(44, Math.min(320, up ? above : below)) + 'px';
    var height = menu.getBoundingClientRect().height;
    menu.style.top = Math.max(top, Math.min(up ? rect.top - height - 6 : rect.bottom + 6, bottom - height)) + 'px';
    menu.setAttribute('data-folio-menu-side', up ? 'up' : 'down');
  }
  function schedule(event) {
    if (!opened || (event && event.target instanceof Node && opened.menu.contains(event.target))) return;
    if (!frame) frame = requestAnimationFrame(function () { frame = 0; position(); });
  }
  // 仅重新定位原菜单；复选框、字段开关、Bootstrap键盘/关闭处理继续使用原节点。
  $(document).on('shown.bs.dropdown.folioTableMenus', '.bootstrap-table .keep-open', function () {
    if (!document.body.classList.contains('admin-theme-folio')) return;
    clear(); var menu = this.querySelector('.dropdown-menu'), trigger = this.querySelector('[data-toggle="dropdown"]');
    if (!menu || !trigger) return;
    opened = {group: this, menu: menu, trigger: trigger, style: menu.getAttribute('style')};
    menu.classList.add('folio-table-column-menu'); position();
  });
  $(document).on('hidden.bs.dropdown.folioTableMenus', '.bootstrap-table .keep-open', function () { if (opened && opened.group === this) clear(); });
  window.addEventListener('resize', schedule);
  document.addEventListener('scroll', schedule, true);
  document.addEventListener('keydown', function (event) {
    if (!opened || event.key !== 'Escape') return;
    event.preventDefault(); var trigger = opened.trigger;
    $(trigger).dropdown('toggle'); trigger.focus();
  });
  new MutationObserver(function () { if (opened && !opened.group.isConnected) clear(); }).observe(document.body, {childList: true});
}());
