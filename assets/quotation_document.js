'use strict';
const printButton = document.getElementById('qd-print');
if (printButton) {
  const ready = () => { printButton.disabled = false; };
  if (document.readyState !== 'complete') {
    printButton.disabled = true;
    window.addEventListener('load', ready, {once: true});
  }
  printButton.addEventListener('click', () => { window.focus(); window.print(); });
}
