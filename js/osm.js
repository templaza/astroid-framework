/* Astroid Framework: Map widget with OpenStreetMap (Leaflet) */
(function () {
  'use strict';

  function popup(marker) {
    const box = document.createElement('div');
    if (marker.title) {
      const title = document.createElement('h5');
      title.textContent = marker.title;
      box.appendChild(title);
    }
    const text = document.createElement('div');
    text.innerHTML = marker.text;
    box.appendChild(text);
    return box;
  }

  function draw(node) {
    const data = JSON.parse(node.dataset.map);
    const map = window.L.map(node, {
      center: data.markers[0].point,
      zoom: Math.min(19, data.zoom),
      scrollWheelZoom: data.scroll,
      zoomControl: data.controls
    });
    window.L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
      maxZoom: 19,
      attribution: '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a>',
      // The tile server answers only requests that say which site they come from.
      referrerPolicy: 'strict-origin-when-cross-origin'
    }).addTo(map);
    data.markers.forEach(function (marker) {
      const pin = window.L.marker(marker.point, { title: marker.title, alt: marker.title || node.getAttribute('aria-label') }).addTo(map);
      if (marker.text) { pin.bindPopup(popup(marker)); }
    });
    // A map inside of a tab or an accordion gets its size later.
    if ('ResizeObserver' in window) {
      new ResizeObserver(function () { map.invalidateSize(); }).observe(node);
    }
  }

  function init(node) {
    if (node.__astOsm || !window.L) { return; }
    node.__astOsm = true;
    if (!('IntersectionObserver' in window)) { draw(node); return; }
    const observer = new IntersectionObserver(function (entries) {
      if (entries.some(function (entry) { return entry.isIntersecting; })) {
        observer.disconnect();
        draw(node);
      }
    }, { rootMargin: '200px' });
    observer.observe(node);
  }

  function initAll(scope) {
    (scope || document).querySelectorAll('.as-osm').forEach(init);
  }

  // Public API: AstroidOsm.init(el), .initAll(scope)
  window.AstroidOsm = { init: init, initAll: initAll };

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function () { initAll(); });
  } else {
    initAll();
  }
})();
