#!/usr/bin/env node
/**
 * pixel-diff: compară VIZUAL prototipul și Drupal, pixel cu pixel, pe fiecare secțiune.
 * Prinde tot ce scapă măsurătorilor: săgeți, bold, culori de cuvinte, linii, borduri,
 * altă rupere de rând, iconițe, imagini care nu umplu cadrul.
 *
 *   node pixel-diff.mjs --base https://indart-web.softx.pro --page home --vw 1440,390 --lang ro
 *
 * Pași: încarcă ambele pagini la aceeași lățime, oprește animațiile, ascunde <video>
 * (rămâne posterul), încarcă imaginile lazy, așteaptă fonturile; face screenshot la header,
 * la fiecare secțiune (ordinea din pages.json: prototip „main > *”, Drupal „main [data-ds]”
 * rădăcini, breadcrumb inclus) și la footer; compară cu pixelmatch (threshold 0.1).
 * Imaginile, video-ul și background-image sunt ascunse și înlocuite cu un contur magenta de aceeași
 * mărime: așa se compară exact layout-ul, textul, săgețile, liniile și culorile, fără zgomotul
 * de compresie al pozelor (AVIF/WebP vs JPEG), iar cadrul fiecărei imagini (poziție, mărime) tot contează.
 * O secțiune pică dacă: înălțimea diferă cu > 2px SAU > 8 pixeli diferă (--max-px).
 * Raport: report/pixel/index.html cu prototip | Drupal | diff (roșu) pentru fiecare secțiune.
 * Ieșire 1 la orice secțiune picată.
 */
import { chromium } from 'playwright';
import pixelmatch from 'pixelmatch';
import { PNG } from 'pngjs';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

const here = path.dirname(fileURLToPath(import.meta.url));
const repo = path.resolve(here, '..', '..');
const cfg = JSON.parse(fs.readFileSync(path.join(here, 'pages.json'), 'utf8'));
const args = Object.fromEntries(process.argv.slice(2).reduce((a, v, i, all) => {
  if (v.startsWith('--')) a.push([v.slice(2), all[i + 1] && !all[i + 1].startsWith('--') ? all[i + 1] : true]);
  return a;
}, []));
const base = String(args.base || 'https://indart-web.softx.pro').replace(/\/$/, '');
const pageKeys = args.page ? String(args.page).split(',') : Object.keys(cfg.pages).filter(k => !/TODO/.test(cfg.pages[k].path));
const widths = String(args.vw || '1440,1000,390').split(',').map(Number);
const langs = String(args.lang || 'ro,ru').split(',');
const MAX_PX = Number(args['max-px'] || 8);
const MAX_DH = 2;
const exe = args.chrome ? { executablePath: String(args.chrome) } : {};
const outDir = path.join(here, 'report', 'pixel');
fs.rmSync(outDir, { recursive: true, force: true });
fs.mkdirSync(outDir, { recursive: true });

const FREEZE = `*,*::before,*::after{transition:none!important;animation:none!important;caret-color:transparent!important;scroll-behavior:auto!important}
video,img,picture,svg image{visibility:hidden!important}
*{background-image:none!important}
img,video,picture{outline:2px solid #f0f!important;outline-offset:-2px}
.proto,.msg-float,.ds-msg-float,.toast,.ds-toast{display:none!important}`;

async function prepare(page) {
  await page.addStyleTag({ content: FREEZE });
  await page.evaluate(async () => {
    document.querySelectorAll('.reveal,[class*="reveal"]').forEach(e => e.classList.add('is-in', 'in'));
    document.querySelectorAll('img[loading="lazy"]').forEach(i => { i.loading = 'eager'; });
    for (let y = 0; y < document.documentElement.scrollHeight; y += innerHeight * 0.8) { scrollTo(0, y); await new Promise(r => setTimeout(r, 50)); }
    scrollTo(0, 0);
    await document.fonts.ready;
    await Promise.all([...document.images].map(i => i.complete ? 0 : new Promise(r => { i.onload = i.onerror = r; setTimeout(r, 8000); })));
  });
  await page.waitForLoadState('networkidle', { timeout: 15000 }).catch(() => {});
  await page.waitForTimeout(300);
}

async function regions(page, mainSel) {
  return page.evaluate(sel => {
    const roots = [...document.querySelectorAll(sel)].filter((e, _, all) => !all.some(o => o !== e && o.contains(e)));
    const crumbs = document.querySelector('ol.crumbs')?.closest('.wrap,.ds-wrap');
    const list = [];
    const header = document.querySelector('body > header, .ds-header, header');
    if (header) list.push(['header', header]);
    if (crumbs && !roots.some(r => r.contains(crumbs))) list.push(['crumbs', crumbs]);
    roots.forEach((r, i) => list.push(['s' + i, r]));
    const footer = document.querySelector('footer');
    if (footer) list.push(['footer', footer]);
    return list.map(([k, e]) => { const r = e.getBoundingClientRect(); return { k, x: 0, y: Math.round(r.top + scrollY), w: document.documentElement.clientWidth, h: Math.round(r.height) }; })
      .filter(r => r.h > 0);
  }, mainSel);
}

async function shot(page, r) {
  await page.bringToFront();
  const buf = await page.screenshot({ fullPage: true, timeout: 90000, animations: 'disabled', clip: { x: r.x, y: r.y, width: r.w, height: Math.max(1, r.h) } });
  return PNG.sync.read(buf);
}

