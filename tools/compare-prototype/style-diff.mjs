#!/usr/bin/env node
/**
 * style-diff: compară prototipul și Drupal ELEMENT CU ELEMENT, nu doar secțiunile.
 *
 *   node style-diff.mjs --base https://indart-web.softx.pro --page product --vw 1440,390 --lang ro
 *
 * Pentru fiecare element cu text (header, main, footer) găsește perechea după text
 * (normalizat: lowercase, spații, × = x) și compară stilul calculat și geometria:
 *   font-size, font-weight, letter-spacing, line-height, text-transform, color,
 *   x, lățime, distanța față de elementul anterior (spațiere verticală),
 *   la butoane/linkuri: înălțime, padding, background, border, border-radius,
 *   glife/iconițe: ::before/::after content, <svg> sau text de săgeată (↗ → ←).
 * Raportează și conținutul: text din prototip care lipsește în Drupal și text în plus.
 *
 * Toleranțe implicite stricte (px): font 0.5, x 2, lățime 4, spațiere 4, înălțime buton 2.
 * Ieșire 1 dacă există orice diferență. Raport: report/style-diff.html + style-diff.json.
 */
import { chromium } from 'playwright';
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
const pageKeys = args.page ? String(args.page).split(',') : Object.keys(cfg.pages).filter(k => !String(cfg.pages[k].path).startsWith('TODO'));
const widths = String(args.vw || '1440,1000,390').split(',').map(Number);
const langs = String(args.lang || 'ro,ru').split(',');
const TOL = { font: 0.5, x: 2, w: 4, gap: 4, btnH: 2, ls: 0.2, lh: 1 };
const exe = args.chrome ? { executablePath: String(args.chrome) } : {};

async function prepare(page) {
  await page.addStyleTag({ content: '*,*::before,*::after{transition:none!important;animation:none!important;scroll-behavior:auto!important}' });
  await page.evaluate(async () => {
    document.querySelectorAll('.reveal,[class*="reveal"]').forEach(e => e.classList.add('is-in', 'in'));
    document.querySelectorAll('img[loading="lazy"]').forEach(i => { i.loading = 'eager'; });
    for (let y = 0; y < document.documentElement.scrollHeight; y += innerHeight * 0.8) { scrollTo(0, y); await new Promise(r => setTimeout(r, 40)); }
    scrollTo(0, 0);
  });
  await page.waitForLoadState('networkidle', { timeout: 15000 }).catch(() => {});
  await page.addStyleTag({ content: '.proto,.msg-float,.ds-msg-float,.toast,.ds-toast{display:none!important}' });
}

