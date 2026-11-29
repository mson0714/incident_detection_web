/* Assembles public/landing/index.html — the Airscope home page — from the
   untouched template in ./source/kage.html plus the fragments in ./frag.
   The template itself is never modified.

     npm run landing:build      (= node resources/landing/build.mjs)

   Any edit that no longer matches the source is reported and the build exits
   non-zero, so a changed template cannot be half-applied. */
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

const SP = path.dirname(fileURLToPath(import.meta.url));
const OUT = path.resolve(SP, '..', '..', 'public', 'landing', 'index.html');
/* where the finished page finds its neighbours, and where the dashboard lives:
   %ASSETS% and %APP% in frag/body.html stand for the last and first of these */
const URLS = { assets: '/landing/assets/', vendor: '/landing/vendor/', app: '/dashboard' };
const src = fs.readFileSync(path.join(SP, 'source', 'kage.html'), 'utf8');
const frag = n => fs.readFileSync(path.join(SP, 'frag', n), 'utf8');
const has = n => fs.existsSync(path.join(SP, 'frag', n));

let fails = 0;
function sub(s, from, to, all = false) {
  if (typeof from === 'string') {
    if (!s.includes(from)) { console.error('MISSING:', from.slice(0, 90).replace(/\n/g, '⏎')); fails++; return s; }
    return all ? s.split(from).join(to) : s.replace(from, () => to);
  }
  if (!from.test(s)) { console.error('MISSING (re):', String(from).slice(0, 90)); fails++; return s; }
  return s.replace(from, to);
}

/* ---- split the document into head / css / body / script ---------------- */
const iStyle = src.indexOf('<style>'), iStyleEnd = src.indexOf('</style>');
const iBody = src.indexOf('<body '), iScript = src.indexOf('<script src="secret-pathways-assets/three.min.js">');
let css = src.slice(iStyle + 7, iStyleEnd);
let script = src.slice(iScript);
script = sub(script, 'secret-pathways-assets/three.min.js', URLS.vendor + 'three.min.js');

