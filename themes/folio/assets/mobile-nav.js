(function () {
  'use strict';
  var menu = document.querySelector('[data-folio-mobile-more]');
  if (!menu) return;
  var sheet = menu.querySelector('.folio-mobile-sheet'), summary = menu.querySelector('summary');
  var media = window.matchMedia('(max-width:767px)'), previousOverflow = null;
  function buttons() {
    return Array.prototype.slice.call(sheet.querySelectorAll('a[href],button:not([disabled])')).filter(function (el) { return el.getClientRects().length; });
  }
  function unlock() {
    if (previousOverflow !== null) document.documentElement.style.overflow = previousOverflow;
    previousOverflow = null;
    sheet.removeAttribute('role'); sheet.removeAttribute('aria-modal');
  }
  function close(restore) {
    menu.open = false; unlock();
    if (restore && media.matches) summary.focus();
  }
  menu.addEventListener('toggle', function () {
    if (!menu.open || !media.matches) { if (menu.open) menu.open = false; unlock(); return; }
    var inspectorClose = document.querySelector('.folio-inspector-open [data-folio-close-details]');
    if (inspectorClose) inspectorClose.click();
    if (window.jQuery && jQuery.fn.collapse) jQuery('#folio-navigation.in').collapse('hide');
    if (previousOverflow === null) previousOverflow = document.documentElement.style.overflow;
    document.documentElement.style.overflow = 'hidden';
    sheet.setAttribute('role', 'dialog'); sheet.setAttribute('aria-modal', 'true');
    var first = buttons()[0]; if (first) first.focus(); else sheet.focus();
  });
  menu.addEventListener('click', function (event) {
    if (event.target.closest('[data-folio-mobile-close]')) { event.preventDefault(); close(true); }
    else if (event.target.closest('.folio-mobile-more-links a')) close(false);
  });
  document.addEventListener('keydown', function (event) {
    if (!menu.open || !media.matches) return;
    if (event.key === 'Escape') { event.preventDefault(); close(true); return; }
    if (event.key !== 'Tab') return;
    var items = buttons(), first = items[0], last = items[items.length - 1];
    if (!first) { event.preventDefault(); sheet.focus(); return; }
    if (event.shiftKey && (document.activeElement === first || !sheet.contains(document.activeElement))) { event.preventDefault(); last.focus(); }
    else if (!event.shiftKey && (document.activeElement === last || !sheet.contains(document.activeElement))) { event.preventDefault(); first.focus(); }
  });
  function resized() { if (!media.matches) close(false); }
  if (media.addEventListener) media.addEventListener('change', resized); else media.addListener(resized);
  window.addEventListener('pagehide', unlock);
})();
