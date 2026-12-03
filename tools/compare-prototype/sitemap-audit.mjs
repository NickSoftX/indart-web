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
 *     description, og:description, JSON-LD description or the visible text of <main>.
 * Exit code 1 on any failure.
 */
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

failures.sort((a, b) => a.url.localeCompare(b.url));
for (const f of failures) console.log(`✗ ${f.url}\n    ${f.problems.join('\n    ')}`);
console.log(failures.length ? `\n✗ ${failures.length} of ${urls.length} URLs have problems` : `\n✓ ${urls.length} URLs, 0 problems`);
process.exit(failures.length ? 1 : 0);
