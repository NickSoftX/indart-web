#!/usr/bin/env node
/**
 * Compară paginile Drupal cu prototipul aprobat (docs/design-final), secțiune cu secțiune.
 *
 *   node compare.mjs --base https://indart-web.softx.pro --page home
 *   node compare.mjs --base https://indart-web.ddev.site --page home --vw 1440,390 --lang ro
 *
 * Pentru fiecare pagină × limbă × lățime măsoară, în prototip și în Drupal:
 *   - înălțimea fiecărei secțiuni, padding-ul de sus (până la primul text), x-ul primului text,
 *     mărimea titlului, culoarea de fundal;
 *   - imaginile: container .ds-media gol, neîncărcate, sau care nu umplu containerul;
 *   - scroll orizontal pe pagină.
 * Scrie tools/compare-prototype/report/index.html (capturi alăturate + tabel) și report.json.
 * Cod de ieșire 1 dacă există diferențe peste toleranță — agentul NU dă push până nu e 0.
 */
import { chromium } from 'playwright';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

const here = path.dirname(fileURLToPath(import.meta.url));
const repo = path.resolve(here, '..', '..');
const cfg = JSON.parse(fs.readFileSync(path.join(here, 'pages.json'), 'utf8'));

// ---------- argumente ----------
const args = Object.fromEntries(process.argv.slice(2).reduce((acc, a, i, all) => {
  if (a.startsWith('--')) acc.push([a.slice(2), all[i + 1] && !all[i + 1].startsWith('--') ? all[i + 1] : true]);
  return acc;
}, []));
const base = String(args.base || 'https://indart-web.softx.pro').replace(/\/$/, '');
const pageKeys = args.page ? String(args.page).split(',') : Object.keys(cfg.pages);
const widths = String(args.vw || '1440,1000,390').split(',').map(Number);
const langs = String(args.lang || 'ro,ru').split(',');
const TOL = {
  heightPct: Number(args['tol-height'] || 5),   // % din înălțimea prototipului
  heightPx: 24,                                 // sau minim 24px
  x: Number(args['tol-x'] || 6),                // poziția primului text
  padTop: Number(args['tol-pad'] || 12),        // padding până la primul text
  font: 2,                                      // mărimea titlului
};
const outDir = path.join(here, 'report');
fs.rmSync(outDir, { recursive: true, force: true });
fs.mkdirSync(path.join(outDir, 'img'), { recursive: true });

// ---------- măsurare în pagină ----------
async function prepare(page) {
  // forțează animațiile de apariție, încarcă imaginile lazy
  await page.addStyleTag({ content: '*,*::before,*::after{transition:none!important;animation:none!important}' });
  await page.evaluate(async () => {
    document.querySelectorAll('.reveal,[class*="reveal"]').forEach(e => e.classList.add('is-in'));
    document.querySelectorAll('img[loading="lazy"]').forEach(i => { i.loading = 'eager'; });
    const step = innerHeight * 0.8;
    for (let y = 0; y < document.documentElement.scrollHeight; y += step) { scrollTo(0, y); await new Promise(r => setTimeout(r, 60)); }
    scrollTo(0, 0);
  });
  await page.waitForLoadState('networkidle', { timeout: 20000 }).catch(() => {});
  await page.evaluate(() => Promise.all([...document.images].map(i => i.complete ? 0 : new Promise(r => { i.onload = i.onerror = r; setTimeout(r, 8000); }))));
  // ascunde elementele fixe (mesagerie, bara de prototip, toast) din capturi
  await page.addStyleTag({ content: '.proto,.msg-float,.ds-msg-float,.toast,.ds-toast,[class*="chaty"]{display:none!important}' });
}

