'use strict';
const variant = document.getElementById('product-variant');
const updateSelection = document.getElementById('update-selection');
if (variant && updateSelection) variant.addEventListener('change', () => variant.form.requestSubmit(updateSelection));
