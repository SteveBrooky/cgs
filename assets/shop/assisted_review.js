'use strict';
(() => {
  const token = location.hash.slice(1);
  if (!token) return;
  history.replaceState(null, '', location.pathname + location.search);
  const form = document.getElementById('assisted-review-open');
  if (form && /^[a-f0-9]{64}$/.test(token)) {
    form.elements.review_token.value = token;
    form.submit();
  }
})();
