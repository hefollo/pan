(function () {
  'use strict';
  var stage = document.querySelector('.folio-file-stage');
  if (!stage || !document.body.classList.contains('theme-folio')) return;
  document.body.classList.add('folio-file-page');
  var tools = document.querySelector('.folio-file-tools'), header = document.querySelector('.folio-file-header');
  var main = stage.parentElement, row = main && main.closest('.row');
  // 已发布的旧布局仍有效：移动原卡片节点做展示适配，不写回站长布局。
  if (row && main.parentElement === row) {
    var side = Array.prototype.find.call(row.children, function (el) { return el !== main && /col-sm-/.test(el.className); });
    if (!side && tools && tools.parentElement === main) { side = document.createElement('aside'); row.appendChild(side); }
    if (side) {
      row.classList.add('folio-file-layout'); main.classList.add('folio-file-main'); side.classList.add('folio-file-side');
      var workspace = row.parentElement; workspace.classList.add('folio-file-workspace');
      if (header && header.parentElement === main) workspace.insertBefore(header, row);
      if (tools && tools.parentElement === main) side.insertBefore(tools, side.firstChild);
      Array.prototype.forEach.call(side.querySelectorAll('.panel.hidden-xs'), function (panel) {
        if (panel.closest('.folio-file-reward')) return;
        var heading = panel.querySelector('.panel-title');
        var details = document.createElement('details'), summary = document.createElement('summary');
        details.className = 'folio-file-reward hidden-xs'; summary.textContent = heading ? heading.textContent.trim() : '更多支持';
        panel.parentElement.insertBefore(details, panel); details.appendChild(summary); details.appendChild(panel);
      });
    }
  }
  var tabs = tools && tools.querySelector('.folio-file-tabs');
  var context = document.querySelector('[data-folio-page-context]'), contextLinks = context && context.querySelector('[data-folio-page-links]');
  function markSection(href) {
    if (!contextLinks) return;
    Array.prototype.forEach.call(contextLinks.querySelectorAll('a'), function (link) {
      link.classList.toggle('active', link.getAttribute('href') === href);
      if (link.getAttribute('href') === href) link.setAttribute('aria-current', 'location'); else link.removeAttribute('aria-current');
    });
  }
  if (contextLinks) {
    contextLinks.textContent = '';
    var caption = context.querySelector('.folio-side-label'); if (caption) caption.textContent = '本文件';
    var sections = [{target:stage, label:stage.querySelector('h2').textContent.trim(), icon:'fa-eye'}];
    if (tabs) Array.prototype.forEach.call(tabs.querySelectorAll('a[href]'), function (tab) {
      var target = document.querySelector(tab.getAttribute('href')); if (target) sections.push({target:target, label:tab.textContent.trim(), icon:'fa-angle-right', tab:tab});
    });
    sections.forEach(function (section, index) {
      if (!section.target.id) section.target.id = 'folio-file-section-' + index;
      var link = document.createElement('a'), icon = document.createElement('i');
      link.href = '#' + section.target.id; link.className = 'folio-context-link'; icon.className = 'fa ' + section.icon; icon.setAttribute('aria-hidden', 'true');
      link.appendChild(icon); link.appendChild(document.createTextNode(section.label));
      link.addEventListener('click', function (event) {
        event.preventDefault(); if (section.tab && window.jQuery) jQuery(section.tab).tab('show');
        if (window.jQuery && jQuery.fn.collapse && matchMedia('(max-width:1023px)').matches) jQuery('#folio-navigation.in').collapse('hide');
        section.target.scrollIntoView({block:'start'}); section.target.setAttribute('tabindex', '-1'); section.target.focus({preventScroll:true}); markSection(link.getAttribute('href'));
      });
      contextLinks.appendChild(link);
    });
    var summary = context.querySelector('[data-folio-context-summary-text]');
    if (summary && header) { summary.textContent = header.querySelector('h1').textContent; var summaryBox = context.querySelector('[data-folio-context-summary]'); if (summaryBox) summaryBox.hidden = false; }
    context.hidden = !sections.length; markSection('#' + stage.id);
  }
  if (tabs && window.jQuery) {
    jQuery(tabs).on('shown.bs.tab.folioFile', 'a', function () {
      Array.prototype.forEach.call(tabs.querySelectorAll('[role=tab]'), function (tab) { tab.setAttribute('aria-selected', String(tab.parentElement.classList.contains('active'))); });
      markSection(this.getAttribute('href'));
    });
    tabs.addEventListener('keydown', function (event) {
      if (!/^(ArrowLeft|ArrowRight|Home|End)$/.test(event.key) || event.target.getAttribute('role') !== 'tab') return;
      var links = Array.prototype.slice.call(tabs.querySelectorAll('[role=tab]')), index = links.indexOf(event.target);
      index = event.key === 'Home' ? 0 : event.key === 'End' ? links.length - 1 : (index + (event.key === 'ArrowLeft' ? -1 : 1) + links.length) % links.length;
      event.preventDefault(); links[index].focus(); jQuery(links[index]).tab('show');
    });
  }
})();