function collect() {
  const norm = s => s.replace(/\s+/g, ' ').trim().toLowerCase().replace(/×/g, 'x');
  const zone = e => e.closest('header,.ds-header,.top,.ds-topbar') ? 'header' : e.closest('footer,.ds-footer') ? 'footer' : 'main';
  const out = [];
  let prevBottom = { header: 0, main: 0, footer: 0 };
  const els = [...document.querySelectorAll('body *')].filter(e => {
    if (e.closest('[hidden],.visually-hidden,.ds-drawer,.drawer,script,style,noscript,.proto')) return false;
    const r = e.getBoundingClientRect(); if (!r.width || !r.height) return false;
    const own = [...e.childNodes].filter(n => n.nodeType === 3).map(n => n.textContent).join('');
    return norm(own).length >= 1 || e.matches('a,button,input,select,textarea,svg,[class*="arrow"],[class*="circle"]');
  });
  for (const e of els) {
    const r = e.getBoundingClientRect(), c = getComputedStyle(e), z = zone(e);
    const own = norm([...e.childNodes].filter(n => n.nodeType === 3).map(n => n.textContent).join(''));
    const label = own || norm(e.getAttribute('aria-label') || e.getAttribute('placeholder') || e.getAttribute('name') || '');
    if (!label) continue;
    const before = getComputedStyle(e, '::before').content, after = getComputedStyle(e, '::after').content;
    const top = r.top + scrollY;
    out.push({
      key: z + '|' + label.slice(0, 60), z, tag: e.tagName.toLowerCase(), text: label.slice(0, 60),
      fs: parseFloat(c.fontSize), fw: c.fontWeight, ls: parseFloat(c.letterSpacing) || 0, lh: parseFloat(c.lineHeight) || 0,
      tt: c.textTransform, color: c.color, ff: c.fontFamily.split(',')[0].replace(/"/g, ''),
      x: Math.round(r.left), w: Math.round(r.width), h: Math.round(r.height), top: Math.round(top),
      gap: Math.round(top - prevBottom[z]),
      bg: c.backgroundColor, border: c.borderTopWidth + ' ' + c.borderTopStyle + ' ' + c.borderTopColor, radius: c.borderRadius,
      pad: [c.paddingTop, c.paddingRight, c.paddingBottom, c.paddingLeft].join(' '),
      glyph: [before, after].filter(v => v && v !== 'none' && v !== 'normal').join(' ') + (e.querySelector(':scope > svg') ? ' svg' : ''),
      interactive: e.matches('a,button,input,select,textarea,[role=tab]'),
    });
    prevBottom[z] = Math.max(prevBottom[z], r.bottom + scrollY);
  }
  return out;
}

function diff(P, D) {
  const used = new Set(), rows = [], missing = [];
  for (const p of P) {
    const i = D.findIndex((d, k) => !used.has(k) && d.key === p.key);
    if (i < 0) { missing.push(`${p.z}: "${p.text}"`); continue; }
    used.add(i); const d = D[i], m = [];
    const num = (n, t, f = v => v) => { if (Math.abs(p[n] - d[n]) > t) m.push(`${n} ${f(p[n])}→${f(d[n])}`); };
    num('fs', TOL.font); num('ls', TOL.ls); num('lh', TOL.lh); num('x', TOL.x); num('w', TOL.w);
    if (Math.abs(p.gap - d.gap) > TOL.gap && p.gap < 600) m.push(`spațiu deasupra ${p.gap}→${d.gap}`);
    for (const k of ['fw', 'tt', 'color', 'ff', 'glyph']) if (p[k] !== d[k]) m.push(`${k} ${p[k] || '∅'}→${d[k] || '∅'}`);
    if (p.interactive) {
      num('h', TOL.btnH);
      for (const k of ['bg', 'border', 'radius', 'pad']) if (p[k] !== d[k]) m.push(`${k} ${p[k]}→${d[k]}`);
    }
    if (m.length) rows.push({ where: p.z, el: `${p.tag} "${p.text}"`, diffs: m });
  }
  const extra = D.filter((d, k) => !used.has(k)).map(d => `${d.z}: "${d.text}"`);
  return { rows, missing, extra };
}

const browser = await chromium.launch(exe);
const report = []; let fail = 0;
for (const key of pageKeys) {
  const pg = cfg.pages[key];
  for (const lang of langs) {
    const protoFile = path.join(repo, lang === 'ru' ? pg.protoRu : pg.proto);
    const url = base + (lang === 'ru' ? pg.pathRu : pg.path);
    if (!fs.existsSync(protoFile) || /TODO/.test(url)) continue;
    for (const vw of widths) {
      const ctx = await browser.newContext({ viewport: { width: vw, height: 900 }, ignoreHTTPSErrors: true });
      const a = await ctx.newPage(); await a.goto(pathToFileURL(protoFile).href); await prepare(a);
      const b = await ctx.newPage(); await b.goto(url + (url.includes('?') ? '&' : '?') + 'sd=' + Date.now()); await prepare(b);
      const r = diff(await a.evaluate(collect), await b.evaluate(collect));
      const n = r.rows.length + r.missing.length + r.extra.length; fail += n;
      console.log(`${key} ${lang} ${vw}px — ${n ? n + ' diferențe' : 'identic'}`);
      r.rows.slice(0, 15).forEach(x => console.log(`   ✗ [${x.where}] ${x.el}: ${x.diffs.join('; ')}`));
      if (r.missing.length) console.log(`   ✗ lipsește în Drupal: ${r.missing.slice(0, 10).join(' | ')}`);
      if (r.extra.length) console.log(`   ✗ în plus în Drupal: ${r.extra.slice(0, 10).join(' | ')}`);
      report.push({ key, lang, vw, url, ...r });
      await ctx.close();
    }
  }
}
await browser.close();
const outDir = path.join(here, 'report'); fs.mkdirSync(outDir, { recursive: true });
fs.writeFileSync(path.join(outDir, 'style-diff.json'), JSON.stringify(report, null, 2));
const esc = s => String(s).replace(/[&<>]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;' }[c]));
fs.writeFileSync(path.join(outDir, 'style-diff.html'), `<!doctype html><meta charset=utf-8><title>style-diff</title>
<style>body{font:13px system-ui;margin:24px}h2{margin-top:32px}td{border-bottom:1px solid #ddd;padding:4px 8px;vertical-align:top}.ok{color:#2a7}</style>
${report.map(r => `<h2>${r.key} ${r.lang} ${r.vw}px <small>${esc(r.url)}</small></h2>
${r.rows.length + r.missing.length + r.extra.length === 0 ? '<p class=ok>identic</p>' : ''}
<table>${r.rows.map(x => `<tr><td>${x.where}</td><td>${esc(x.el)}</td><td>${esc(x.diffs.join('; '))}</td></tr>`).join('')}</table>
${r.missing.length ? `<p><b>Lipsește în Drupal:</b> ${esc(r.missing.join(' | '))}</p>` : ''}
${r.extra.length ? `<p><b>În plus în Drupal:</b> ${esc(r.extra.join(' | '))}</p>` : ''}`).join('')}`);
console.log(fail ? `\n✗ ${fail} diferențe. Raport: tools/compare-prototype/report/style-diff.html` : '\n✓ Identic cu prototipul.');
process.exit(fail ? 1 : 0);