async function measure(page, selector, skip) {
  return page.evaluate(([selector, skip]) => {
    const roots = [...document.querySelectorAll(selector)]
      .filter(e => !(skip && e.matches(skip)))
      .filter((e, _, all) => !all.some(o => o !== e && o.contains(e)));   // doar rădăcinile
    const firstText = el => {
      const w = document.createTreeWalker(el, NodeFilter.SHOW_TEXT, { acceptNode: n => n.textContent.trim() && n.parentElement.offsetParent !== null && getComputedStyle(n.parentElement).visibility !== 'hidden' ? 1 : 3 });
      const n = w.nextNode(); if (!n) return null;
      const r = document.createRange(); r.selectNodeContents(n); const b = r.getBoundingClientRect();
      return { x: b.left, y: b.top + scrollY, text: n.textContent.trim().slice(0, 40) };
    };
    const bg = el => { let e = el; while (e) { const c = getComputedStyle(e).backgroundColor; if (c && c !== 'rgba(0, 0, 0, 0)' && c !== 'transparent') return c; e = e.parentElement; } return 'rgb(255, 255, 255)'; };
    return {
      scrollW: document.documentElement.scrollWidth, innerW: innerWidth,
      totalH: document.documentElement.scrollHeight,
      sections: roots.map(el => {
        const r = el.getBoundingClientRect();
        const ft = firstText(el);
        const h = el.querySelector('h1,h2,h3');
        const imgs = [...el.querySelectorAll('img')].filter(i => i.offsetParent !== null || getComputedStyle(i).position === 'absolute');
        const emptyMedia = [...el.querySelectorAll('.ds-media')].filter(box => {
          const img = box.querySelector('img');
          return !img || !(img.getAttribute('src') || '').trim();
        }).length;
        const badImgs = [];
        for (const i of imgs) {
          const ib = i.getBoundingClientRect();
          if (ib.width < 2 || ib.height < 2) continue;
          if (!i.complete || !i.naturalWidth) { badImgs.push('neîncărcată: ' + (i.currentSrc || i.src).split('/').pop().slice(0, 50)); continue; }
          const box = i.closest('.ds-media,.media,figure,picture')?.parentElement?.closest('.ds-media,.media') || i.closest('.ds-media,.media');
          if (box) {
            const bb = box.getBoundingClientRect();
            const cov = (Math.min(ib.bottom, bb.bottom) - Math.max(ib.top, bb.top)) * (Math.min(ib.right, bb.right) - Math.max(ib.left, bb.left)) / (bb.width * bb.height || 1);
            if (cov < 0.95) badImgs.push(`nu umple containerul (${Math.round(cov * 100)}%): ` + (i.currentSrc || i.src).split('/').pop().slice(0, 40));
          }
        }
        const fields = [...el.querySelectorAll('.field input, .field select, .field textarea, .ds-field input, .ds-field select, .ds-field textarea')]
          .filter(i => i.type !== 'hidden' && i.type !== 'checkbox' && i.offsetParent !== null)
          .slice(0, 6)
          .map(i => {
            const box = i.getBoundingClientRect();
            const style = getComputedStyle(i);
            return { x: Math.round(box.left), y: Math.round(box.top + scrollY), w: Math.round(box.width), h: Math.round(box.height), bg: style.backgroundColor, radius: style.borderRadius };
          });
        return {
          tag: el.tagName.toLowerCase(), cls: (el.getAttribute('data-ds') || el.className || '').toString().split(' ').slice(0, 3).join('.'),
          top: Math.round(r.top + scrollY), h: Math.round(r.height), w: Math.round(r.width),
          padTop: ft ? Math.round(ft.y - (r.top + scrollY)) : null, x: ft ? Math.round(ft.x) : null, firstText: ft?.text || '',
          headFs: h ? parseFloat(getComputedStyle(h).fontSize) : null, bg: bg(el), imgs: imgs.length, emptyMedia, badImgs, fields,
        };
      }),
    };
  }, [selector, skip || null]);
}

async function shoot(page, sel, skip, idx, file) {
  const handles = await page.$$(sel);
  const roots = [];
  for (const hnd of handles) {
    const ok = await hnd.evaluate((e, [sel, skip]) => !(skip && e.matches(skip)) && ![...document.querySelectorAll(sel)].some(o => o !== e && o.contains(e)), [sel, skip || null]);
    if (ok) roots.push(hnd);
  }
  if (!roots[idx]) return false;
  try { await roots[idx].screenshot({ path: file, animations: 'disabled' }); return true; } catch { return false; }
}

// ---------- rulare ----------
const browser = await chromium.launch();
const results = [];
let failures = 0;
const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));

