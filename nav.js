// Opens and closes the menu on small screens
(() => {
  const b = document.querySelector('.menu'), n = document.querySelector('header nav');
  if (!b || !n) return;
  const set = open => { b.setAttribute('aria-expanded', open); n.classList.toggle('open', open); };
  b.addEventListener('click', () => set(b.getAttribute('aria-expanded') !== 'true'));
  n.addEventListener('click', e => { if (e.target.closest('a')) set(false); });
  document.addEventListener('keydown', e => { if (e.key === 'Escape' && n.classList.contains('open')) { set(false); b.focus(); } });
  document.addEventListener('click', e => { if (!e.target.closest('header')) set(false); });
})();
