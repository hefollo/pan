(function () {
  'use strict';
  function init() {
    document.querySelectorAll('.folio-upload-extra').forEach(function (entry, index) {
      var trigger = entry.querySelector('summary'), panel = entry.querySelector('.folio-upload-extra-content');
      if (!trigger || !panel || entry.classList.contains('is-enhanced')) return;
      var rules = entry.closest('.folio-transfer-support'), heading = rules && rules.querySelector('.folio-upload-rules>.panel-heading');
      if (heading) { heading.appendChild(entry); heading.parentElement.classList.add('has-support'); }
      var closeButton = panel.querySelector('.folio-support-close');
      trigger.id = trigger.id || 'folio-support-trigger-' + index;
      panel.id = panel.id || 'folio-support-panel-' + index;
      trigger.setAttribute('aria-controls', panel.id);
      trigger.setAttribute('aria-expanded', 'false');
      panel.setAttribute('role', 'region');
      panel.setAttribute('aria-labelledby', trigger.id);
      panel.classList.add('folio-support-popover');
      panel.hidden = true;
      document.body.appendChild(panel);
      entry.classList.add('is-enhanced');
      if (closeButton) closeButton.hidden = false;
      function close(restore) {
        entry.open = false;
        panel.hidden = true;
        trigger.setAttribute('aria-expanded', 'false');
        if (restore) trigger.focus({preventScroll: true});
      }
      function position() {
        if (!entry.open) return;
        if (window.innerWidth < 768) { close(false); return; }
        var anchor = trigger.getBoundingClientRect(), margin = 12;
        var announcement = document.querySelector('.theme-announcement-bar'), topbar = document.querySelector('.folio-topbar');
        var safeTop = Math.max(margin, topbar ? topbar.getBoundingClientRect().bottom + 8 : 0, announcement ? announcement.getBoundingClientRect().bottom + 8 : 0);
        if (anchor.bottom < safeTop || anchor.top > window.innerHeight) { close(false); return; }
        panel.style.width = Math.min(264, window.innerWidth - margin * 2) + 'px';
        panel.style.maxHeight = Math.max(100, window.innerHeight - safeTop - margin) + 'px';
        panel.style.overflowY = 'auto';
        var height = panel.offsetHeight, above = anchor.top - 8 - height;
        var top = above >= safeTop ? above : Math.min(anchor.bottom + 8, window.innerHeight - height - margin);
        panel.style.top = Math.max(safeTop, top) + 'px';
        panel.style.left = Math.max(margin, Math.min(anchor.right - panel.offsetWidth, window.innerWidth - panel.offsetWidth - margin)) + 'px';
      }
      entry.addEventListener('toggle', function () {
        trigger.setAttribute('aria-expanded', String(entry.open));
        panel.hidden = !entry.open;
        if (entry.open) { position(); if (entry.open && closeButton) closeButton.focus({preventScroll: true}); }
      });
      if (closeButton) closeButton.addEventListener('click', function () { close(true); });
      document.addEventListener('click', function (event) { if (entry.open && !entry.contains(event.target) && !panel.contains(event.target)) close(false); });
      document.addEventListener('focusin', function (event) { if (entry.open && !entry.contains(event.target) && !panel.contains(event.target)) close(false); });
      document.addEventListener('keydown', function (event) { if (entry.open && event.key === 'Escape') { event.preventDefault(); close(true); } });
      window.addEventListener('resize', position);
      window.addEventListener('scroll', position, {passive: true});
      window.addEventListener('blur', function () { if (entry.open) close(false); });
      panel.querySelectorAll('img').forEach(function (image) { image.addEventListener('load', position); });
    });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
  else init();
})();