for (const key of pageKeys) {
  const p = cfg.pages[key];
  if (!p) { console.error(`Pagina "${key}" nu e în pages.json`); process.exit(2); }
  for (const lang of langs) {
    const protoFile = path.join(repo, lang === 'ru' ? p.protoRu : p.proto);
    const drupalUrl = base + (lang === 'ru' ? p.pathRu : p.path) + (/\?/.test(p.path) ? '&' : '?') + 'cmp=' + Date.now();
    for (const vw of widths) {
      const ctx = await browser.newContext({ viewport: { width: vw, height: 900 }, deviceScaleFactor: 1 });
      const pp = await ctx.newPage(); const dp = await ctx.newPage();
      await pp.goto(pathToFileURL(protoFile).href, { waitUntil: 'load' });
      await dp.goto(drupalUrl, { waitUntil: 'load', timeout: 60000 });
      await prepare(pp); await prepare(dp);
      const P = await measure(pp, cfg.protoSelector, p.protoSkip || cfg.protoSkip);
      const D = await measure(dp, p.drupalSelector || cfg.drupalSelector, p.drupalSkip);
      const run = { page: key, lang, vw, url: drupalUrl, proto: path.relative(repo, protoFile), issues: [], rows: [] };

      if (D.scrollW > D.innerW + 1) run.issues.push(`Scroll orizontal în Drupal: ${D.scrollW - D.innerW}px`);
      if (D.sections.length === 0) run.issues.push(`Nicio secțiune găsită în Drupal cu „${p.drupalSelector || cfg.drupalSelector}” — adaugă data-ds pe rădăcina fiecărei componente.`);
      if (D.sections.length !== P.sections.length) run.issues.push(`Număr de secțiuni diferit: prototip ${P.sections.length}, Drupal ${D.sections.length}`);

      const n = Math.max(P.sections.length, D.sections.length);
      for (let i = 0; i < n; i++) {
        const a = P.sections[i], b = D.sections[i];
        const name = p.sections?.[i] || `#${i + 1}`;
        const row = { i, name, proto: a, drupal: b, diffs: [] };
        if (!a || !b) { row.diffs.push(!a ? 'lipsește în prototip' : 'lipsește în Drupal'); }
        else {
          const tolH = Math.max(TOL.heightPx, a.h * TOL.heightPct / 100);
          if (Math.abs(a.h - b.h) > tolH) row.diffs.push(`înălțime ${b.h} vs ${a.h} (${b.h > a.h ? '+' : ''}${b.h - a.h}px)`);
          if (a.x != null && b.x != null && Math.abs(a.x - b.x) > TOL.x) row.diffs.push(`text la x=${b.x} vs ${a.x}`);
          if (a.padTop != null && b.padTop != null && Math.abs(a.padTop - b.padTop) > TOL.padTop) row.diffs.push(`spațiu până la primul text ${b.padTop} vs ${a.padTop}`);
          if (a.headFs && b.headFs && Math.abs(a.headFs - b.headFs) > TOL.font) row.diffs.push(`titlu ${b.headFs}px vs ${a.headFs}px`);
          if (a.bg !== b.bg) row.diffs.push(`fundal ${b.bg} vs ${a.bg}`);
          if (b.imgs < a.imgs) row.diffs.push(`imagini ${b.imgs} vs ${a.imgs}`);
          if (b.emptyMedia) row.diffs.push(b.emptyMedia === 1 ? 'container imagine gol' : `containere imagine goale ×${b.emptyMedia}`);
          b.badImgs.forEach(m => row.diffs.push('imagine ' + m));
          const fields = Math.min(a.fields?.length || 0, b.fields?.length || 0);
          for (let f = 0; f < fields; f++) {
            const pf = a.fields[f], df = b.fields[f];
            if (f < 2 && Math.abs(pf.w - df.w) > 14) row.diffs.push(`câmp ${f + 1} lățime ${df.w} vs ${pf.w}`);
            if (f < 2 && Math.abs(pf.h - df.h) > 8) row.diffs.push(`câmp ${f + 1} înălțime ${df.h} vs ${pf.h}`);
            if (pf.radius !== df.radius) row.diffs.push(`câmp ${f + 1} radius ${df.radius} vs ${pf.radius}`);
            if (pf.bg !== df.bg) row.diffs.push(`câmp ${f + 1} fundal ${df.bg} vs ${pf.bg}`);
            if (f === 1 && Math.abs(pf.y - a.fields[0].y) < 8 && Math.abs(df.y - b.fields[0].y) > 20) {
              row.diffs.push('Nume și Telefon nu stau pe același rând');
            }
          }
        }
        const tag = `${key}-${lang}-${vw}-${String(i + 1).padStart(2, '0')}`;
        row.pImg = (await shoot(pp, cfg.protoSelector, p.protoSkip || cfg.protoSkip, i, path.join(outDir, 'img', tag + '-p.png'))) ? `img/${tag}-p.png` : null;
        row.dImg = (await shoot(dp, p.drupalSelector || cfg.drupalSelector, p.drupalSkip, i, path.join(outDir, 'img', tag + '-d.png'))) ? `img/${tag}-d.png` : null;
        if (row.diffs.length) failures++;
        run.rows.push(row);
      }
      if (vw === 1440 || vw === 390) {
        const pFile = path.join(outDir, 'img', `${key}-${lang}-${vw}-page-p.png`);
        const dFile = path.join(outDir, 'img', `${key}-${lang}-${vw}-page-d.png`);
        await pp.screenshot({ path: pFile, fullPage: true }).catch(() => {});
        await dp.screenshot({ path: dFile, fullPage: true }).catch(() => {});
        run.pageShot = { p: `img/${key}-${lang}-${vw}-page-p.png`, d: `img/${key}-${lang}-${vw}-page-d.png` };
      }
      failures += run.issues.length;
      results.push(run);
      const bad = run.rows.filter(r => r.diffs.length).length;
      console.log(`${key} ${lang} ${vw}px — ${run.issues.length + bad ? `${run.issues.length + bad} probleme` : 'OK'}`);
      run.issues.forEach(m => console.log('   ! ' + m));
      run.rows.filter(r => r.diffs.length).forEach(r => console.log(`   ✗ ${String(r.i + 1).padStart(2)} ${r.name}: ${r.diffs.join('; ')}`));
      await ctx.close();
    }
  }
}
await browser.close();

