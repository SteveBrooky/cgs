'use strict';
(() => {
  const root = document.querySelector('.direct-workspace');
  if (!root || !root.querySelector('input[name="revision"][value]:not([value="0"])')) return;
  const forms = [...root.querySelectorAll('form[method="post"]')].filter(form => ['bulk','item','delivery','freight','review'].includes(form.elements.operation?.value));
  const snapshots = new Map();
  const serialize = form => JSON.stringify([...new FormData(form)]);
  for (const form of forms) snapshots.set(form, serialize(form));
  const dirty = form => snapshots.get(form) !== serialize(form);
  let submitting = false;
  document.addEventListener('submit', event => {
    if (forms.some(form => form !== event.target && dirty(form)) || (!forms.includes(event.target) && forms.some(dirty))) {
      if (!window.confirm('There are unsaved changes in another sales panel. Continue without those changes?')) {event.preventDefault();return;}
    }
    if (!event.defaultPrevented) submitting = true;
  });
  window.addEventListener('beforeunload', event => {
    if (!submitting && forms.some(dirty)) {event.preventDefault();event.returnValue = '';}
  });
  window.addEventListener('pageshow', () => {submitting = false;});
})();
