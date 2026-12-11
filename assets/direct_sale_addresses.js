'use strict';
document.querySelectorAll('[data-direct-addresses]').forEach(root => {
  const form = root.closest('form');
  const mode = form.querySelector('[name="fulfilment"]');
  const delivery = root.querySelector('[data-address-choice="delivery"]');
  const billing = root.querySelector('[data-address-choice="billing"]');
  const sameOption = billing.querySelector('option[value="same"]');
  let previousBilling = null;
  function toggle(el, visible) {
    if (!el) return;
    el.hidden = !visible;
    el.querySelectorAll('input,select,textarea').forEach(input => {
      input.disabled = !visible;
      if (input.hasAttribute('data-address-required')) input.required = visible;
    });
  }
  function sync() {
    const collecting = mode.value === 'collection';
    sameOption.disabled = collecting;
    if (collecting && billing.value === 'same') {
      previousBilling = 'same';
      billing.value = billing.dataset.collectionDefault;
    } else if (!collecting && previousBilling === 'same') {
      billing.value = 'same'; previousBilling = null;
    }
    toggle(form.querySelector('[data-direct-arrangement]'), !collecting);
    toggle(root.querySelector('[data-direct-select="delivery"]'), !collecting);
    toggle(root.querySelector('[data-address-entry="delivery"]'), !collecting && delivery.value === 'new');
    toggle(root.querySelector('[data-address-entry="billing"]'), billing.value === 'new');
    const same = !collecting && billing.value === 'same';
    toggle(root.querySelector('[data-address-same]'), same);
    const stored = delivery.value !== 'new';
    toggle(root.querySelector('[data-save-same]'), same && stored && delivery.selectedOptions[0]?.dataset.billing !== '1');
    toggle(root.querySelector('[data-save-new-same]'), same && !stored);
  }
  mode.addEventListener('change', sync);
  delivery.addEventListener('change', sync);
  billing.addEventListener('change', () => { previousBilling = null; sync(); });
  sync();
});
