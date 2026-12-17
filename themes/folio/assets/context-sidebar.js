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
  if (path === 'help.php') {
    var headings = Array.prototype.slice.call(document.querySelectorAll('.pan-help-article h2'));
    var outline = context.querySelector('[data-folio-page-links]');
    if (!headings.length || !outline) return;
    context.classList.add('is-help-outline');
    var links = headings.map(function (heading, index) {
      if (!heading.id) heading.id = 'help-section-' + (index + 1);
      heading.tabIndex = -1;
      var entry = document.createElement('a');
      entry.className = 'folio-context-link';
      entry.href = '#' + heading.id;
      entry.textContent = heading.textContent.trim();
      entry.addEventListener('click', function (event) {
        if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        if (window.jQuery && jQuery.fn.collapse) jQuery('#folio-navigation.in').collapse('hide');
        heading.focus({preventScroll:true});
        heading.scrollIntoView({block:'start', behavior:'instant'});
        // 最后几个标题可能会落在同一页底位置。用户滚动前保留其明确选择。
        selectedAt = window.scrollY;
        select(index);
      });
      outline.appendChild(entry);
      return entry;
    });
    context.hidden = false;
    var frame = 0, current = -1, selectedAt = null;
    function select(index) {
      if (current === index) return;
      if (current >= 0) links[current].removeAttribute('aria-current');
      links[index].setAttribute('aria-current', 'location');
      current = index;
    }
    function update() {
      frame = 0;
      if (selectedAt === window.scrollY) return;
      selectedAt = null;
      var offset = (parseFloat(getComputedStyle(document.documentElement).scrollPaddingTop) || 0) + 2;
      var index = 0;
      for (var i = 1; i < headings.length; i++) {
        if (headings[i].getBoundingClientRect().top > offset) break;
        index = i;
      }
      if (window.scrollY > 0 && window.innerHeight + window.scrollY >= document.documentElement.scrollHeight - 2) index = headings.length - 1;
      select(index);
    }
    function schedule() { if (!frame) frame = requestAnimationFrame(update); }
    update();
    window.addEventListener('scroll', schedule, {passive:true});
    window.addEventListener('resize', schedule);
    if (window.FolioPageLife) window.FolioPageLife.add(function () {
      window.removeEventListener('scroll', schedule);
      window.removeEventListener('resize', schedule);
      cancelAnimationFrame(frame);
    });
    return;
  }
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
