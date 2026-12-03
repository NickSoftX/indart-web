#!/usr/bin/env node
/**
 * sitemap-audit: crawls every URL of /sitemap.xml and fails on pages that a
 * visitor or a search engine would call empty or broken.
 *
 *   node sitemap-audit.mjs --base https://indart-web.softx.pro [--list] [--min-desc 50]
 *
 * A URL fails when any of these is true:
 *   - the status is not 200, or it redirects (a sitemap must hold canonical URLs);
 *   - <main> has no [data-ds] section (blank page);
 *   - the page prints "Postat de" / "Submitted by" / "Отправлено" (node byline leaked);
 *   - the meta description is missing or shorter than --min-desc characters (default 50);
 *   - the robots meta says noindex;
 *   - the <title> is empty, or <link rel="canonical"> differs from the sitemap URL;
 *   - a sentence end is glued to the next sentence ("sertare.Producție") in the meta
 *     description, og:description, JSON-LD description or the visible text of <main>;
 *   - an <img> has no alt, a technical alt ("USP icon 0", "Category card", "[CONTENT]", a file
 *     name, English words on RO/RU pages, Romanian on RU pages), or an empty alt while it is
 *     content (decorative = inside a control with aria-label/text, a <figure> with figcaption,
 *     role="presentation" or aria-hidden);
 *   - on a product page, sizes that differ do not have increasing prices, or the "de la" price of
 *     a category card differs from the cheapest variant of that product;
 *   - a gallery/interior/variant image of one product also appears on another product
 *     (matched by the 32-hex image id; intentional exceptions: shared-images.json).
 * Exit code 1 on any failure.
 */
import fs from 'node:fs';
import process from 'node:process';

const args = Object.fromEntries(process.argv.slice(2).reduce((a, v, i, all) => {
  if (v.startsWith('--')) a.push([v.slice(2), all[i + 1] && !all[i + 1].startsWith('--') ? all[i + 1] : true]);
  return a;
}, []));
const base = String(args.base || 'https://indart-web.softx.pro').replace(/\/$/, '');
const minDesc = Number(args['min-desc'] || 50);
const concurrency = Number(args.concurrency || 6);
if (/ddev\.site/.test(base)) process.env.NODE_TLS_REJECT_UNAUTHORIZED = '0';

