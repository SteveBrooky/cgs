'use strict';
document.querySelectorAll('.password-eye').forEach(button => {
 const input = button.parentElement.querySelector('input');
 button.addEventListener('click', () => {
  const show = input.type === 'password';
  input.type = show ? 'text' : 'password';
  button.setAttribute('aria-pressed', String(show));
  button.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
 });
});
const linkForm = document.querySelector('[data-account-link]');
if (linkForm && /^#code=[a-f0-9]{48}$/.test(location.hash)) {
 const code = location.hash.slice(6);
 history.replaceState(null, '', location.pathname + location.search);
 const passwordForm = document.querySelector('[data-account-password]');
 if (passwordForm) passwordForm.hidden = true;
 const message = document.querySelector('[data-account-link-message]');
 if (message) message.textContent = 'Checking your secure email link…';
 linkForm.elements.namedItem('code').value = code;
 linkForm.requestSubmit();
}
