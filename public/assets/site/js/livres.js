/* Librairie : vitrine qui prend les couleurs du livre au centre, livre à tourner, passage fluide d'une page à l'autre. */
(() => {
  const doux = !matchMedia('(prefers-reduced-motion: reduce)').matches;

  /* Passage d'une page à l'autre : la couverture cliquée devient celle de la page ouverte. */
  document.addEventListener('click', e => {
    const a = e.target.closest('a[href*="/livres/"]');
    if (!a || e.defaultPrevented) return;
    const id = (a.pathname.match(/^\/livres\/(\d+)-/) || [])[1];
    const image = a.closest('.ls-ligne')?.querySelector('.ls-couv img') || a.closest('.lv-carte')?.querySelector('.lv-couv img') || a.closest('.etag')?.querySelector('.etag-livre.on .vol');
    if (!id || !image) return;
    document.querySelectorAll('.vol').forEach(v => { v.style.viewTransitionName = 'none'; });
    image.style.viewTransitionName = 'livre-' + id;
  });

  /* Vitrine */
  const scene = document.getElementById('scene'), piste = document.getElementById('piste');
  if (scene && piste) {
    const livres = [...piste.children], fiches = [...scene.querySelectorAll('[data-fiche]')], nav = document.getElementById('vitr-nav');
    const dos = nav ? [...nav.querySelectorAll('[data-aller]')] : [];
    /* Après le dernier livre, la rangée reprend au début : pas de vide à droite. */
    const suite = livres.length > 2 ? livres.slice(0, 3).map(l => {
      const c = l.cloneNode(true);
      c.classList.add('suite'); c.setAttribute('aria-hidden', 'true'); c.tabIndex = -1;
      c.querySelector('.vol').style.viewTransitionName = 'none';
      return piste.appendChild(c);
    }) : [];
    let actif = 0, prevu = false, pas = 1;
    const mesurer = () => { pas = livres[1] ? livres[1].offsetLeft - livres[0].offsetLeft : piste.clientWidth; };
    const aller = i => piste.scrollTo({ left: Math.max(0, Math.min(livres.length - 1, i)) * pas, behavior: doux ? 'smooth' : 'auto' });
    const choisir = i => {
      if (i === actif) return;
      actif = i;
      ['--fond', '--encre', '--vif'].forEach(v => scene.style.setProperty(v, livres[i].style.getPropertyValue(v)));
      fiches.forEach((f, n) => { f.classList.toggle('on', n === i); f.inert = n !== i; });
      marquer();
    };
    const marquer = () => {
      dos.forEach((b, n) => n === actif ? b.setAttribute('aria-current', 'true') : b.removeAttribute('aria-current'));
      nav?.querySelectorAll('[data-pas]').forEach(b => { b.disabled = +b.dataset.pas < 0 && actif === 0; });
    };
    const poser = () => {
      prevu = false;
      const p = piste.scrollLeft / pas;
      [...livres, ...suite].forEach((l, n) => {
        const d = n - p, loin = Math.min(Math.max(d, 0), 4), passe = Math.min(Math.max(-d, 0), 1);
        l.style.setProperty('--ech', (1 - loin * .13).toFixed(4));
        l.style.setProperty('--d', (loin * pas * .09 + (loin > 0 ? Math.min(loin, 1) * pas * .16 : 0) - passe * pas * .5).toFixed(1));
        l.style.setProperty('--angle', (-20 - Math.min(loin, 1) * 16 + passe * 50).toFixed(2) + 'deg');
        l.style.setProperty('--op', (1 - passe).toFixed(3));
        l.style.setProperty('--rang', Math.round(Math.abs(d)));
        l.style.setProperty('--clic', passe > .6 ? 'none' : 'auto');
      });
      choisir(Math.max(0, Math.min(livres.length - 1, Math.round(p))));
    };
    piste.addEventListener('scroll', () => { if (!prevu) { prevu = true; requestAnimationFrame(poser); } }, { passive: true });
    addEventListener('resize', () => { const i = actif; mesurer(); piste.scrollLeft = i * pas; poser(); });

    /* Glisser à la souris ; le doigt et le pavé tactile défilent naturellement. */
    let depart = null, tire = false;
    piste.addEventListener('pointerdown', e => { if (e.pointerType === 'mouse' && e.button === 0) { depart = { x: e.clientX, s: piste.scrollLeft }; tire = false; } });
    addEventListener('pointermove', e => {
      if (!depart) return;
      const dx = e.clientX - depart.x;
      if (!tire && Math.abs(dx) > 6) { tire = true; piste.classList.add('tire'); }
      if (tire) piste.scrollLeft = depart.s - dx;
    });
    addEventListener('pointerup', e => {
      if (!depart) return;
      const dx = e.clientX - depart.x, i = Math.round(depart.s / pas);
      depart = null;
      if (!tire) return;
      const cible = Math.abs(dx) > pas * .5 ? Math.round(piste.scrollLeft / pas) : i + (Math.abs(dx) > 40 ? -Math.sign(dx) : 0);
      aller(cible);
      setTimeout(() => piste.classList.remove('tire'), doux ? 450 : 0);
    });
    piste.addEventListener('dragstart', e => e.preventDefault());
    piste.addEventListener('click', e => {
      const l = e.target.closest('.vitr-livre');
      if (tire) { e.preventDefault(); tire = false; return; }
      if (l && +l.dataset.i !== actif && !e.ctrlKey && !e.metaKey) { e.preventDefault(); aller(+l.dataset.i); }
    }, true);
    livres.forEach((l, n) => l.addEventListener('focus', () => { if (l.matches(':focus-visible')) aller(n); }));
    if (nav) {
      nav.hidden = false;
      nav.addEventListener('click', e => {
        const b = e.target.closest('button');
        if (b) aller(b.dataset.aller !== undefined ? +b.dataset.aller : (actif + +b.dataset.pas) % livres.length);
      });
      nav.addEventListener('keydown', e => {
        const s = { ArrowLeft: -1, ArrowRight: 1 }[e.key];
        if (s) { e.preventDefault(); aller(actif + s); }
      });
    }
    mesurer(); marquer(); poser();
    addEventListener('load', () => { mesurer(); poser(); });
  }

  /* Étagère de l'accueil : un premier clic sort le livre, un second ouvre sa page. */
  const rang = document.getElementById('etagere');
  if (rang) {
    const etag = rang.closest('.etag'), livres = [...rang.children], fiches = [...etag.querySelectorAll('[data-fiche]')];
    const sortir = i => {
      livres.forEach((l, n) => l.classList.toggle('on', n === i));
      fiches.forEach((f, n) => { f.classList.toggle('on', n === i); f.inert = n !== i; });
      ['--fond', '--encre', '--vif'].forEach(v => etag.style.setProperty(v, livres[i].style.getPropertyValue(v)));
      if (rang.scrollWidth > rang.clientWidth) {   // téléphone : le livre sorti reste au milieu de l'écran
        setTimeout(() => rang.scrollTo({ left: livres[i].offsetLeft - (rang.clientWidth - livres[i].offsetWidth) / 2, behavior: doux ? 'smooth' : 'auto' }), doux ? 420 : 0);
      }
    };
    etag.classList.add('pret');
    rang.addEventListener('click', e => {
      const l = e.target.closest('.etag-livre');
      if (l && !l.classList.contains('on') && !e.ctrlKey && !e.metaKey) { e.preventDefault(); e.stopPropagation(); sortir(+l.dataset.i); }
    });
    rang.addEventListener('keydown', e => {
      const s = { ArrowLeft: -1, ArrowRight: 1 }[e.key], i = livres.indexOf(document.activeElement) + (s || 0);
      if (s && livres[i]) { e.preventDefault(); livres[i].focus(); sortir(i); }
    });
    rang.addEventListener('dragstart', e => e.preventDefault());
    /* Le premier livre sort de l'étagère quand la section arrive à l'écran. */
    if (doux && 'IntersectionObserver' in window) {
      const io = new IntersectionObserver(v => { if (v[0].isIntersecting) { io.disconnect(); if (!rang.querySelector('.on')) sortir(0); } }, { threshold: .45 });
      io.observe(rang);
    } else sortir(0);
  }

  /* Livre à tourner */
  const objet = document.getElementById('objet');
  if (objet && doux) {
    const vol = objet.querySelector('.vol'), tete = objet.closest('.fl-tete');
    const regler = (y, x) => { vol.style.setProperty('--ry', y.toFixed(1) + 'deg'); vol.style.setProperty('--rx', x.toFixed(1) + 'deg'); };
    let prise = null, y0 = -24;
    tete.addEventListener('pointermove', e => {
      if (e.pointerType !== 'mouse' && !prise) return;
      objet.classList.add('vif');
      if (prise) { y0 = Math.max(-62, Math.min(62, prise.y + (e.clientX - prise.x) * .4)); return regler(y0, 0); }
      const r = tete.getBoundingClientRect();
      regler(-24 + (e.clientX - r.left - r.width * .5) / r.width * 44, (e.clientY - r.top - r.height / 2) / r.height * -10);
    });
    objet.addEventListener('pointerdown', e => { prise = { x: e.clientX, y: parseFloat(vol.style.getPropertyValue('--ry')) || -24 }; e.target.releasePointerCapture?.(e.pointerId); });
    addEventListener('pointerup', () => { prise = null; });
    addEventListener('pointercancel', () => { prise = null; });
    tete.addEventListener('pointerleave', () => { objet.classList.remove('vif'); regler(-24, 0); });
    objet.addEventListener('dragstart', e => e.preventDefault());
  }

  /* Barre d'achat sur téléphone : visible tant que ni le bouton du haut ni le formulaire ne le sont. */
  const barre = document.getElementById('barre'), achat = document.getElementById('acheter');
  if (barre && achat && 'IntersectionObserver' in window) {
    const vus = new Set(), bouton = document.querySelector('.fl-act');
    const io = new IntersectionObserver(l => { l.forEach(x => x.isIntersecting ? vus.add(x.target) : vus.delete(x.target)); barre.hidden = vus.size > 0; });
    [bouton, achat].forEach(x => x && io.observe(x));
  }
})();
