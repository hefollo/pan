(function () {
  'use strict';
  var section = document.querySelector('[data-folio-account-section]');
  var tabs = document.querySelector('.usercenter .uc-tabs');
  if (!section || !tabs) return;
  var links = Array.prototype.slice.call(tabs.querySelectorAll('a.uc-tab[href]'));
  if (!links.length) return;
  var target = section.querySelector('[data-folio-account-links]');
  links.forEach(function (source) {
    var link = source.cloneNode(true);
    link.removeAttribute('id');
    link.className = 'folio-account-link' + (source.classList.contains('active') ? ' is-active' : '');
    if (source.classList.contains('active')) link.setAttribute('aria-current', 'page');
    target.appendChild(link);
  });
  section.hidden = false;
  document.body.classList.add('folio-account-navigation-ready');
})();
