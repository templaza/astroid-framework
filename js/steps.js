/* Astroid Framework: Steps widget. Fills the line between the steps while the page scrolls past them. */
(function () {
  'use strict';

  const still = window.matchMedia('(prefers-reduced-motion: reduce)');
  const lists = [];
  let waiting = false;

  function clamp(value) {
    return Math.min(1, Math.max(0, value));
  }

  function update(list) {
    const items = list.__astSteps;
    if (!items.length) { return; }
    const view = window.innerHeight || document.documentElement.clientHeight;
    const page = document.documentElement;
    // At the end of the page nothing can scroll further up, so everything counts as reached.
    const end = window.scrollY + view >= page.scrollHeight - 2;
    const first = items[0].getBoundingClientRect();
    const row = items.length > 1 && Math.abs(first.top - items[1].getBoundingClientRect().top) < 2;
    // In a row the line fills while the steps move from the lower part of the screen to its middle.
    const passed = row ? clamp((view * 0.85 - first.top) / (view * 0.4)) * (items.length - 1) : 0;
    const mark = view * 0.6;

    items.forEach(function (item, index) {
      let reached, fill;
      if (end) {
        reached = true;
        fill = 1;
      } else if (row) {
        reached = first.top < view * 0.85 && passed >= index - 0.001;
        fill = clamp(passed - index);
      } else {
        const box = item.getBoundingClientRect();
        const marker = item.firstElementChild ? item.firstElementChild.offsetHeight : 0;
        reached = box.top <= mark;
        fill = clamp((mark - box.top - marker) / Math.max(1, box.height - marker));
      }
      item.classList.toggle('is-reached', reached);
      item.style.setProperty('--as-steps-fill', fill.toFixed(3));
    });
  }

  function updateAll() {
    waiting = false;
    for (let index = lists.length - 1; index >= 0; index--) {
      // A list that left the page, as the builder does when it draws a widget again, is forgotten.
      if (!lists[index].isConnected) {
        lists.splice(index, 1);
        continue;
      }
      update(lists[index]);
    }
  }

  function request() {
    if (waiting) { return; }
    waiting = true;
    window.requestAnimationFrame(updateAll);
  }

  function init(list) {
    if (list.__astSteps || still.matches) { return; }
    list.__astSteps = Array.prototype.slice.call(list.children);
    list.classList.add('is-live');
    if (!lists.length) {
      window.addEventListener('scroll', request, { passive: true });
      window.addEventListener('resize', request, { passive: true });
    }
    lists.push(list);
    update(list);
  }

  function initAll(scope) {
    (scope || document).querySelectorAll('.as-steps--progress').forEach(init);
  }

  // Public API: AstroidSteps.init(el), .initAll(scope)
  window.AstroidSteps = { init: init, initAll: initAll };

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function () { initAll(); });
  } else {
    initAll();
  }
})();
