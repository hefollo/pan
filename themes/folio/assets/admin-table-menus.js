(function () {
  'use strict';
  if (!window.jQuery || window.FolioTableMenus) return;
  window.FolioTableMenus = true;
  var $ = window.jQuery, opened = null, frame = 0;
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