// ---------- raport ----------
fs.writeFileSync(path.join(outDir, 'report.json'), JSON.stringify(results, null, 2));
const html = `<!doctype html><html lang="ro"><meta charset="utf-8"><title>Prototip vs Drupal</title>
<style>body{font:14px/1.5 system-ui,sans-serif;margin:0;padding:24px;background:#f3f4f2;color:#111}h2{margin:40px 0 8px}
.ok{color:#2e7d32}.bad{color:#b3261e}table{border-collapse:collapse;width:100%;background:#fff}td,th{border:1px solid #dce1d9;padding:8px;vertical-align:top;text-align:left}
.pair{display:grid;grid-template-columns:1fr 1fr;gap:8px}.pair img{width:100%;border:1px solid #ccc;background:#fff}.pair p{margin:0 0 4px;font-size:12px;color:#555}
details{margin:6px 0}summary{cursor:pointer}</style>
<h1>Prototip vs Drupal</h1><p>${esc(base)} · ${new Date().toLocaleString('ro-RO')} · toleranțe: înălțime ±${TOL.heightPct}% (min ${TOL.heightPx}px), x ±${TOL.x}px, spațiu sus ±${TOL.padTop}px, titlu ±${TOL.font}px</p>
${results.map(r => `<h2>${esc(r.page)} · ${r.lang.toUpperCase()} · ${r.vw}px <span class="${r.issues.length || r.rows.some(x => x.diffs.length) ? 'bad' : 'ok'}">${r.issues.length || r.rows.some(x => x.diffs.length) ? '✗' : '✓'}</span></h2>
<p><a href="${esc(r.url)}">${esc(r.url)}</a> ↔ ${esc(r.proto)}</p>${r.pageShot ? `<div class="pair"><div><p>prototip, pagină</p><img src="${r.pageShot.p}" loading="lazy"></div><div><p>Drupal, pagină</p><img src="${r.pageShot.d}" loading="lazy"></div></div>` : ''}${r.issues.map(m => `<p class="bad">! ${esc(m)}</p>`).join('')}
<table><tr><th>#</th><th>Secțiune</th><th>Prototip</th><th>Drupal</th><th>Diferențe</th></tr>
${r.rows.map(x => `<tr><td>${x.i + 1}</td><td>${esc(x.name)}<br><small>${esc(x.drupal?.cls || '')}</small></td>
<td>${x.proto ? `h ${x.proto.h} · x ${x.proto.x} · sus ${x.proto.padTop}` : '—'}</td><td>${x.drupal ? `h ${x.drupal.h} · x ${x.drupal.x} · sus ${x.drupal.padTop}` : '—'}</td>
<td class="${x.diffs.length ? 'bad' : 'ok'}">${x.diffs.length ? x.diffs.map(esc).join('<br>') : 'OK'}
${x.pImg || x.dImg ? `<details${x.diffs.length ? ' open' : ''}><summary>capturi</summary><div class="pair"><div><p>prototip</p>${x.pImg ? `<img src="${x.pImg}" loading="lazy">` : '—'}</div><div><p>Drupal</p>${x.dImg ? `<img src="${x.dImg}" loading="lazy">` : '—'}</div></div></details>` : ''}</td></tr>`).join('')}
</table>`).join('')}`;
fs.writeFileSync(path.join(outDir, 'index.html'), html);
console.log(`\nRaport: ${path.relative(process.cwd(), path.join(outDir, 'index.html'))}`);
console.log(failures ? `\n✗ ${failures} diferențe peste toleranță — NU da push.` : '\n✓ Totul în toleranță.');
process.exit(failures ? 1 : 0);
