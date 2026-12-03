(function () {
  'use strict';
  var site = document.querySelector('[data-folio-site-section]');
  var context = document.querySelector('[data-folio-page-context]');
  if (!site || !context) return;
  if (document.querySelector('.usercenter')) {
    if (!document.querySelector('.usercenter .uc-tabs a.uc-tab[href]')) site.hidden = !site.querySelector('a[href]');
    return;
  }
  var path = location.pathname.split('/').pop() || 'index.php';
  if (['index.php', 'upload.php', 'buy.php', 'sponsor.php', 'violation.php'].indexOf(path) === -1) return;
  site.hidden = !site.querySelector('a[href]');
  if (path === 'buy.php') return; // 套餐分类由购买工作区同步，保留原站点入口。
  if (new URLSearchParams(location.search).get('m') === 'mine') {
    document.body.classList.add('folio-my-files');
    Array.prototype.forEach.call(site.querySelectorAll('a[href]'), function (a) {
      var active = new URL(a.href, location.href).searchParams.get('m') === 'mine';
      a.classList.toggle('active', active);
      if (active) a.setAttribute('aria-current', 'page'); else a.removeAttribute('aria-current');
    });
  }
  var list = context.querySelector('[data-folio-page-links]'), created = 0;
  function link(selector, label, icon, focusSelector) {
    var target = document.querySelector(selector);
    if (!target || !label) return;
    if (!target.id) target.id = 'folio-context-target-' + (++created);
    var anchor = document.createElement('a'), glyph = document.createElement('i');
    anchor.className = 'folio-context-link'; anchor.href = '#' + target.id;
    glyph.className = 'fa ' + icon; glyph.setAttribute('aria-hidden', 'true');
    anchor.appendChild(glyph); anchor.appendChild(document.createTextNode(label));
    anchor.addEventListener('click', function (event) {
      event.preventDefault();
      var currentTarget = document.querySelector(selector);
      if (!currentTarget) return;
      var focus = focusSelector ? document.querySelector(focusSelector) : currentTarget;
      if (window.jQuery && jQuery.fn.collapse && matchMedia('(max-width:1023px)').matches) jQuery('#folio-navigation.in').collapse('hide');
      currentTarget.scrollIntoView({block:'start', behavior:'auto'});
      if (focus) { if (!focus.matches('input,button,select,textarea,a,[tabindex]')) focus.setAttribute('tabindex', '-1'); focus.focus({preventScroll:true}); }
    });
    list.appendChild(anchor);
  }
  var labels = context.dataset, summarySelector = '';
  if (path === 'index.php') {
    context.classList.add('is-public-list');
    var types = document.querySelector('[data-folio-type-section]');
    if (types) context.parentNode.insertBefore(types, context);
    link('.folio-library .folio-browser', labels.browser, 'fa-folder-open-o');
    link('#folio-public-search', labels.search, 'fa-search', '#folio-public-search');
    summarySelector = '.folio-library .filelist-summary';
  } else if (path === 'upload.php') {
    link('#fileInput', labels.upload, 'fa-cloud-upload');
    link('.folio-upload-settings', labels.options, 'fa-sliders');
    link('.folio-transfer-feedback', labels.tasks, 'fa-list-ul');
    link('#app .panel-primary', labels.tips, 'fa-info-circle');
    var steps = document.querySelectorAll('.folio-transfer-steps>span'), box = context.querySelector('[data-folio-context-step-list]');
    Array.prototype.forEach.call(steps, function (source) { var row = document.createElement('p'); row.textContent = source.textContent.trim(); box.appendChild(row); });
    context.querySelector('[data-folio-context-steps]').hidden = !steps.length;
  } else if (path === 'sponsor.php') {
    if (document.querySelector('.sponsor-pay-list img')) link('.sponsor-pay-list', labels.pay, 'fa-qrcode');
    link('.container .well .filelist', labels.sponsors, 'fa-heart-o');
    summarySelector = '.container .well .filelist-summary';
  } else {
    link('.container .well .filelist', labels.violations, 'fa-gavel');
    summarySelector = '.container .well .filelist-summary';
  }
  function refreshSummary() {
    var original = summarySelector ? document.querySelector(summarySelector) : null;
    var text = original ? original.textContent.replace(/\s+/g, ' ').trim() : '';
    context.querySelector('[data-folio-context-summary-text]').textContent = text;
    context.querySelector('[data-folio-context-summary]').hidden = !text;
  }
  refreshSummary(); context.hidden = !list.children.length;
  if (window.jQuery && summarySelector) jQuery(document).on('pan:listrefresh.folioContextSidebar', refreshSummary);
  if (window.FolioPageLife) window.FolioPageLife.add(function () { if (window.jQuery) jQuery(document).off('.folioContextSidebar'); });
})();
