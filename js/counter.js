/* Astroid Framework: Counter widget. Counts to the number that is in the page when it scrolls into view. */
(function () {
  'use strict';

  const still = window.matchMedia('(prefers-reduced-motion: reduce)');

  function format(value, data) {
    const parts = Math.abs(value).toFixed(data.decimals).split('.');
    parts[0] = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, function () { return data.thousands; });
    return (value < 0 && Number(value.toFixed(data.decimals)) !== 0 ? '-' : '') + parts.join(data.point);
  }

  function count(node, data) {
    const begin = performance.now();
    (function step(now) {
      const time = Math.min(1, Math.max(0, now - begin) / data.duration);
      const eased = 1 - Math.pow(1 - time, 3);
      node.textContent = time < 1 ? format(data.start + (data.value - data.start) * eased, data) : data.text;
      if (time < 1) { window.requestAnimationFrame(step); }
    })(begin);
  }

  function init(node) {
    if (node.__astCounter) { return; }
    node.__astCounter = true;
    const data = {
      value: parseFloat(node.dataset.value) || 0,
      start: parseFloat(node.dataset.start) || 0,
      decimals: parseInt(node.dataset.decimals, 10) || 0,
      duration: parseInt(node.dataset.duration, 10) || 0,
      point: node.dataset.point || '.',
      thousands: node.dataset.thousands || '',
      text: node.textContent
    };
    if (still.matches || data.duration <= 0 || !('IntersectionObserver' in window)) { return; }

    node.textContent = format(data.start, data);
    const observer = new IntersectionObserver(function (entries) {
      if (entries.some(function (entry) { return entry.isIntersecting; })) {
        observer.disconnect();
        count(node, data);
      }
    }, { threshold: 0.5 });
    observer.observe(node);
  }

  function initAll(scope) {
    (scope || document).querySelectorAll('.as-counter__value').forEach(init);
  }

  // Public API: AstroidCounter.init(el), .initAll(scope)
  window.AstroidCounter = { init: init, initAll: initAll };

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function () { initAll(); });
  } else {
    initAll();
  }
})();
