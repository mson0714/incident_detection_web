/* The page's own interactions, on top of the template's wiring: figures that
   count up when they come into view, buttons that lean towards the pointer,
   the hero's reading column and live window drifting with it, and the
   pipeline's travelling packets. Everything moves by transform / opacity
   through requestAnimationFrame, and every loop stops the moment it has
   nothing to do, so the scene keeps the frame budget. */
(function () {
  'use strict';
  const REDUCE = matchMedia('(prefers-reduced-motion: reduce)').matches;
  const FINE = matchMedia('(hover: hover) and (pointer: fine)').matches;
  const $$ = s => [].slice.call(document.querySelectorAll(s));
  const lerp = (a, b, t) => a + (b - a) * t;

  /* ---- figures: 0 → value over 1.4 s, eased out, once, when 40 % visible ---- */
  const fmt = (n, pad) => {
    let s = String(Math.round(n));
    if (pad) s = s.padStart(pad, '0');
    return s.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
  };
  const counters = $$('[data-count]');
  if (counters.length && 'IntersectionObserver' in window) {
    const run = el => {
      const to = +el.dataset.count, pad = +el.dataset.pad || 0;
      if (REDUCE) { el.textContent = fmt(to, pad); return; }
      const t0 = performance.now(), D = 1400;
      const tick = now => {
        const k = Math.min(1, (now - t0) / D), e = 1 - Math.pow(1 - k, 4);
        el.textContent = fmt(to * e, pad);
        if (k < 1) requestAnimationFrame(tick);
      };
      el.textContent = fmt(0, pad);
      requestAnimationFrame(tick);
    };
    const io = new IntersectionObserver(es => es.forEach(e => {
      if (!e.isIntersecting) return;
      io.unobserve(e.target); run(e.target);
    }), { threshold: .4 });
    counters.forEach(c => io.observe(c));
  }

  /* ---- the pipeline: packets travel the measured length of the line, and the
          node of a hovered stage lights up ---- */
  const line = document.querySelector('.flow-line');
  if (line) {
    const fit = () => line.style.setProperty('--len', line.offsetWidth + 'px');
    fit(); addEventListener('resize', fit, { passive: true });
    const nodes = $$('.flow-node');
    $$('[data-les]').forEach(el => {
      const i = +el.dataset.les;
      el.addEventListener('mouseenter', () => nodes.forEach((n, k) => n.classList.toggle('on', k === i)));
      el.addEventListener('mouseleave', () => nodes.forEach(n => n.classList.remove('on')));
    });
  }

  if (!FINE || REDUCE) return;

  /* ---- magnetic buttons: a button follows the pointer by a quarter of the
          distance from its centre and springs back on leave; the CSS transition
          on transform gives the spring ---- */
  $$('.btn, .cta, .nav-app, .arrowlink .ar').forEach(el => {
    el.addEventListener('pointermove', e => {
      const r = el.getBoundingClientRect();
      const dx = e.clientX - (r.left + r.width / 2), dy = e.clientY - (r.top + r.height / 2);
      el.style.transform = 'translate3d(' + (dx * .22).toFixed(1) + 'px,' + (dy * .28).toFixed(1) + 'px,0)';
    });
    el.addEventListener('pointerleave', () => { el.style.transform = ''; });
  });

  /* ---- the hero drifts with the pointer: the reading column a little against
          it, the live window and the status card a little with it ---- */
  const hero = document.getElementById('hero');
  const top = hero && hero.querySelector('.hero-top');
  const peek = hero && hero.querySelector('.peek');
  const side = hero && hero.querySelector('.hero-side');
  if (!hero || !top) return;
  let tx = 0, ty = 0, x = 0, y = 0, raf = 0, live = false;
  const settle = () => Math.abs(tx - x) < .01 && Math.abs(ty - y) < .01;
  const tick = () => {
    x = lerp(x, tx, .08); y = lerp(y, ty, .08);
    top.style.transform = 'translate3d(' + (-x * 8).toFixed(2) + 'px,' + (-y * 6).toFixed(2) + 'px,0)';
    [peek, side].forEach((el, i) => {
      if (!el) return;
      /* only once its reveal has landed, and never while the scroll-out owns it */
      if (!el.classList.contains('rv-in') || el.style.opacity) return;
      el.style.transition = 'none';
      el.style.transform = 'translate3d(' + (x * (12 - i * 4)).toFixed(2) + 'px,' + (y * (10 - i * 4)).toFixed(2) + 'px,0)';
    });
    raf = settle() ? 0 : requestAnimationFrame(tick);
  };
  const wake = () => { if (!raf) raf = requestAnimationFrame(tick); };
  addEventListener('pointermove', e => {
    if (scrollY > innerHeight) { if (live) { live = false; tx = ty = 0; wake(); } return; }
    live = true;
    tx = (e.clientX / innerWidth) * 2 - 1;
    ty = (e.clientY / innerHeight) * 2 - 1;
    wake();
  }, { passive: true });
  addEventListener('pointerleave', () => { tx = ty = 0; wake(); });
})();
