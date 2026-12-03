(function () {
  'use strict';
  if (window.__folioAdminDensityLoaded) return;
  window.__folioAdminDensityLoaded = true;
  function scan() {
    var preview = document.getElementById('panPreviewBar');
    if (!preview) return;
    var host = document.querySelector('.folio-files-page-heading,.folio-folder-intro,.folio-replace-intro,.folio-mail-intro,.folio-orders-heading,.folio-overview-intro,.folio-users-page-heading,.folio-settings-intro') || document.querySelector('.container .panel-heading,.container-fluid .panel-heading,.admin-page .panel-heading');
    if (!host) return;
    host.classList.add('folio-density-preview-host');
    if (preview.parentElement !== host) host.appendChild(preview);
  }
  function start() { scan(); new MutationObserver(scan).observe(document.body, {childList:true}); }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start, {once:true}); else start();
})();
