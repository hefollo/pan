(function () {
  'use strict';
  var menu = document.querySelector('[data-folio-account-menu]');
  if (!menu) return;
  var summary = menu.querySelector('summary');
  function close(restore) { menu.open = false; if (restore) summary.focus(); }
  document.addEventListener('click', function (event) { if (menu.open && !menu.contains(event.target)) close(false); });
  document.addEventListener('keydown', function (event) { if (menu.open && event.key === 'Escape') { event.preventDefault(); close(true); } });
  document.addEventListener('focusin', function (event) { if (menu.open && !menu.contains(event.target)) close(false); });
  menu.addEventListener('click', function (event) { if (event.target.closest('a') && !event.defaultPrevented) close(false); });
  menu.addEventListener('toggle', function () {
    summary.setAttribute('aria-expanded', menu.open ? 'true' : 'false');
    if (!menu.open) return;
    var more = document.querySelector('[data-folio-mobile-more]');
    if (more && more.open) more.open = false;
  });
  var more = document.querySelector('[data-folio-mobile-more]');
  if (more) more.addEventListener('toggle', function () { if (more.open) close(false); });
  summary.setAttribute('aria-expanded', menu.open ? 'true' : 'false');
})();
