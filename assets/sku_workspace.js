// Reveal collapsed controls before native form validation attempts to focus them.
document.addEventListener('invalid', function (event) {
    const field = event.target;
    if (!(field instanceof HTMLElement) || !field.closest('.sku-sections')) return;
    for (let panel = field.closest('details'); panel; panel = panel.parentElement.closest('details')) panel.open = true;
}, true);
