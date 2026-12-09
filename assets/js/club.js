(() => {
  const d = document;

  // Mobile nav
  const toggle = d.querySelector('.nav-toggle'), links = d.querySelector('.nav-links');
  if (toggle && links) {
    toggle.addEventListener('click', () => {
      toggle.setAttribute('aria-expanded', String(links.classList.toggle('open')));
    });
    d.addEventListener('keydown', e => {
      if (e.key === 'Escape' && links.classList.contains('open')) {
        links.classList.remove('open'); toggle.setAttribute('aria-expanded', 'false'); toggle.focus();
      }
    });
  }

  // Scroll reveal
  const items = d.querySelectorAll('.reveal');
  if ('IntersectionObserver' in window) {
    const io = new IntersectionObserver(entries => entries.forEach(en => {
      if (en.isIntersecting) { en.target.classList.add('in'); io.unobserve(en.target); }
    }), { threshold: .12 });
    items.forEach(el => io.observe(el));
  } else items.forEach(el => el.classList.add('in'));

  // Clip filters
  const chips = d.querySelectorAll('[data-filter]');
  if (chips.length) {
    const cards = d.querySelectorAll('[data-game]'), count = d.getElementById('clipCount');
    chips.forEach(chip => chip.addEventListener('click', () => {
      chips.forEach(c => c.setAttribute('aria-pressed', String(c === chip)));
      let n = 0;
      cards.forEach(card => {
        const show = chip.dataset.filter === 'all' || card.dataset.game === chip.dataset.filter;
        card.hidden = !show; if (show) { n++; card.classList.add('in'); }
      });
      if (count) count.textContent = n + (n === 1 ? ' clip' : ' clips');
    }));
  }

  // Clip player (native <dialog>: focus trap + Esc for free)
  const dlg = d.getElementById('player');
  if (dlg) {
    const frame = dlg.querySelector('iframe'), title = dlg.querySelector('[data-player-title]');
    d.addEventListener('click', e => {
      const b = e.target.closest('[data-yt]');
      if (!b) return;
      frame.src = 'https://www.youtube-nocookie.com/embed/' + encodeURIComponent(b.dataset.yt) + '?autoplay=1&rel=0';
      title.textContent = b.dataset.title || '';
      dlg.showModal();
    });
    dlg.addEventListener('click', e => { if (e.target === dlg || e.target.closest('[data-close]')) dlg.close(); });
    dlg.addEventListener('close', () => { frame.src = 'about:blank'; });
  }

  // Admin sidebar (mobile)
  const burger = d.querySelector('.ad-burger'), side = d.querySelector('.ad-sidebar'), scrim = d.querySelector('.ad-scrim');
  if (burger && side && scrim) {
    const set = open => { side.classList.toggle('open', open); scrim.classList.toggle('open', open); burger.setAttribute('aria-expanded', String(open)); };
    burger.addEventListener('click', () => set(!side.classList.contains('open')));
    scrim.addEventListener('click', () => set(false));
    d.addEventListener('keydown', e => { if (e.key === 'Escape') set(false); });
  }
})();
