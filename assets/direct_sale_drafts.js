document.addEventListener('DOMContentLoaded',()=>{
 for(const form of document.querySelectorAll('form')){
  const box=form.querySelector('input[name="discard_confirm"]');if(!box)continue;
  const button=form.querySelector('button');if(!button)continue;
  const reset=()=>{box.value='0';button.disabled=false;};
  form.addEventListener('submit',event=>{
   box.value='0';
   if(!window.confirm('Discard this draft permanently? This cannot be undone.')){event.preventDefault();return;}
   box.value='1';
  });
  window.addEventListener('pageshow',reset);reset();
 }
 for(const item of document.querySelectorAll('.direct-stock[data-available]')){
  const row=item.closest('tr,.direct-item-row');const qty=row?.querySelector('input[name="quantity"],input.ql-qty');if(!qty)continue;
  qty.addEventListener('input',()=>{const n=Number(item.dataset.available),q=Number(qty.value)||1;item.classList.remove('direct-stock-none','direct-stock-low','direct-stock-enough');item.classList.add(n===0?'direct-stock-none':n<q?'direct-stock-low':'direct-stock-enough');});
 }
});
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
