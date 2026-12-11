(() => {
  const open = (hash) => {
    if (!/^#(?:ff-[a-z-]+|dispatch-tracking|order-completion)$/.test(hash)) return;
    const target = document.getElementById(hash.slice(1));
    if (!target) return;
    const details = target.querySelector('details.ff-panel');
    if (details) details.open = true;
    target.scrollIntoView({block:'start'});
  };
  document.querySelectorAll('.ff-guide a[href^="#"]').forEach(a => a.addEventListener('click', () => open(a.hash)));
  window.addEventListener('hashchange', () => open(location.hash));
  open(location.hash);
})();
