/* Astroid Framework: Search widget, the layout that opens a full screen search. Escape is handled by the dialog. */
(function () {
  'use strict';

  if (window.__astroidSearch) { return; }
  window.__astroidSearch = true;

  document.addEventListener('click', function (event) {
    const button = event.target.closest('.as-search__open, .as-search__close');
    if (!button) { return; }
    const dialog = button.closest('.as-search').querySelector('dialog');
    if (button.classList.contains('as-search__close')) {
      dialog.close();
      return;
    }
    dialog.showModal();
    const field = dialog.querySelector('input[name="q"]');
    field.focus();
    field.select();
  });
})();
