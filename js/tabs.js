/* Astroid Framework: Tabs widget. Tabs that turn into an accordion on a phone, if the widget says so. */
(function () {
  'use strict';

  const PHONE = '(max-width: 767.98px)';

  function init(root) {
    if (root.__astTabs) { return; }
    const nav = root.querySelector(':scope > [role="tablist"]');
    const content = root.querySelector(':scope > .tab-content');
    if (!nav || !content) { return; }
    root.__astTabs = true;

    // Only the parts of this widget: a panel can hold a sub layout with tabs of its own.
    const tabs = Array.from(nav.children);
    const panels = Array.from(content.children).filter(function (node) { return node.classList.contains('tab-pane'); });
    const toggles = Array.from(content.children).filter(function (node) { return node.classList.contains('as-tabs__toggle'); });

    // index -1 closes all panels, which only the accordion does.
    function show(index) {
      tabs.forEach(function (tab, i) {
        const on = i === index;
        tab.classList.toggle('active', on);
        tab.setAttribute('aria-selected', on ? 'true' : 'false');
        if (on || (index === -1 && i === 0)) {
          tab.removeAttribute('tabindex');
        } else {
          tab.setAttribute('tabindex', '-1');
        }
        panels[i].classList.toggle('active', on);
        if (toggles[i]) { toggles[i].setAttribute('aria-expanded', on ? 'true' : 'false'); }
      });
      if (index > -1) {
        // Sliders, maps and masonry grids measure themselves again: a hidden panel has no size.
        window.dispatchEvent(new Event('resize'));
      }
    }

    // Keep the chosen tab in view when the row of tabs scrolls sideways, without moving the page.
    function reveal(tab) {
      const outer = nav.getBoundingClientRect();
      const inner = tab.getBoundingClientRect();
      if (inner.left < outer.left) {
        nav.scrollLeft -= outer.left - inner.left;
      } else if (inner.right > outer.right) {
        nav.scrollLeft += inner.right - outer.right;
      }
    }

    tabs.forEach(function (tab, i) {
      tab.addEventListener('click', function () { show(i); reveal(tab); });
    });

    nav.addEventListener('keydown', function (event) {
      const from = tabs.indexOf(event.target.closest('[role="tab"]'));
      if (from === -1) { return; }
      const rtl = getComputedStyle(root).direction === 'rtl';
      let to;
      switch (event.key) {
        case 'ArrowDown': to = from + 1; break;
        case 'ArrowUp': to = from - 1; break;
        case 'ArrowRight': to = from + (rtl ? -1 : 1); break;
        case 'ArrowLeft': to = from + (rtl ? 1 : -1); break;
        case 'Home': to = 0; break;
        case 'End': to = tabs.length - 1; break;
        default: return;
      }
      event.preventDefault();
      to = (to + tabs.length) % tabs.length;
      show(to);
      tabs[to].focus({ preventScroll: true });
      reveal(tabs[to]);
    });

    toggles.forEach(function (toggle, i) {
      toggle.addEventListener('click', function () {
        const before = toggle.getBoundingClientRect().top;
        show(panels[i].classList.contains('active') ? -1 : i);
        // A panel above that closes must not push the heading out of view.
        window.scrollBy({ top: toggle.getBoundingClientRect().top - before, behavior: 'instant' });
      });
    });

    if (toggles.length) {
      window.matchMedia(PHONE).addEventListener('change', function (event) {
        if (!event.matches && !panels.some(function (panel) { return panel.classList.contains('active'); })) {
          show(0);
        }
      });
    }
  }

  function initAll(scope) {
    (scope || document).querySelectorAll('.as-tabs').forEach(init);
  }

  // Public API: AstroidTabs.init(el), .initAll(scope)
  window.AstroidTabs = { init: init, initAll: initAll };

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function () { initAll(); });
  } else {
    initAll();
  }
})();
