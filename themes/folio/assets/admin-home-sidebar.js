(function () {
  'use strict';
  if (window.__folioAdminHomeSidebarLoaded) return;
  window.__folioAdminHomeSidebarLoaded = true;
  var current = null, entries = [], frame = 0, selected = null;
  function update() {
    frame = 0;
    if (!current || !current.isConnected || !entries.length) return;
    var bar = document.querySelector('.folio-admin-topbar'), offset = (bar ? bar.getBoundingClientRect().bottom : 0) + 16, active = entries[0];
    var bestTop = -Infinity;
    entries.forEach(function (entry) { var top = entry.target.getBoundingClientRect().top; if (top <= offset && (top > bestTop || (Math.abs(top - bestTop) < 1 && entry.link === selected))) { active = entry; bestTop = top; } });
    if (window.scrollY > 0 && window.scrollY + window.innerHeight >= document.documentElement.scrollHeight - 1) {
      active = entries[entries.length - 1];
      entries.forEach(function (entry) { var rect = entry.target.getBoundingClientRect(); if (entry.link === selected && rect.top < window.innerHeight && rect.bottom > offset) active = entry; });
    }
    entries.forEach(function (entry) { if (entry === active) entry.link.setAttribute('aria-current', 'location'); else entry.link.removeAttribute('aria-current'); });
  }
  function schedule() { if (!frame) frame = requestAnimationFrame(update); }
  function scan() {
    var quick = document.querySelector('[data-folio-home-sidebar-links]'), sections = document.querySelector('[data-folio-home-section-links]');
    if (!quick || !sections) return;
    var root = document.querySelector('.folio-overview');
    if (root === current) return;
    window.removeEventListener('scroll', schedule); window.removeEventListener('resize', schedule);
    if (frame) cancelAnimationFrame(frame); frame = 0; entries = []; selected = null; current = root;
    quick.textContent = ''; sections.textContent = '';
    quick.hidden = true; sections.hidden = true;
    var customize = document.querySelector('.folio-shortcuts-sidebar-edit');
    if (customize) customize.hidden = !root || !root.querySelector('.folio-overview-shortcuts');
    document.querySelector('[data-folio-home-shortcuts-title]').hidden = true;
    document.querySelector('[data-folio-home-sections-title]').hidden = true;
    if (!root) return;
    function item(parent, text, href, icon) {
      var li = document.createElement('li'), anchor = document.createElement('a'), glyph = document.createElement('i');
      anchor.href = href; glyph.className = 'fa ' + icon; glyph.setAttribute('aria-hidden', 'true');
      anchor.appendChild(glyph); anchor.appendChild(document.createTextNode(text)); li.appendChild(anchor); parent.appendChild(li); return anchor;
    }
    Array.prototype.forEach.call(root.querySelectorAll('.folio-overview-shortcuts nav a[href]'), function (source) {
      var title = source.querySelector('strong'), glyph = source.querySelector('i'), text = (title || source).textContent.trim();
      if (!text) return;
      var link = item(quick, text, source.getAttribute('href'), glyph ? glyph.className.split(/\s+/).filter(function (name) { return name !== 'fa'; }).join(' ') : 'fa-angle-right');
      link.setAttribute('data-admin-nav-shortcut', '');
      if (source.target) link.target = source.target;
      if (source.rel) link.rel = source.rel;
    });
    [
      ['.folio-overview-metrics', sections.dataset.metricsLabel, 'fa-th-large'],
      ['.folio-overview-distribution', '', 'fa-pie-chart'],
      ['.folio-overview-server', '', 'fa-server'],
      ['.folio-overview-version', '', 'fa-code-fork']
    ].forEach(function (spec, index) {
      var target = root.querySelector(spec[0]); if (!target) return;
      var heading = target.querySelector('.panel-title,h2,h3'), text = spec[1] || (heading ? heading.textContent.trim() : ''); if (!text) return;
      if (!target.id) target.id = 'folio-home-section-' + index;
      var link = item(sections, text, '#' + target.id, spec[2]);
      link.addEventListener('click', function (event) {
        event.preventDefault(); event.stopPropagation();
        selected = link;
        if (window.jQuery && jQuery.fn.collapse && matchMedia('(max-width:1023px)').matches) jQuery('#navbar.in').collapse('hide');
        var bar = document.querySelector('.folio-admin-topbar'), offset = (bar ? bar.getBoundingClientRect().bottom : 0) + 12;
        window.scrollTo({top:Math.max(0, window.scrollY + target.getBoundingClientRect().top - offset), behavior:'auto'});
        if (!target.hasAttribute('tabindex')) target.setAttribute('tabindex', '-1'); target.focus({preventScroll:true});
        entries.forEach(function (entry) { if (entry.link === link) entry.link.setAttribute('aria-current', 'location'); else entry.link.removeAttribute('aria-current'); });
      });
      entries.push({target:target,link:link});
    });
    quick.hidden = !quick.children.length; sections.hidden = !entries.length;
    document.querySelector('[data-folio-home-shortcuts-title]').hidden = quick.hidden && (!customize || customize.hidden);
    document.querySelector('[data-folio-home-sections-title]').hidden = sections.hidden;
    window.addEventListener('scroll', schedule, {passive:true}); window.addEventListener('resize', schedule); update();
  }
  document.addEventListener('folio:shortcuts-updated', function () { current = null; scan(); });
  function start() { scan(); new MutationObserver(scan).observe(document.body, {childList:true}); }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start, {once:true}); else start();
})();
