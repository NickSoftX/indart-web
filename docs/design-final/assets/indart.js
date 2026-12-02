/* INDART — interacțiuni prototip final (vanilla, fără dependențe) */
(function () {
  const RU = document.documentElement.lang === 'ru';
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => [...r.querySelectorAll(s)];

  /* meniu mobil */
  const burger = $('.burger'), drawer = $('.drawer');
  if (burger && drawer) {
    burger.addEventListener('click', () => {
      const open = burger.getAttribute('aria-expanded') !== 'true';
      burger.setAttribute('aria-expanded', open);
      drawer.classList.toggle('is-open', open);
      document.body.classList.toggle('is-locked', open);
    });
    document.addEventListener('keydown', e => { if (e.key === 'Escape' && drawer.classList.contains('is-open')) burger.click(); });
  }

  /* apariție la scroll */
  const io = 'IntersectionObserver' in window ? new IntersectionObserver(es => es.forEach(e => {
    if (e.isIntersecting) { e.target.classList.add('is-in'); io.unobserve(e.target); }
  }), { rootMargin: '0px 0px -8% 0px' }) : null;
  $$('.reveal').forEach(el => io ? io.observe(el) : el.classList.add('is-in'));

  /* taburi catalog (filtrare fără reîncărcare) */
  $$('[data-tabs]').forEach(tabs => {
    const grid = $(tabs.dataset.tabs);
    const btns = $$('button', tabs);
    const count = $('[data-count]');
    const apply = key => {
      let n = 0;
      btns.forEach(b => b.setAttribute('aria-selected', b.dataset.filter === key));
      $$('[data-cat]', grid).forEach(it => {
        const show = key === 'all' || it.dataset.cat.split(' ').includes(key);
        it.hidden = !show; if (show) n++;
      });
      const empty = $('.empty', grid);
      if (empty) empty.hidden = n > 0;
      if (count) count.textContent = n + (RU ? (n % 10 === 1 && n % 100 !== 11 ? ' модель' : (n % 10 >= 2 && n % 10 <= 4 && (n % 100 < 12 || n % 100 > 14)) ? ' модели' : ' моделей') : (n === 1 ? ' model' : ' modele'));
    };
    btns.forEach(b => b.addEventListener('click', () => apply(b.dataset.filter)));
    apply((btns.find(b => b.getAttribute('aria-selected') === 'true') || btns[0]).dataset.filter);
  });

  /* galerie produs */
  $$('[data-gallery]').forEach(g => {
    const main = $('.gallery__main img', g), thumbs = $$('.gallery__thumbs button', g), cnt = $('.gallery__count', g);
    let i = 0;
    const go = n => {
      i = (n + thumbs.length) % thumbs.length;
      const t = thumbs[i], im = $('img', t);
      main.src = t.dataset.full || im.src; main.alt = im.alt;
      thumbs.forEach((b, k) => b.setAttribute('aria-current', k === i));
      if (cnt) cnt.textContent = (i + 1) + ' / ' + thumbs.length;
    };
    thumbs.forEach((b, k) => b.addEventListener('click', () => go(k)));
    $('[data-prev]', g)?.addEventListener('click', () => go(i - 1));
    $('[data-next]', g)?.addEventListener('click', () => go(i + 1));
    go(0);
  });

  /* opțiuni (dimensiune / țesătură) */
  $$('[data-choice]').forEach(group => {
    const out = $(group.dataset.choice);
    $$('button', group).forEach(b => b.addEventListener('click', () => {
      $$('button', group).forEach(x => x.setAttribute('aria-pressed', x === b));
      if (out) out.textContent = b.dataset.label || b.textContent.trim();
      if (b.dataset.price) { const p = $('[data-price]'); if (p) p.textContent = b.dataset.price; }
    }));
  });

  /* configurații bucătărie: un singur panou deschis + imaginea aferentă */
  $$('[data-layouts]').forEach(box => {
    const img = $('[data-layout-img]', box), items = $$('details', box);
    items.forEach(d => d.addEventListener('toggle', () => {
      if (!d.open) return;
      items.forEach(x => { if (x !== d) x.open = false; });
      if (img && d.dataset.img) img.src = d.dataset.img;
    }));
  });


  /* variante produs: chips + slider sincronizate (preț, preț vechi, fotografie) */
  const vcards = $$('[data-v]');
  if (vcards.length) {
    const pick = v => {
      const src = vcards.find(x => x.classList.contains('variant') && x.dataset.v === v) || vcards.find(x => x.dataset.v === v);
      if (!src) return;
      $$('[data-v]').forEach(x => {
        const on = x.dataset.v === v;
        if (x.classList.contains('variant')) x.setAttribute('aria-current', on);
        else x.setAttribute('aria-pressed', on);
      });
      const pr = $('[data-price]'), old = $('[data-old]'), lab = $('#o-size');
      if (pr) pr.textContent = src.dataset.price;
      if (old) old.textContent = src.dataset.old || '';
      if (lab) lab.textContent = src.dataset.label;
      const main = $('.gallery__main img');
      if (main && src.dataset.img) main.src = src.dataset.img;
    };
    document.addEventListener('click', e => {
      const b = e.target.closest('[data-v-pick]'); if (!b) return;
      const v = b.closest('[data-v]').dataset.v; pick(v);
      if (b.dataset.vPick === 'scroll') $('.buy')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });
    const def = vcards.find(x => x.getAttribute('aria-pressed') === 'true' || x.getAttribute('aria-current') === 'true');
    if (def) pick(def.dataset.v);
  }
  $$('[data-vslider]').forEach(sl => {
    const tr = $('.vslider__track', sl);
    $$('[data-vs]', sl.closest('section')).forEach(b => b.addEventListener('click', () => tr.scrollBy({ left: (b.dataset.vs === 'next' ? 1 : -1) * tr.clientWidth / 1.5, behavior: 'smooth' })));
  });

  /* taburi cu panouri (Plată / Livrare / Montare) */
  $$('[data-ptabs]').forEach(box => {
    const tabs = $$('[role=tab]', box);
    tabs.forEach(t => t.addEventListener('click', () => {
      tabs.forEach(x => { const on = x === t; x.setAttribute('aria-selected', on); $('#' + x.getAttribute('aria-controls')).hidden = !on; });
    }));
  });


  /* video Principala: sursă după lățime, pornește doar când e vizibil, buton pauză (WCAG 2.2.2) */
  $$('[data-film]').forEach(box => {
    const v = $('video', box), btn = $('.film__toggle', box);
    const w = window.innerWidth * Math.min(window.devicePixelRatio || 1, 2);
    v.src = w <= 900 ? v.dataset.mobile : (w <= 1600 ? v.dataset.laptop : v.dataset.desktop);
    const reduce = matchMedia('(prefers-reduced-motion: reduce)').matches;
    let userPaused = reduce;
    const sync = () => { const p = v.paused; btn.textContent = p ? '▶' : '❚❚'; btn.setAttribute('aria-label', p ? btn.dataset.play : btn.dataset.pause); };
    btn.addEventListener('click', () => { if (v.paused) { userPaused = false; v.play(); } else { userPaused = true; v.pause(); } });
    v.addEventListener('play', sync); v.addEventListener('pause', sync); sync();
    if ('IntersectionObserver' in window) new IntersectionObserver(es => es.forEach(e => {
      if (e.isIntersecting && !userPaused) v.play().catch(() => {}); else if (!e.isIntersecting) v.pause();
    }), { threshold: .25 }).observe(box);
  });

  /* portofoliu: filtre */
  $$('[data-filters]').forEach(f => {
    const grid = $(f.dataset.filters);
    $$('button', f).forEach(b => b.addEventListener('click', () => {
      $$('button', f).forEach(x => x.setAttribute('aria-pressed', x === b));
      $$('[data-type]', grid).forEach(it => it.hidden = !(b.dataset.filter === 'all' || it.dataset.type === b.dataset.filter));
    }));
  });

  /* lightbox */
  const lb = $('.lightbox');
  if (lb) {
    let list = [], idx = 0;
    const img = $('img', lb), cap = $('.lightbox__cap', lb);
    const show = n => { idx = (n + list.length) % list.length; const el = list[idx]; img.src = el.dataset.full || $('img', el).src; img.alt = $('img', el).alt; cap.textContent = el.dataset.caption || $('img', el).alt; };
    const open = (els, n) => { list = els; show(n); lb.classList.add('is-open'); document.body.classList.add('is-locked'); $('.lightbox__close', lb).focus(); };
    const close = () => { lb.classList.remove('is-open'); document.body.classList.remove('is-locked'); };
    document.addEventListener('click', e => {
      const t = e.target.closest('[data-zoom]'); if (!t) return;
      e.preventDefault();
      const els = $$('[data-zoom]', t.closest('[data-zoom-group]') || document).filter(x => !x.closest('[hidden]'));
      open(els, els.indexOf(t));
    });
    $('.lightbox__close', lb).addEventListener('click', close);
    $('.lightbox__prev', lb).addEventListener('click', () => show(idx - 1));
    $('.lightbox__next', lb).addEventListener('click', () => show(idx + 1));
    lb.addEventListener('click', e => { if (e.target === lb) close(); });
    document.addEventListener('keydown', e => {
      if (!lb.classList.contains('is-open')) return;
      if (e.key === 'Escape') close(); if (e.key === 'ArrowLeft') show(idx - 1); if (e.key === 'ArrowRight') show(idx + 1);
    });
  }

  /* formulare: validare + toast (în Drupal: Webform AJAX) */
  const toast = $('.toast');
  $$('form[data-lead]').forEach(f => {
    f.addEventListener('submit', e => {
      e.preventDefault();
      let ok = true;
      $$('[required]', f).forEach(inp => {
        const field = inp.closest('.field') || inp.closest('.check');
        const bad = inp.type === 'checkbox' ? !inp.checked : !inp.value.trim();
        if (field) field.classList.toggle('has-error', bad);
        if (bad && ok) { inp.focus(); ok = false; }
      });
      if (!ok) return;
      f.reset();
      if (toast) {
        toast.textContent = f.dataset.lead || (RU ? 'Спасибо! Мы свяжемся с вами в течение рабочего дня.' : 'Mulțumim! Te contactăm în cel mult o zi lucrătoare.');
        toast.classList.add('is-on');
        setTimeout(() => toast.classList.remove('is-on'), 4200);
      }
    });
    f.addEventListener('input', e => e.target.closest('.has-error')?.classList.remove('has-error'));
  });

  /* butoane mesagerie */
  const mf = $('.msg-float');
  mf && $('.msg-float__btn', mf).addEventListener('click', () => {
    const o = mf.classList.toggle('is-open');
    $('.msg-float__btn', mf).setAttribute('aria-expanded', o);
  });

  /* bara de prototip */
  const pr = $('.proto');
  pr && $('button', pr).addEventListener('click', () => pr.classList.toggle('is-open'));
})();
