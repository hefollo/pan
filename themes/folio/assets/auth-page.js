(function () {
  'use strict';
  var root = document.querySelector('.folio-auth');
  if (!root) return;
  root.querySelectorAll('.folio-auth-oauth #loginform>a').forEach(function (a) { if (!a.title || a.querySelector('.folio-auth-provider-label')) return; var label = document.createElement('span'); label.className = 'folio-auth-provider-label'; label.textContent = a.title; a.appendChild(label); });
  var title = root.querySelector('[data-auth-title]'), initialTitle = title && title.textContent, content = root.querySelector('.folio-auth-content');
  function sync() {
    var active = content && content.querySelector('.tab-pane.active'), key = active && active.id;
    root.classList.toggle('folio-auth-registering', key === 'tab-reg');
    if (title) { var text = key === 'tab-reg' ? title.dataset.registerTitle : key === 'tab-forget' ? title.dataset.resetTitle : initialTitle; if (title.textContent !== text) title.textContent = text; }
    root.querySelectorAll('.login-tabs a').forEach(function (a) { var selected = a.hash === '#' + key; a.setAttribute('aria-selected', selected ? 'true' : 'false'); });
  }
  root.addEventListener('click', function (event) {
    var toggle = event.target.closest('[data-auth-password]'); if (!toggle) return;
    var input = document.getElementById(toggle.dataset.authPassword); if (!input || !root.contains(input)) return;
    var reveal = input.type === 'password'; input.type = reveal ? 'text' : 'password'; toggle.setAttribute('aria-pressed', reveal ? 'true' : 'false'); toggle.setAttribute('aria-label', reveal ? toggle.dataset.hide : toggle.dataset.show); toggle.querySelector('i').className = 'fa ' + (reveal ? 'fa-eye-slash' : 'fa-eye');
  });
  if (content) new MutationObserver(sync).observe(content,{subtree:true,attributes:true,attributeFilter:['class']});
  if (window.jQuery) jQuery(root).on('shown.bs.tab',sync);
  sync();
})();