function compare(a, b) {
  const w = Math.max(a.width, b.width), h = Math.max(a.height, b.height);
  const pad = img => { const p = new PNG({ width: w, height: h }); p.data.fill(255); PNG.bitblt(img, p, 0, 0, img.width, img.height, 0, 0); return p; };
  const A = pad(a), B = pad(b), D = new PNG({ width: w, height: h });
  const n = pixelmatch(A.data, B.data, D.data, w, h, { threshold: 0.1, includeAA: false, alpha: 0.2 });
  return { px: n, pct: (n / (w * h)) * 100, A, B, D };
}

const browser = await chromium.launch(exe);
const rows = []; let fails = 0;
for (const key of pageKeys) {
  const pg = cfg.pages[key];
  const names = ['header', 'crumbs', ...(pg.sections || []).filter(s => s !== 'crumbs'), 'footer'];
  for (const lang of langs) {
    const protoFile = path.join(repo, lang === 'ru' ? pg.protoRu : pg.proto);
    const url = base + (lang === 'ru' ? pg.pathRu : pg.path);
    if (!fs.existsSync(protoFile) || /TODO/.test(url)) continue;
    for (const vw of widths) {
      const ctx = await browser.newContext({ viewport: { width: vw, height: 900 }, deviceScaleFactor: 1, ignoreHTTPSErrors: true });
      if (args.offline) await ctx.route(/^https?:\/\/(?!localhost)/, r => r.abort());
      const a = await ctx.newPage(); await a.goto(pathToFileURL(protoFile).href); await prepare(a);
      const b = await ctx.newPage(); await b.goto(url + (url.includes('?') ? '&' : '?') + 'px=' + Date.now()); await prepare(b);
      const ra = await regions(a, cfg.protoSelector + (cfg.protoSkip ? `:not(${cfg.protoSkip})` : ''));
      const rb = await regions(b, args['drupal-selector'] || cfg.drupalSelector);
      const mapA = Object.fromEntries(ra.map((r, i) => [r.k, r])), mapB = Object.fromEntries(rb.map(r => [r.k, r]));
      // potrivire: header/crumbs/footer după cheie, secțiunile în ordine
      const secA = ra.filter(r => r.k.startsWith('s')), secB = rb.filter(r => r.k.startsWith('s'));
      const pairs = [];
      for (const k of ['header', 'crumbs']) if (mapA[k] || mapB[k]) pairs.push([k, mapA[k], mapB[k]]);
      for (let i = 0; i < Math.max(secA.length, secB.length); i++) pairs.push([(pg.sections || []).filter(s => s !== 'crumbs')[i] || 's' + i, secA[i], secB[i]]);
      pairs.push(['footer', mapA.footer, mapB.footer]);
      console.log(`${key} ${lang} ${vw}px`);
      for (const [name, A, B] of pairs) {
        const id = `${key}-${lang}-${vw}-${name}`.replace(/[^\w-]/g, '_');
        if (!A || !B) { fails++; rows.push({ id, name, key, lang, vw, err: !A ? 'lipsește în prototip' : 'lipsește în Drupal' }); console.log(`   ✗ ${name}: ${!A ? 'lipsește în prototip' : 'lipsește în Drupal'}`); continue; }
        const r = compare(await shot(a, A), await shot(b, B));
        const dh = B.h - A.h, bad = Math.abs(dh) > MAX_DH || r.px > MAX_PX;
        for (const [s, img] of [['a', r.A], ['b', r.B], ['d', r.D]]) fs.writeFileSync(path.join(outDir, `${id}-${s}.png`), PNG.sync.write(img));
        rows.push({ id, name, key, lang, vw, px: r.px, dh, bad });
        if (bad) fails++;
        console.log(`   ${bad ? '✗' : '✓'} ${name}: ${r.px} pixeli diferiți, înălțime ${A.h}→${B.h}`);
      }
      await ctx.close();
    }
  }
}
await browser.close();
fs.writeFileSync(path.join(outDir, 'index.html'), `<!doctype html><meta charset=utf-8><title>pixel-diff</title>
<style>body{font:13px system-ui;margin:20px}.r{margin:28px 0}.g{display:grid;grid-template-columns:1fr 1fr 1fr;gap:8px;align-items:start}img{width:100%;border:1px solid #ccc}.bad{color:#b3261e}.ok{color:#2a7}</style>
<p>Coloane: prototip | Drupal | diferențe (roșu). Pică: &gt;${MAX_PX} pixeli diferiți sau înălțime ±${MAX_DH}px.</p>
${rows.map(r => `<div class=r><h3 class=${r.bad || r.err ? 'bad' : 'ok'}>${r.key} ${r.lang} ${r.vw}px — ${r.name}: ${r.err || r.px + ' px · Δh ' + r.dh + 'px'}</h3>
${r.err ? '' : `<div class=g><img src="${r.id}-a.png"><img src="${r.id}-b.png"><img src="${r.id}-d.png"></div>`}</div>`).join('')}`);
console.log(fails ? `\n✗ ${fails} secțiuni diferite vizual. Raport: tools/compare-prototype/report/pixel/index.html` : '\n✓ Identic vizual cu prototipul.');
process.exit(fails ? 1 : 0);