const BYLINE = /Postat de|Submitted by|Отправлено|Опубликовано пользователем|\(neverificat\)|\(не проверен/i;

const GLUE = /[a-zăâîșțа-яё][.!?][A-ZĂÂÎȘȚА-ЯЁ]/u;
// Returns the offending word when a sentence end is glued to the next sentence.
// Tokens that look like URLs, domains or e-mail addresses are ignored.
const gluedWord = (text) => {
  for (const word of text.split(/\s+/)) {
    if (GLUE.test(word) && !/:\/\/|@|^www\.|\.(md|com|ru|ro|eu)\b/i.test(word)) return word;
  }
  return null;
};
// Block boundaries become a space, so only a real text-node glue is reported.
const visibleText = (html) => html
  .replace(/<(script|style|template|noscript)[\s\S]*?<\/\1>/gi, ' ')
  .replace(/<[^>]*>/g, ' ');

const decode = (s) => s.replace(/&amp;/g, '&').replace(/&quot;/g, '"').replace(/&#0?39;/g, "'").replace(/&lt;/g, '<').replace(/&gt;/g, '>');
const metaContent = (html, name) => {
  for (const m of html.matchAll(/<meta\s[^>]*>/gi)) {
    const tag = m[0];
    if (new RegExp(`name=["']${name}["']`, 'i').test(tag)) {
      const c = tag.match(/content=("([^"]*)"|'([^']*)')/i);
      return c ? decode(c[2] ?? c[3] ?? '').trim() : '';
    }
  }
  return null;
};

// ---- images -------------------------------------------------------------------------------
const TECH_ALT = [
  /^\[.*\]$/, /\b(usp|why-us)\b/i, /\bicon\b/i, /\bposter\b/i, /\bplaceholder\b/i, /\bthumb(nail)?\b/i,
  /\bcategory card\b/i, /\bhero\b/i, /\.(jpe?g|png|webp|avif|svg|gif)\b/i, /\b[0-9a-f]{12,}\b/i,
  /^(image|img|photo|picture|untitled)\s*\d*$/i,
];
const EN_ALT = /\b(card|image|photo|picture|front view|side view|bedroom|living room|kitchen)\b/i;
const RO_ALT_ON_RU = /[ăâîșțĂÂÎȘȚ]|\b(proiect|vedere|pentru|dormitor|bucătărie|detaliu|în interior)\b/i;

// Is the empty-alt image at `index` decorative? Looks at the innermost enclosing link, button or figure.
function isDecorative(html, index, tag) {
  if (/\s(role=["']presentation["']|aria-hidden=["']true["'])/i.test(tag)) return true;
  const stack = [];
  const re = /<(\/?)(a|button|figure)\b([^>]*)>/gi;
  re.lastIndex = 0;
  for (let m; (m = re.exec(html)) && m.index < index;) {
    if (m[1]) { const i = stack.map((e) => e.name).lastIndexOf(m[2].toLowerCase()); if (i >= 0) stack.length = i; }
    else stack.push({ name: m[2].toLowerCase(), attrs: m[3], start: m.index });
  }
  for (const el of stack.reverse()) {
    if (/aria-hidden=["']true["']/i.test(el.attrs)) return true;
    const closeRe = new RegExp(`</${el.name}>`, 'i');
    const rest = html.slice(el.start);
    const end = rest.search(closeRe);
    const inner = end >= 0 ? rest.slice(0, end) : rest.slice(0, 2000);
    if (el.name === 'figure') return /<figcaption/i.test(inner);
    if (/aria-label=["'][^"']+["']/i.test(el.attrs)) return true;
    if (visibleText(inner.replace(/<img\b[^>]*>/gi, '')).trim() !== '') return true;
    return false;
  }
  return false;
}

function checkImages(url, html, problems) {
  const ru = /^\/ru(\/|$)/.test(new URL(url).pathname);
  const body = html.match(/<body[\s\S]*<\/body>/i)?.[0] ?? html;
  const seen = new Set();
  for (const m of body.matchAll(/<img\b[^>]*>/gi)) {
    const tag = m[0];
    const alt = tag.match(/\salt=("([^"]*)"|'([^']*)')/i);
    const label = (tag.match(/\ssrc=["']([^"']+)/i)?.[1] ?? '').replace(/^.*\//, '').replace(/\?.*$/, '').slice(0, 48);
    let msg = '';
    if (!alt) msg = `<img> without alt (${label})`;
    else {
      const text = decode(alt[2] ?? alt[3] ?? '').trim();
      if (text === '') {
        if (!isDecorative(body, m.index, tag)) msg = `content <img> with empty alt (${label})`;
      } else if (TECH_ALT.some((r) => r.test(text))) msg = `technical alt "${text}"`;
      else if (EN_ALT.test(text)) msg = `English alt "${text}"`;
      else if (ru && RO_ALT_ON_RU.test(text)) msg = `Romanian alt on RU page "${text}"`;
    }
    if (msg && !seen.has(msg)) { seen.add(msg); problems.push(msg); }
  }
}

// ---- product prices and gallery images ------------------------------------------------------
const products = [];   // { url, title, chips: [{ price, label, sku }], ids: Set }
const cards = [];      // { url, href, price }
const priceOf = (text) => Number(String(text).replace(/[^\d]/g, '')) || 0;
const sectionHtml = (html, name) => html.match(new RegExp(`<section[^>]*data-ds="${name}"[\\s\\S]*?</section>`, 'i'))?.[0] ?? '';

function collectCatalogData(url, html) {
  const path = new URL(url).pathname;
  if (/data-ds="gallery-buy"/.test(html)) {
    const chips = [...sectionHtml(html, 'gallery-buy').matchAll(/<button[^>]*data-v-pick[^>]*data-price="([^"]*)"[^>]*data-label="([^"]*)"[^>]*?(?:data-erp="([^"]*)")?/gi)]
      .map((m) => ({ price: priceOf(decode(m[1])), label: decode(m[2]), sku: decode(m[3] ?? '').trim() }));
    const title = decode((html.match(/<h1[^>]*>([\s\S]*?)<\/h1>/i)?.[1] ?? '').replace(/<[^>]*>/g, '').trim());
    const ids = new Set();
    // Gallery column of gallery-buy (not the fabric swatches in <aside>), variant cards and interior.
    const buy = sectionHtml(html, 'gallery-buy');
    const gallery = buy.slice(0, Math.max(buy.indexOf('<aside'), 0) || buy.length);
    for (const part of [gallery, sectionHtml(html, 'variants'), sectionHtml(html, 'interior')]) {
      for (const m of part.matchAll(/[0-9a-f]{32}/g)) ids.add(m[0]);
    }
    products.push({ url, path, title, chips, ids });
  }
  for (const m of html.matchAll(/<a\b[^>]*class="[^"]*\bds-product\b[^"]*"[^>]*href="([^"]+)"[^>]*>[\s\S]*?<\/a>/gi)) {
    const price = m[0].match(/<p class="ds-product__price">[^<]*<b>([^<]*)<\/b>/i)?.[1];
    if (price) cards.push({ url, href: decode(m[1]), price: priceOf(price) });
  }
}

function productProblems() {
  const out = [];
  const add = (url, msg) => out.push({ url, problems: [msg] });
  let allowed = {};
  try { allowed = JSON.parse(fs.readFileSync(new URL('./shared-images.json', import.meta.url), 'utf8')).ids ?? {}; } catch { /* no exceptions */ }

  const minByPath = new Map();
  for (const p of products) {
    const priced = p.chips.filter((c) => c.price > 0);
    const bySku = new Map();
    for (const chip of p.chips) {
      if (!chip.sku) continue;
      bySku.set(chip.sku, (bySku.get(chip.sku) || 0) + 1);
      const sizeMatch = chip.label.match(/(\d{2,4})\s*[×x]/u);
      const skuMatch = chip.sku.match(/(\d{2,4})([A-Za-z]+)?$/);
      if (sizeMatch && skuMatch) {
        const sizeRaw = Number(sizeMatch[1]);
        const skuRaw = Number(skuMatch[1]);
        const sizeNorm = sizeRaw >= 100 ? Math.round(sizeRaw / 10) : sizeRaw;
        const skuNorm = skuRaw >= 100 ? Math.round(skuRaw / 10) : skuRaw;
        if (sizeNorm > 0 && skuNorm > 0 && sizeNorm !== skuNorm) {
          add(p.url, `sku "${chip.sku}" does not match label "${chip.label}"`);
        }
      }
      const extraLabel = /\+\s*(ladă|ящик)/iu.test(chip.label);
      if (extraLabel && !/(?:L|PLUS)\b/i.test(chip.sku)) {
        add(p.url, `extra variant "${chip.label}" should use a dedicated SKU (got "${chip.sku}")`);
      }
    }
    for (const [sku, count] of bySku.entries()) {
      if (count > 1) {
        add(p.url, `sku "${sku}" is duplicated across variants`);
      }
    }
    if (priced.length) minByPath.set(p.path, Math.min(...priced.map((c) => c.price)));
    // Larger size, higher price: compare variants that differ in their first number; "+ …" extras are skipped.
    const sized = priced.filter((c) => !/\+/.test(c.label)).map((c) => ({ ...c, size: Number((c.label.match(/\d+(?:[.,]\d+)?/)?.[0] ?? '').replace(',', '.')) })).filter((c) => c.size > 0);
    const distinct = [...new Set(sized.map((c) => c.size))].sort((a, b) => a - b);
    if (distinct.length > 1) {
      const lowest = distinct.map((size) => Math.min(...sized.filter((c) => c.size === size).map((c) => c.price)));
      lowest.forEach((price, i) => {
        if (i > 0 && price <= lowest[i - 1]) add(p.url, `price does not grow with size: ${distinct[i - 1]} → ${distinct[i]} = ${lowest[i - 1]} → ${price}`);
      });
    }
  }
  for (const c of cards) {
    const min = minByPath.get(c.href.replace(/^https?:\/\/[^/]+/, '').replace(/[?#].*$/, ''));
    if (min !== undefined && c.price !== min) add(c.url, `card "${c.href}" says de la ${c.price}, cheapest variant is ${min}`);
  }

  const owners = new Map();
  for (const p of products) {
    for (const id of p.ids) {
      if (!owners.has(id)) owners.set(id, new Map());
      owners.get(id).set(p.title.toLowerCase(), p.title);
    }
  }
  for (const p of products) {
    for (const id of p.ids) {
      const others = [...owners.get(id).values()].filter((t) => t.toLowerCase() !== p.title.toLowerCase());
      if (others.length && !(id in allowed)) add(p.url, `image ${id} also on ${others.join(', ')}`);
    }
  }
  return out;
}

async function get(url) {
  const ctl = new AbortController();
  const timer = setTimeout(() => ctl.abort(), 45000);
  try {
    const res = await fetch(url, { redirect: 'manual', signal: ctl.signal, headers: { 'user-agent': 'indart-sitemap-audit', 'cache-control': 'no-cache' } });
    return { status: res.status, location: res.headers.get('location'), body: res.status === 200 ? await res.text() : '' };
  } catch (e) {
    return { status: 0, location: null, body: '', error: String(e.message || e) };
  } finally {
    clearTimeout(timer);
  }
}

function audit(url, res) {
  const problems = [];
  if (res.status !== 200) {
    problems.push(res.status === 0 ? `fetch failed: ${res.error}` : `status ${res.status}${res.location ? ` → ${res.location}` : ''}`);
    return problems;
  }
  const html = res.body;
  const main = html.match(/<main[\s>][\s\S]*?<\/main>/i)?.[0] ?? '';
  if (!main) problems.push('no <main>');
  else if (!/\sdata-ds=/.test(main)) problems.push('no [data-ds] in main (blank page)');
  if (BYLINE.test(main || html)) problems.push('node byline ("Postat de" / "Submitted by") in page');
  const desc = metaContent(html, 'description');
  if (desc === null || desc === '') problems.push('meta description missing');
  else if (desc.length < minDesc) problems.push(`meta description ${desc.length} < ${minDesc} chars`);
  const robots = metaContent(html, 'robots');
  if (robots && /noindex/i.test(robots)) problems.push(`robots: ${robots}`);
  const title = html.match(/<title>([\s\S]*?)<\/title>/i)?.[1]?.trim() ?? '';
  if (!title) problems.push('empty <title>');
  const canonical = html.match(/<link\s[^>]*rel=["']canonical["'][^>]*>/i)?.[0]?.match(/href=["']([^"']+)["']/i)?.[1];
  if (canonical && decode(canonical).replace(/\/$/, '') !== url.replace(/\/$/, '')) problems.push(`canonical ${canonical} ≠ sitemap URL`);
  const ld = [...html.matchAll(/<script[^>]+application\/ld\+json[^>]*>([\s\S]*?)<\/script>/gi)].flatMap((m) => [...m[1].matchAll(/"description"\s*:\s*"((?:[^"\\]|\\.)*)"/g)].map((d) => { try { return JSON.parse(`"${d[1]}"`); } catch { return d[1]; } }));
  const sources = { 'meta description': desc, 'og:description': metaContent(html, 'og:description') ?? (html.match(/<meta[^>]+property=["']og:description["'][^>]+content=["']([^"']*)/i)?.[1] ?? ''), 'JSON-LD description': ld.join(' ') };
  for (const [label, text] of Object.entries(sources)) {
    const word = text ? gluedWord(decode(text)) : null;
    if (word) problems.push(`glued sentences in ${label}: "${word}"`);
  }
  const word = main ? gluedWord(decode(visibleText(main))) : null;
  if (word) problems.push(`glued sentences in page text: "${word}"`);
  checkImages(url, html, problems);
  collectCatalogData(url, html);
  return problems;
}

const index = await get(`${base}/sitemap.xml`);
if (index.status !== 200) {
  console.error(`sitemap.xml: status ${index.status}`);
  process.exit(1);
}
const urls = [...index.body.matchAll(/<loc>([^<]+)<\/loc>/g)].map((m) => decode(m[1]));
console.log(`${base}/sitemap.xml: ${urls.length} URLs`);
if (args.list) urls.forEach((u) => console.log(`  ${u}`));

const failures = [];
let cursor = 0;
await Promise.all(Array.from({ length: concurrency }, async () => {
  while (cursor < urls.length) {
    const url = urls[cursor++];
    const problems = audit(url, await get(url));
    if (problems.length) failures.push({ url, problems });
  }
}));

console.log(`catalog data: ${products.length} product pages, ${cards.length} "de la" cards, ${products.reduce((n, p) => n + p.chips.length, 0)} variants`);
for (const extra of productProblems()) {
  const existing = failures.find((f) => f.url === extra.url);
  if (existing) existing.problems.push(...extra.problems); else failures.push(extra);
}
failures.sort((a, b) => a.url.localeCompare(b.url));
for (const f of failures) console.log(`✗ ${f.url}\n    ${f.problems.join('\n    ')}`);
console.log(failures.length ? `\n✗ ${failures.length} of ${urls.length} URLs have problems` : `\n✓ ${urls.length} URLs, 0 problems`);
process.exit(failures.length ? 1 : 0);
