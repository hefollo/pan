(function () {
  'use strict';
  if (window.PanAdSense) { window.PanAdSense.mount(); return; }
  var config = document.getElementById('pan-adsense-unit');
  if (!config) return;
  var client = config.getAttribute('data-ad-client'), slot = config.getAttribute('data-ad-slot');
  if (!/^ca-pub-\d{16}$/.test(client || '') || !/^\d{1,20}$/.test(slot || '')) return;
  var pending = null, frame = 0, observer = null, sizeObserver = null;
  function mount() {
    if (frame) { cancelAnimationFrame(frame); frame = 0; }
    if (observer) { observer.disconnect(); observer = null; }
    if (sizeObserver) { sizeObserver.disconnect(); sizeObserver = null; }
    pending = null;
    if (document.querySelector('#panPreviewBar') || document.body.classList.contains('folio-share')) return;
    // 仅在教程模板指定的正文末尾挂载，绝不根据文件列表或 URL 参数推断广告位置。
    var host = document.querySelector('[data-pan-guide-ad]');
    if (!host) return;
    if (!host.getClientRects().length) {
      if (window.ResizeObserver) {
        sizeObserver = new ResizeObserver(function () { if (host.isConnected && host.getClientRects().length) mount(); });
        sizeObserver.observe(host);
      }
      return;
    }
    var banner = host.querySelector('[data-pan-adsense-banner]');
    var unit = banner && banner.querySelector('.adsbygoogle');
    if (!banner || !unit) {
      banner = document.createElement('section');
      banner.className = 'pan-adsense-banner'; banner.setAttribute('data-pan-adsense-banner', ''); banner.setAttribute('aria-label', '广告');
      var label = document.createElement('span'); label.className = 'pan-adsense-label'; label.textContent = '广告';
      unit = document.createElement('ins'); unit.className = 'adsbygoogle'; unit.style.display = 'block';
      unit.setAttribute('data-ad-client', client); unit.setAttribute('data-ad-slot', slot);
      unit.setAttribute('data-ad-format', 'auto'); unit.setAttribute('data-full-width-responsive', 'true');
      banner.appendChild(label); banner.appendChild(unit); host.appendChild(banner);
    }
    pending = {banner:banner, unit:unit};
    function updateFill() {
      var status = unit.getAttribute('data-ad-status');
      if (status) banner.hidden = status === 'unfilled';
    }
    if (window.MutationObserver) { observer = new MutationObserver(updateFill); observer.observe(unit, {attributes:true, attributeFilter:['data-ad-status']}); }
    updateFill();
    if (unit.hasAttribute('data-pan-ad-requested')) pending = null;
    else {
      if (window.ResizeObserver) {
        sizeObserver = new ResizeObserver(function () {
          if (pending && !frame && unit.getBoundingClientRect().width > 0) frame = requestAnimationFrame(requestAd);
        });
        sizeObserver.observe(banner);
      }
      frame = requestAnimationFrame(requestAd);
    }
  }
  function requestAd() {
    frame = 0;
    if (!pending || !pending.banner.isConnected) return;
    var banner = pending.banner, unit = pending.unit;
    if (!banner.getClientRects().length || unit.getBoundingClientRect().width <= 0) return;
    pending = null;
    if (sizeObserver) { sizeObserver.disconnect(); sizeObserver = null; }
    unit.setAttribute('data-pan-ad-requested', '');
    try { (window.adsbygoogle = window.adsbygoogle || []).push({}); }
    catch (_) { banner.hidden = true; }
  }
  window.PanAdSense = {mount:mount};
  document.addEventListener('folio:navigated', mount);
  window.addEventListener('resize', function () {
    if (pending && !frame) frame = requestAnimationFrame(requestAd);
    else if (!pending) mount();
  });
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', mount, {once:true});
  else mount();
})();
