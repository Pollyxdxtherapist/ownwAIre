// Chai Break: calculators, search and copy link. The pages also work without this file.
(() => {
  const rs = n => '₹' + Math.round(n).toLocaleString('en-IN');
  const sums = {
    interest: ({a, m, r}) => { const f = (1 + 3 * r / 1200) ** m; return [rs(a * (f - 1)), rs(a * f)]; },
    cashgap: ({s, c, p, b}) => [Math.round(s + c - p) + ' days', rs(Math.max(0, s + c - p) * b / 30)],
    price: ({c, m}) => m < 100 ? [rs(c / (1 - m / 100)), rs(c / (1 - m / 100) - c), Math.round(m / (100 - m) * 100) + '%'] : ['–', '–', '–'],
    reorder: ({a, x, d, l}) => { const top = Math.max(x * l, a * d); return [Math.round(top) + ' pieces', Math.round(top - a * d) + ' pieces']; }
  };
  document.querySelectorAll('.calc').forEach(f => {
    const out = f.querySelectorAll('dd');
    const run = () => {
      const v = {}; let ok = true;
      f.querySelectorAll('input').forEach(i => { v[i.name] = parseFloat(i.value); if (!(v[i.name] >= 0)) ok = false; });
      const res = ok ? sums[f.dataset.calc](v) : [];
      out.forEach((d, i) => { d.textContent = res[i] || '–'; });
    };
    f.addEventListener('input', run);
    f.addEventListener('submit', e => e.preventDefault());
  });

  const copy = document.querySelector('[data-copy]');
  if (copy && navigator.clipboard) {
    copy.hidden = false;
    copy.addEventListener('click', () => navigator.clipboard.writeText(copy.dataset.copy).then(() => {
      const t = copy.textContent; copy.textContent = 'Link copied'; setTimeout(() => { copy.textContent = t; }, 2000);
    }));
  }

  const find = document.querySelector('.find');
  if (!find) return;
  find.hidden = false;
  const box = find.querySelector('input'), none = document.querySelector('.none'), all = [...document.querySelectorAll('[data-find]')];
  const small = new Set('a an and are as at be can do does for from how i if in is it me my not of on or our should so that the this to we what when where which who why will with you your'.split(' '));
  const show = () => {
    const words = box.value.toLowerCase().split(/[^\p{L}\p{N}]+/u).filter(w => w.length > 1 && !small.has(w)).map(w => w.length > 4 ? w.replace(/(ing|ies|es|s)$/, '') : w);
    // Show the articles that match the most words of the question
    const hits = all.map(el => words.filter(w => el.dataset.find.includes(w)).length), top = Math.max(...hits), n = !words.length || top;
    all.forEach((el, i) => { el.hidden = words.length > 0 && (!top || hits[i] < top); });
    document.querySelectorAll('.topic').forEach(t => { t.hidden = !t.querySelector('[data-find]:not([hidden])'); });
    none.hidden = Boolean(n);
  };
  box.addEventListener('input', show);
  find.addEventListener('submit', e => { e.preventDefault(); show(); });
  const q = new URLSearchParams(location.search).get('q');
  if (q) { box.value = q; show(); }
})();