/* ================================================================== CSS */
css = sub(css, /--ink:#05070a;[\s\S]*?--gold:#c9a24a;/, `--ink:#050810;          /* page black */
  --ink-2:#0a1019;        /* raised black */
  --bone:#e6edf6;         /* cool white of the wordmark */
  --bone-dim:#a9b6c6;
  --muted:#7a889c;
  --line:rgba(230,237,246,.13);
  --line-soft:rgba(230,237,246,.07);
  --accent:#ff8a1f;       /* signal amber — retoned by the host */
  --ember:#ffb454;
  --cyan:#35d0ff;`);
css = sub(css, 'var(--vermilion)', 'var(--accent)', true);
css = sub(css, /rgba\(223,231,224,/g, 'rgba(230,237,246,');
css = sub(css, /rgba\(224,35,28,/g, 'rgba(255,138,31,');
css = sub(css, /rgba\([2-5],[4-7],(?:6|8|9|10),/g, 'rgba(4,8,16,');
css = sub(css, /#05070a/g, '#050810');
css = sub(css, /#c2cdc5/g, '#c3cfdd');
css = sub(css, /#b4bfb7/g, '#b3c0d0');
css = sub(css, /#9aa5a0/g, '#9aa8b8');
css = sub(css, /#7d8781/g, '#7e8ba0');
css = sub(css, /#909b95/g, '#8f9cb0');
css = sub(css, /#8b958f/g, '#8c98ab');
css = sub(css, /#8f9a93/g, '#8f9bb0');
css = sub(css, /#79847e/g, '#7a869a');

/* type: Be Vietnam Pro carries the Vietnamese diacritics the subset Onest does not */
css = sub(css, `font-family:'Onest',system-ui,-apple-system,'Helvetica Neue',sans-serif;`,
  `font-family:'Be Vietnam Pro',system-ui,-apple-system,'Segoe UI','Helvetica Neue',sans-serif;`);
css = sub(css, `.jp{ font-family:'NotoJP','Onest',sans-serif; font-weight:400; }`, `.en{ font-weight:400; }`);
css = sub(css, '.pre-jp{', '.pre-en{');
css = sub(css, /\.jp\b/g, '.en');
css = sub(css, `font-family:'NotoJP',sans-serif; font-size:.72em;`, `font-size:.72em;`);
css = sub(css, `font-family:'Wordmark','Onest',sans-serif; font-weight:600;`, `font-family:'Be Vietnam Pro',sans-serif; font-weight:600;`);
/* capitals with stacked Vietnamese marks need more headroom than a 1.055 line box */
css = sub(css, `text-transform:uppercase; line-height:1.055; letter-spacing:-.012em;`, `text-transform:uppercase; line-height:1.17; letter-spacing:-.012em;`);
css = sub(css, `.mask-line{ display:block; overflow:hidden; }`, `.mask-line{ display:block; overflow:hidden; padding-top:.16em; margin-top:-.16em; }`);
css = sub(css, `.word-mask{ display:inline-block; overflow:hidden; vertical-align:top; }`, `.word-mask{ display:inline-block; overflow:hidden; vertical-align:top; padding-top:.16em; margin-top:-.16em; }`);
css = sub(css, `.fin h2{ font-size:clamp(38px,7.4vw,124px); line-height:.94;`, `.fin h2{ font-size:clamp(38px,7.4vw,124px); line-height:1.02;`);

/* stills the page used to hang on its cards */
css = sub(css, /\.peek-fr\{ display:block; aspect-ratio:16\/10;\n  background:linear-gradient\(180deg, rgba\(4,8,16,\.04\) 24%, rgba\(4,8,16,\.48\) 100%\),\n    url\('[^']+'\) center \/ cover no-repeat;/,
  `.peek-fr{ display:block; aspect-ratio:16/10;
  background:linear-gradient(180deg, rgba(4,8,16,.04) 24%, rgba(4,8,16,.48) 100%),
    linear-gradient(160deg,#16243d,#0b1220 58%,#2a1a10);`);
for (const [i, tint] of [[1, '#15233b,#0a101c 60%,#2a1b10'], [2, '#10203a,#0a111d 60%,#2b1d10'], [3, '#13243f,#0a101c 60%,#14283a']]) {
  css = sub(css, new RegExp(`\\.card:nth-child\\(${i}\\) \\.card-fr\\{\\n  background:\\n    linear-gradient\\(180deg,rgba\\(4,8,16,\\.0\\d\\) 36%,rgba\\(4,8,16,\\.7\\d\\) 100%\\),\\n    url\\('[^']+'\\) center / cover no-repeat;\\n\\}`),
    `.card:nth-child(${i}) .card-fr{\n  background:\n    linear-gradient(180deg,rgba(4,8,16,.05) 36%,rgba(4,8,16,.72) 100%),\n    linear-gradient(160deg,${tint});\n}`);
}
css = sub(css, `.no-webgl .card-fr{ background:linear-gradient(150deg,#101a1d,#0a0d10 62%,#1a0c0b); }`,
  `.no-webgl .card-fr{ background:linear-gradient(150deg,#101a2d,#0a0d14 62%,#1a100b); }`);
css = sub(css, /\.no-webgl body\{ background:[\s\S]*?background-attachment:fixed; \}/,
  `.no-webgl body{ background:
  radial-gradient(11vw 11vw at 73% 17%, rgba(214,232,255,.9), rgba(120,160,220,.5) 44%, rgba(60,90,150,.18) 64%, transparent 72%),
  radial-gradient(48vw 32vw at 50% 56%, rgba(255,150,50,.30), rgba(120,60,20,.14) 54%, transparent 74%),
  radial-gradient(120% 80% at 50% 0%, rgba(80,120,190,.18), transparent 60%), #050810;
  background-attachment:fixed; }`);
css = sub(css, `.no-webgl .peek-fr{ background:linear-gradient(160deg,#162326,#0b1013 55%,#241010); }`,
  `.no-webgl .peek-fr{ background:linear-gradient(160deg,#16243d,#0b1220 55%,#2a1a10); }`);
css = sub(css, `background:linear-gradient(#e2ece5, #97a89c); -webkit-background-clip:text;`, `background:linear-gradient(#e8f0fa, #8ca4c4); -webkit-background-clip:text;`);
css = sub(css, `filter:saturate(.88) brightness(.86);`, `filter:saturate(.95) brightness(.94);`);
css = sub(css, `[data-fg="pathways"] .fg-lantern > img{ filter:saturate(.96) brightness(1); }`, `[data-fg="pathways"] .fg-lantern > img{ filter:none; }`);
css = sub(css, `/* the lantern is the one lit object in the library — it keeps its ember */`, `/* the street lamp is the one lit object in the library — it keeps its glow */`);

/* the page's own look over the template's base rules, then where the
   foreground may stand and the motion rules the performance test pins down
   (urban.css stays last, so its rules win) */
css += '\n' + frag('redesign.css') + '\n' + frag('urban.css');

/* ============================================================== head + body */
const head = `<!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Airscope — Tích hợp AI trong quản lý đô thị</title>
<meta name="description" content="Airscope: bảng điều khiển CCTV giao thông, dự báo PM2.5 theo trạm và bốn mô hình AI cảnh báo sự cố đô thị — đồ án tốt nghiệp về TP. Hồ Chí Minh, dựng trang chủ bằng WebGL.">
<meta name="theme-color" content="#050810">
<link rel="icon" type="image/svg+xml" href="/favicon.svg">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@300;400;500;600;700&family=DM+Mono:wght@400;500&display=swap">
<script>
/* the dashboard used to be the site root, so old links ended in #overview,
   #air-quality and the like — send them on to where those views live now */
if (/^#(overview|air-quality|map|alerts|model|pipeline|cctv|incident-[a-z]+)$/.test(location.hash)) location.replace('${URLS.app}' + location.hash);
</script>
<style>`;

/* ================================================================== JS */
for (const [from, to] of (has('js-edits.json') ? JSON.parse(frag('js-edits.json')) : [])) script = sub(script, from, to, true);
if (has('js.mjs')) script = (await import(pathToFileURL(path.join(SP, 'frag', 'js.mjs')).href + '?t=' + Date.now())).default(script, sub);

/* the page's own interactions ride after the engine, inside the document */
script = sub(script, '</body>', '<script>\n' + frag('ui.js') + '</script>\n</body>');

const body = frag('body.html').replaceAll('%ASSETS%', URLS.assets).replaceAll('%APP%', URLS.app);
const unresolved = body.match(/%[A-Z]+%/g);
if (unresolved) { console.error('UNRESOLVED placeholder:', [...new Set(unresolved)].join(' ')); fails++; }

const out = head + css + '</style>\n</head>\n' + body + script;
fs.mkdirSync(path.dirname(OUT), { recursive: true });
fs.writeFileSync(OUT, out);
console.log('landing/index.html', (out.length / 1024).toFixed(0) + ' KB', fails ? `— ${fails} edit(s) MISSING` : '— ok');
process.exit(fails ? 1 : 0);
