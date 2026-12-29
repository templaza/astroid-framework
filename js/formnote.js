/* Astroid Framework: a note that one widget leaves for the Form Builder, for example a price that was
   worked out or a time that was chosen. The note stays in this browser tab (sessionStorage), nothing is
   sent. A Form Builder field with "Take over a note" switched on shows it, also on another page.
   - Markup:  <a href="/contact" data-astroid-form-note="Viewing on Tuesday at 10:00">Ask for this time</a>
   - Script:  AstroidFormNote.set('Viewing on Tuesday at 10:00'), .get(), .clear(), .fill(scope) */
(function () {
  'use strict';

  const KEY = 'astroid.formnote';

  function get() {
    try {
      return window.sessionStorage.getItem(KEY) || '';
    } catch (error) {
      // The storage is switched off.
      return '';
    }
  }

  function fill(scope) {
    const note = get();
    (scope || document).querySelectorAll('[data-astroid-form-note-target]').forEach(function (field) {
      // What the visitor typed is never replaced: only an empty field or the note that was put there before.
      if (field.value !== '' && field.value !== field.__astNote) { return; }
      if (field.value === note) { return; }
      field.value = note;
      field.__astNote = note;
      field.dispatchEvent(new Event('input', { bubbles: true }));
    });
  }

  function set(text) {
    text = String(text === null || text === undefined ? '' : text).trim().slice(0, 2000);
    try {
      if (text !== '') {
        window.sessionStorage.setItem(KEY, text);
      } else {
        window.sessionStorage.removeItem(KEY);
      }
    } catch (error) {
      // As above.
    }
    fill();
    return text;
  }

  function clear() {
    set('');
  }

  // A link or a button with the attribute leaves its note before the browser follows it.
  document.addEventListener('click', function (event) {
    const source = event.target && event.target.closest ? event.target.closest('[data-astroid-form-note]') : null;
    if (source) {
      set(source.getAttribute('data-astroid-form-note'));
    }
  }, true);

  // Public API
  window.AstroidFormNote = { get: get, set: set, clear: clear, fill: fill };

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function () { fill(); });
  } else {
    fill();
  }
})();
