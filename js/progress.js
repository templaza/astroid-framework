/* Astroid Framework: Progress widget (Bootstrap 5.3 progress + GSAP ScrollTrigger) */
(function () {
  'use strict';

  const hasGsap = typeof window.gsap !== 'undefined';

  if (hasGsap && window.ScrollTrigger) {
    gsap.registerPlugin(ScrollTrigger);
  }

  function toNumber(n, fallback) {
    n = parseFloat(n);
    return isNaN(n) ? fallback : n;
  }

  function prefersReducedMotion() {
    return window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  }

  function render(root, value) {
    const state = root.__asp;
    const percent = Math.max(0, Math.min(100, (value / state.max) * 100));
    // The decimal separator of the language of the page (data-point), as the Counter widget writes it.
    const text = state.prefix + value.toFixed(state.decimals).replace('.', state.point) + state.suffix;

    state.bar.style.width = percent + '%';
    root.style.setProperty('--asp-percent', percent + '%');
    state.progress.setAttribute('aria-valuenow', Math.max(0, Math.min(state.max, Number(value.toFixed(state.decimals)))));
    state.progress.setAttribute('aria-valuetext', text);
    state.labels.forEach(function (label) { label.textContent = text; });
    root.classList.toggle('is-complete', percent >= 100);
  }

  // Animate from the current value to the target. Render immediately if GSAP is unavailable or reduced motion is enabled.
  function tweenTo(root, target, duration, extra) {
    const state = root.__asp;
    if (!hasGsap || prefersReducedMotion() || duration <= 0) {
      state.v = target;
      render(root, target);
      return;
    }
    gsap.to(state, Object.assign({
      v: target,
      duration: duration,
      ease: 'power3.out',
      overwrite: true,
      onUpdate: function () { render(root, state.v); }
    }, extra || {}));
  }

  function init(root) {
    if (root.__asp) { return; }
    const progress = root.querySelector('.progress');
    const bar = root.querySelector('.progress-bar');
    if (!progress || !bar) { return; }

    const max = toNumber(root.getAttribute('data-max'), 100);
    root.__asp = {
      v: 0,
      max: max > 0 ? max : 100,
      decimals: Math.max(0, Math.min(4, parseInt(root.getAttribute('data-decimals'), 10) || 0)),
      point: root.getAttribute('data-point') || '.',
      prefix: root.getAttribute('data-prefix') || '',
      suffix: root.getAttribute('data-suffix') || '',
      progress: progress,
      bar: bar,
      labels: Array.prototype.slice.call(root.querySelectorAll('.astroid-progress__value'))
    };

    const target = Math.max(0, toNumber(root.getAttribute('data-value'), 0));
    const duration = toNumber(root.getAttribute('data-duration'), 1200) / 1000; // data-duration is specified in milliseconds

    render(root, 0);

    if (hasGsap && window.ScrollTrigger && !prefersReducedMotion()) {
      // Run only once when the widget scrolls into view
      tweenTo(root, target, duration, {
        scrollTrigger: {
          trigger: root,
          // When the top of the widget passes 85% of the window, and at the end of the page at the latest:
          // a widget in the last part of a page, where the page cannot scroll further, would never start.
          start: function () {
            const top = root.getBoundingClientRect().top + window.pageYOffset - window.innerHeight * 0.85;
            return Math.min(top, ScrollTrigger.maxScroll(window) - 1);
          },
          toggleActions: 'play none none none'
        }
      });
    } else {
      tweenTo(root, target, duration);
    }
  }

  function initAll(scope) {
    Array.prototype.forEach.call((scope || document).querySelectorAll('.astroid-progress__item'), init);
  }

  // Public API: AstroidProgress.init(el), .initAll(scope), .update(el, 80)
  window.AstroidProgress = {
    init: init,
    initAll: initAll,
    update: function (root, value) {
      if (!root.__asp) { init(root); }
      if (!root.__asp) { return; }
      value = Math.max(0, toNumber(value, 0));
      root.setAttribute('data-value', value);
      tweenTo(root, value, 0.6);
    }
  };

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function () { initAll(); });
  } else {
    initAll();
  }
})();
