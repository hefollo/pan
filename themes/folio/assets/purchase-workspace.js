(function () {
  'use strict';
  var root = document.querySelector('.buypage'), heading = root && root.querySelector('.folio-purchase-heading');
  if (!root || !heading) return;
  var site = document.querySelector('[data-folio-site-section]');
  if (site) site.hidden = !site.querySelector('a[href]');
  var title = heading.querySelector('h1');
  if (title) document.querySelectorAll('[data-folio-location]').forEach(function (node) { node.textContent = title.textContent; });
  var labels = heading.dataset, groups = Array.prototype.slice.call(root.querySelectorAll('.buy-group')).filter(function (group) { return group.querySelector('.buy-plan'); });
  var methods = root.querySelector('.buy-methods');
  if (methods) heading.appendChild(methods); // 保留原支付选择节点、值和事件。
  var current = root.querySelector('.buy-current');
  if (current) {
    var label = current.querySelector('span'), value = current.querySelector('strong');
    if (label && value) {
      var account = document.createElement('details'), summary = document.createElement('summary'), name = document.createElement('strong'), icon = document.createElement('i');
      account.className = 'folio-buy-account';
      summary.appendChild(document.createTextNode(label.textContent.trim()));
      name.textContent = value.textContent.split('\u3000')[0].trim(); summary.appendChild(name);
      icon.className = 'fa fa-angle-down'; icon.setAttribute('aria-hidden', 'true'); summary.appendChild(icon);
      account.appendChild(summary); current.parentNode.insertBefore(account, current); account.appendChild(current);
    }
  }
  if (!groups.length) return;
  var bar = document.createElement('nav'); bar.className = 'folio-buy-categories'; bar.setAttribute('aria-label', labels.folioBuyNavLabel || '');
  groups[0].parentNode.insertBefore(bar, groups[0]);
  var context = document.querySelector('[data-folio-page-context]'), sidebar = context && context.querySelector('[data-folio-page-links]');
  var controls = [], total = 0;
  function scrollInset() { root.style.setProperty('--folio-buy-scroll-gap', ((parseFloat(getComputedStyle(bar).top) || 0) + bar.offsetHeight + 12) + 'px'); }
  function select(key, scroll) {
    groups.forEach(function (group, index) { group.hidden = key !== 'all' && String(index) !== key; });
    controls.forEach(function (button) { var active = button.dataset.category === key; button.classList.toggle('is-active', active); button.setAttribute('aria-pressed', String(active)); });
    if (scroll) {
      scrollInset();
      var target = groups.filter(function (group) { return !group.hidden; })[0];
      if (target) target.scrollIntoView({block: 'start', behavior: 'auto'});
    }
  }
  function control(parent, key, name, count, side) {
    var button = document.createElement('button'), text = document.createElement('span'), number = document.createElement('span');
    button.type = 'button'; button.dataset.category = key; button.className = side ? 'folio-context-link folio-buy-side-filter' : 'folio-buy-filter';
    text.textContent = name; number.textContent = String(count); number.className = 'folio-buy-filter-count';
    button.appendChild(text); button.appendChild(number);
    button.addEventListener('click', function () {
      select(key, true);
      if (side && matchMedia('(max-width:1023px)').matches && window.jQuery && jQuery.fn.collapse) {
        jQuery('#folio-navigation.in').collapse('hide');
        var main = controls.filter(function (item) { return item.parentNode === bar && item.dataset.category === key; })[0];
        if (main) main.focus({preventScroll: true});
      }
    });
    parent.appendChild(button); controls.push(button);
  }
  groups.forEach(function (group, index) {
    var title = group.querySelector('.buy-group-title>span');
    group.dataset.folioCategory = String(index);
    if (!title) return;
    var count = group.querySelectorAll('.buy-plan').length; total += count;
    control(bar, String(index), title.textContent.trim(), count, false);
    if (sidebar) control(sidebar, String(index), title.textContent.trim(), count, true);
  });
  if (groups.length > 1 && labels.folioBuyAll) {
    control(bar, 'all', labels.folioBuyAll, total, false); bar.insertBefore(bar.lastChild, bar.firstChild);
    if (sidebar) { control(sidebar, 'all', labels.folioBuyAll, total, true); sidebar.insertBefore(sidebar.lastChild, sidebar.firstChild); }
  }
  if (context && sidebar && sidebar.children.length) { context.classList.add('folio-buy-context'); context.hidden = false; }
  var more = labels.folioBuyMore, less = labels.folioBuyLess;
  if (more && less) {
    root.querySelectorAll('.buy-plan').forEach(function (card, index) {
      var list = card.querySelector('.buy-plan-list'); if (!list || list.children.length <= 5) return;
      var button = document.createElement('button'); button.type = 'button'; button.className = 'folio-plan-disclosure';
      list.id = list.id || 'folio-plan-features-' + index; button.setAttribute('aria-controls', list.id); button.setAttribute('aria-expanded', 'false');
      button.textContent = more + ' (' + list.children.length + ')';
      card.classList.add('has-feature-disclosure'); list.insertAdjacentElement('afterend', button);
      button.addEventListener('click', function () { var expanded = !card.classList.contains('is-expanded'); card.classList.toggle('is-expanded', expanded); button.setAttribute('aria-expanded', String(expanded)); button.textContent = expanded ? less : more + ' (' + list.children.length + ')'; });
    });
  }
  root.classList.add('folio-buy-enhanced');
  scrollInset(); window.addEventListener('resize', scrollInset);
  if (window.ResizeObserver) new ResizeObserver(scrollInset).observe(bar);
  select(groups.length > 1 ? 'all' : '0', false);
})();
