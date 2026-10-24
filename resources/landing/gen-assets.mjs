/* Procedural foreground art for the Airscope landing page.
   Writes ten SVG cut-outs into public/landing/assets/. Every piece is seeded,
   so re-running the script reproduces the same files.

     npm run landing:assets      (= node resources/landing/gen-assets.mjs)
*/
import { mkdirSync, writeFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import path from 'node:path';

const OUT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../../public/landing/assets');
mkdirSync(OUT, { recursive: true });

/* ------------------------------------------------------------ helpers */
const rng = seed => {
  let a = seed | 0;
  return () => {
    a = (a + 0x6D2B79F5) | 0;
    let t = Math.imul(a ^ (a >>> 15), 1 | a);
    t = (t + Math.imul(t ^ (t >>> 7), 61 | t)) ^ t;
    return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
  };
};
const n = v => Math.round(v * 10) / 10;
const clamp = (v, a, b) => (v < a ? a : v > b ? b : v);
const lerp = (a, b, t) => a + (b - a) * t;
const hex = (r, g, b) => '#' + [r, g, b].map(v => clamp(Math.round(v), 0, 255).toString(16).padStart(2, '0')).join('');
const wrap = (w, h, defs, body) =>
  `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${w} ${h}" width="${w}" height="${h}"><defs>${defs}</defs>${body}</svg>\n`;
const save = (name, s) => {
  writeFileSync(path.join(OUT, name), s);
  console.log(name.padEnd(18), (s.length / 1024).toFixed(0).padStart(4) + ' KB');
};
const rect = (x, y, w, h, fill, extra = '') => `<rect x="${n(x)}" y="${n(y)}" width="${n(w)}" height="${n(h)}" fill="${fill}" ${extra}/>`;
/* many small rectangles as one compound path: keeps the files small */
const rectsPath = (list, fill, extra = '') =>
  list.length ? `<path fill="${fill}" ${extra} d="${list.map(([x, y, w, h]) => `M${n(x)} ${n(y)}h${n(w)}v${n(h)}h${n(-w)}z`).join('')}"/>` : '';
const leafD = (x, y, len, wid, ang) => {
  const c = Math.cos(ang), s = Math.sin(ang);
  const P = (u, v) => [x + u * c - v * s, y + u * s + v * c];
  const a = P(len * 0.5, -wid), b = P(len, 0), d = P(len * 0.5, wid);
  return `M${n(x)} ${n(y)}Q${n(a[0])} ${n(a[1])} ${n(b[0])} ${n(b[1])}Q${n(d[0])} ${n(d[1])} ${n(x)} ${n(y)}Z`;
};

const GRAIN = `<filter id="grain" x="0" y="0" width="100%" height="100%"><feTurbulence type="fractalNoise" baseFrequency=".85" numOctaves="2" seed="7" result="t"/><feColorMatrix in="t" values="0 0 0 0 .62  0 0 0 0 .70  0 0 0 0 .82  0 0 0 .26 -.06"/></filter>`;
const BLUR = (id, s) => `<filter id="${id}" x="-40%" y="-40%" width="180%" height="180%"><feGaussianBlur stdDeviation="${s}"/></filter>`;
const RIM = 'rgba(132,172,232,.30)';

/* ------------------------------------------------------------ 1 · facade */
function facade() {
  const W = 1536, H = 884, FX = 1380, top = 150, r = rng(11);
  const defs = GRAIN + BLUR('glow', 18) + BLUR('soft', 5) + `
    <linearGradient id="wall" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#202c40"/><stop offset=".5" stop-color="#141d2c"/><stop offset="1" stop-color="#0a1019"/></linearGradient>
    <linearGradient id="sideg" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#0e1522"/><stop offset="1" stop-color="#05080e"/></linearGradient>
    <linearGradient id="lit" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#ffd896"/><stop offset="1" stop-color="#ff9a3e"/></linearGradient>
    <linearGradient id="cool" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#d9efff"/><stop offset="1" stop-color="#7fb6e8"/></linearGradient>
    <linearGradient id="dark" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#18263d"/><stop offset="1" stop-color="#070c15"/></linearGradient>
    <linearGradient id="shop" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#ffe6b0"/><stop offset="1" stop-color="#ff9638"/></linearGradient>
    <radialGradient id="beacon"><stop offset="0" stop-color="#ff3b30"/><stop offset="1" stop-color="#ff3b30" stop-opacity="0"/></radialGradient>`;
  let b = '';

  /* rooftop clutter */
  b += rect(140, top - 52, 170, 44, '#0a0f18') + rect(520, top - 74, 92, 66, '#0a0f18') + rect(900, top - 60, 120, 52, '#0a0f18');
  b += `<ellipse cx="960" cy="${top - 62}" rx="60" ry="9" fill="#101828"/>`;
  b += `<path d="M1180 ${top} V${top - 230}M1180 ${top - 150}h40M1180 ${top - 190}h-34" stroke="#0a0f18" stroke-width="5" fill="none"/>`;
  b += `<circle cx="1180" cy="${top - 232}" r="46" fill="url(#beacon)"/><circle cx="1180" cy="${top - 232}" r="7" fill="#ff5a4d"/>`;

  /* the front face */
  b += rect(0, top - 14, FX, H - top + 14, 'url(#wall)');
  b += rect(0, top - 14, FX, 14, '#27344c') + rect(0, top, FX, 3, RIM);
  b += `<rect x="0" y="${top}" width="${FX}" height="${H - top}" filter="url(#grain)"/>`;

  /* floors */
  const lit = [], pane = [];
  const rows = 5, cols = 9;
  for (let i = 0; i < rows; i++) {
    const y = 196 + i * 108;
    b += rect(0, y - 20, FX, 3, 'rgba(150,175,210,.08)');
    for (let j = 0; j < cols; j++) {
      const x = 70 + j * 140, w = 96, h = 74, p = r();
      b += rect(x - 6, y - 6, w + 12, h + 12, '#04070c');
      if (p < 0.40) {
        const o = 0.55 + r() * 0.45;
        pane.push(`<rect x="${x}" y="${y}" width="${w}" height="${h}" fill="url(#lit)" opacity="${n(o)}"/>`);
        lit.push([x - 8, y - 8, w + 16, h + 16]);
        if (r() < 0.45) for (let k = 1; k < 8; k++) pane.push(rect(x, y + k * 9, w, 2, 'rgba(60,24,0,.30)'));
      } else if (p < 0.52) {
        pane.push(`<rect x="${x}" y="${y}" width="${w}" height="${h}" fill="url(#cool)" opacity="${n(0.5 + r() * 0.4)}"/>`);
        lit.push([x - 6, y - 6, w + 12, h + 12]);
      } else {
        pane.push(`<rect x="${x}" y="${y}" width="${w}" height="${h}" fill="url(#dark)"/>`);
        pane.push(`<path d="M${x} ${y + h}L${x + w * 0.55} ${y}H${x + w * 0.8}L${x + w * 0.25} ${y + h}Z" fill="rgba(160,200,255,.06)"/>`);
      }
      pane.push(rect(x + w / 2 - 1.5, y, 3, h, 'rgba(4,7,12,.7)'));
      if (r() < 0.16) pane.push(rect(x + 10, y + h + 9, w * 0.5, 15, '#0b111b') + rect(x + 10, y + h + 9, w * 0.5, 2, RIM));
    }
  }
  b += `<g filter="url(#glow)" opacity=".55">${lit.map(([x, y, w, h]) => `<rect x="${n(x)}" y="${n(y)}" width="${w}" height="${h}" fill="#ff9d45"/>`).join('')}</g>`;
  b += pane.join('');

  /* ground floor: a shopfront with its sign band */
  b += rect(30, 706, 1300, H - 706, '#0b121d') + rect(30, 706, 1300, 3, RIM);
  for (let k = 0; k < 5; k++) {
    const x = 66 + k * 256;
    b += rect(x, 716, 226, 22, '#070b12') + rect(x + 8, 724, 210, 5, '#ffb25a');
    b += rect(x, 748, 226, H - 748 - 14, 'url(#shop)', `opacity="${n(0.7 + r() * 0.28)}"`);
    for (let m = 1; m < 3; m++) b += rect(x + m * 75, 748, 4, H - 762, '#05080d');
    for (let s = 0; s < 3; s++) {
      const sx = x + 14 + r() * 130, sh = 34 + r() * 56;
      b += rect(sx, H - 14 - sh, 26 + r() * 36, sh, 'rgba(70,28,0,.55)');
    }
  }
  b += `<g filter="url(#glow)" opacity=".5">${rect(60, 748, 1250, H - 780, '#ff9a3e')}</g>`;
  b += rect(0, H - 14, FX, 14, '#05080e');

  /* the side return, turning away from the street */
  const sk = 54 / (W - FX);
  b += `<polygon points="${FX},${top - 14} ${W},${top + 40} ${W},${H} ${FX},${H}" fill="url(#sideg)"/>`;
  for (let i = 0; i < rows; i++) for (let j = 0; j < 2; j++) {
    const x = FX + 22 + j * 66, y = 196 + i * 108, w = 44, h = 70, dy = (x - FX) * sk;
    const on = r() < 0.4;
    b += `<polygon points="${x},${n(y + dy)} ${x + w},${n(y + dy + w * sk)} ${x + w},${n(y + dy + w * sk + h)} ${x},${n(y + dy + h)}" fill="${on ? '#ff9a3e' : '#0b1320'}" opacity="${on ? '.8' : '1'}"/>`;
  }
  b += rect(FX - 1, top - 14, 2.5, H - top + 14, RIM);

  /* a downpipe and a run of cable */
  b += rect(1334, top, 12, H - top, '#0a111b') + rect(1334, top, 3, H - top, 'rgba(140,170,210,.22)');
  for (let y = top + 80; y < H; y += 150) b += rect(1328, y, 24, 6, '#05080d');
  b += `<path d="M1340 ${top} Q1000 ${top - 70} 640 ${top - 24} T0 ${top - 48}" stroke="#04070b" stroke-width="3" fill="none"/>`;
  return wrap(W, H, defs, b);
}

/* ------------------------------------------------------------ 2 · signal pole */
function signalPole() {
  const W = 1024, H = 1438;
  const defs = BLUR('glow', 26) + BLUR('soft', 6) + `
    <linearGradient id="steel" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#0a101b"/><stop offset=".35" stop-color="#2a3b57"/><stop offset=".7" stop-color="#101a2a"/><stop offset="1" stop-color="#070b13"/></linearGradient>
    <radialGradient id="gG"><stop offset="0" stop-color="#2cf09a" stop-opacity=".8"/><stop offset="1" stop-color="#2cf09a" stop-opacity="0"/></radialGradient>
    <radialGradient id="gR"><stop offset="0" stop-color="#ff3b30" stop-opacity=".8"/><stop offset="1" stop-color="#ff3b30" stop-opacity="0"/></radialGradient>
    <radialGradient id="gA"><stop offset="0" stop-color="#ffb02e" stop-opacity=".7"/><stop offset="1" stop-color="#ffb02e" stop-opacity="0"/></radialGradient>`;
  let b = '';
  /* pole and base */
  b += rect(574, H - 44, 132, 44, '#0a111c') + rect(574, H - 44, 132, 3, RIM);
  b += `<polygon points="618,${H - 44} 662,${H - 44} 652,236 628,236" fill="url(#steel)"/>`;
  b += `<path d="M628 236L618 ${H - 44}" stroke="${RIM}" stroke-width="2.5"/>`;
  [H - 120, H - 150].forEach(y => (b += rect(612, y, 56, 8, '#05080d')));
  /* mast arm */
  b += `<path d="M640 300Q566 200 96 222V240Q556 222 640 330Z" fill="url(#steel)"/>`;
  b += `<path d="M96 222Q566 200 640 300" stroke="${RIM}" stroke-width="2" fill="none"/>`;
  /* signal heads on the arm */
  const head = (x, y, on) => {
    let s = `<g>`;
    s += rect(x - 4, 224, 8, y - 224, '#070b13');
    s += `<rect x="${x - 54}" y="${y}" width="108" height="236" rx="6" fill="#05080d" stroke="rgba(220,232,250,.5)" stroke-width="3"/>`;
    s += `<rect x="${x - 38}" y="${y + 12}" width="76" height="212" rx="14" fill="#0a111c" stroke="#1d2a40" stroke-width="2"/>`;
    ['R', 'A', 'G'].forEach((c, i) => {
      const cy = y + 52 + i * 66, lit = c === on;
      const col = { R: '#ff3b30', A: '#ffb02e', G: '#2cf09a' }[c], dim = { R: '#3a0d0d', A: '#3a2a0a', G: '#0c3a26' }[c];
      if (lit) s += `<circle cx="${x}" cy="${cy}" r="86" fill="url(#g${c})"/>`;
      s += `<circle cx="${x}" cy="${cy}" r="24" fill="${lit ? col : dim}"/>`;
      if (lit) s += `<circle cx="${x}" cy="${cy}" r="10" fill="#fff" opacity=".75"/>`;
      s += `<path d="M${x - 30} ${cy - 14}Q${x} ${cy - 44} ${x + 30} ${cy - 14}L${x + 36} ${cy - 22}Q${x} ${cy - 56} ${x - 36} ${cy - 22}Z" fill="#05080d"/>`;
    });
    return s + `</g>`;
  };
  b += head(300, 236, 'G') + head(540, 252, 'R');
  /* a camera, a street sign and a pedestrian head on the pole */
  b += rect(660, 330, 120, 46, '#09101a') + rect(660, 330, 120, 3, RIM) + `<circle cx="772" cy="353" r="15" fill="#05080d" stroke="#2f4a74" stroke-width="3"/><circle cx="772" cy="353" r="5" fill="#35d0ff"/>`;
  b += rect(646, 346, 16, 12, '#05080d');
  b += rect(660, 448, 220, 130, '#082f6b') + `<rect x="660" y="448" width="220" height="130" fill="none" stroke="rgba(220,232,250,.55)" stroke-width="5"/>`;
  b += `<path d="M770 556V486M742 510L770 478L798 510" stroke="rgba(235,242,255,.85)" stroke-width="10" fill="none" stroke-linecap="round" stroke-linejoin="round"/>`;
  b += rect(650, 470, 12, 8, '#05080d') + rect(650, 548, 12, 8, '#05080d');
  b += `<circle cx="590" cy="610" r="90" fill="url(#gA)"/>`;
  b += `<rect x="552" y="580" width="76" height="116" rx="8" fill="#05080d" stroke="#1d2a40" stroke-width="3"/>`;
  b += `<circle cx="590" cy="616" r="20" fill="#ffb02e"/><rect x="574" y="650" width="32" height="34" rx="4" fill="#3a2a0a"/>`;
  b += rect(628, 620, 24, 8, '#05080d');
  return wrap(W, H, defs, b);
}

/* ------------------------------------------------------------ 3 · grass */
function grass(seed, o = {}) {
  const W = o.w || 1717, H = o.h || 916, r = rng(seed);
  const prof = new Float32Array(W), peaks = o.peaks || [[0.18, 0.5, 0.2], [0.52, 0.62, 0.22], [0.84, 0.46, 0.18]];
  for (let i = 0; i < W; i++) {
    const t = i / W;
    let m = 0.12;
    peaks.forEach(([c, a, wd]) => (m += a * Math.exp(-Math.pow((t - c) / wd, 2) * 2.2)));
    prof[i] = m * (0.82 + 0.3 * (Math.sin(t * 31 + seed) * 0.5 + 0.5));
  }
  const peak = o.peak || 0.62;
  let pk = 0;
  for (let i = 0; i < W; i++) pk = Math.max(pk, prof[i]);
  for (let i = 0; i < W; i++) prof[i] *= (H * peak) / pk;
  const surf = i => H - prof[clamp(i | 0, 0, W - 1)];

  const TIERS = 9, SUB = 3;
  const buckets = Array.from({ length: TIERS * SUB }, () => []);
  const N = o.blades || 2300;
  for (let k = 0; k < N; k++) {
    const i = (r() * W) | 0, s = surf(i);
    const depth = Math.pow(r(), 2.1), by = s + depth * (H - s) + (r() - 0.5) * 8;
    const bx = i + (r() - 0.5) * 6, grow = 1 - 0.5 * depth;
    const len = (o.len || 190) * (0.4 + 1.0 * r() * r()) * grow, lean = (r() - 0.5) * 1.5 + 0.12;
    const tx = bx + lean * len * 0.9, ty = by - len, cx = bx + lean * len * 0.3, cy = by - len * 0.6, w = (3 + 6 * r()) * grow;
    const tier = clamp(Math.floor((1 - depth) * TIERS), 0, TIERS - 1);
    buckets[tier * SUB + ((r() * SUB) | 0)].push(
      `M${n(bx - w)} ${n(by)}Q${n(cx - w * 0.3)} ${n(cy)} ${n(tx)} ${n(ty)}Q${n(cx + w * 0.3)} ${n(cy)} ${n(bx + w)} ${n(by)}Z`);
  }
  let b = '';
  /* far → near: the tiers nearest the crest are drawn first and lit brightest */
  for (let t = TIERS - 1; t >= 0; t--) for (let s = 0; s < SUB; s++) {
    const open = (TIERS - 1 - t) / (TIERS - 1), l = 0.10 + 0.5 * open * (0.8 + 0.2 * s / SUB);
    const warm = clamp(open * 1.2 - 0.5, 0, 1) * (o.warm ?? 1);
    const d = buckets[t * SUB + s].join('');
    if (d) b += `<path fill="${hex(8 + 56 * l + 60 * warm * l, 18 + 112 * l + 24 * warm * l, 22 + 98 * l - 6 * warm * l)}" d="${d}"/>`;
  }
  /* a lamp's amber on the crest, and nothing but dark at the root */
  const defs = `<linearGradient id="root" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#04070d" stop-opacity="0"/><stop offset=".55" stop-color="#04070d" stop-opacity=".1"/><stop offset="1" stop-color="#04070d" stop-opacity=".78"/></linearGradient>`;
  b += rect(0, H * (1 - peak) - 40, W, H * peak + 40, 'url(#root)');
  return wrap(W, H, defs, b);
}

/* ------------------------------------------------------------ 4/5 · bough */
function bough(seed, o) {
  const W = 1536, H = 1024, r = rng(seed);
  const sites = [], limbs = [], tips = [];
  const grow = (x, y, ang, len, wid, depth) => {
    const pts = [[x, y]];
    let cx = x, cy = y, a = ang;
    for (let s = 0; s < 6; s++) {
      a += (r() - 0.5) * 0.34;
      cx += (Math.cos(a) * len) / 6;
      cy += (Math.sin(a) * len) / 6;
      pts.push([cx, cy]);
    }
    limbs.push({ pts, wid, depth });
    if (depth >= 1) pts.slice(2).forEach(p => sites.push([p[0], p[1], depth >= 3 ? 0.5 : 0.28]));
    if (depth < 4 && len > 60) {
      const k = depth === 0 ? 3 : 2;
      for (let i = 0; i < k; i++) grow(cx, cy, a + (r() - 0.5) * 1.3, len * (0.6 + r() * 0.16), wid * 0.6, depth + 1);
    } else tips.push([cx, cy]);
  };
  o.roots.forEach(([x, y, a, l, w]) => grow(x, y, a, l, w, 0));
  const palette = o.palette;
  const buckets = palette.map(() => []);
  tips.forEach(([x, y]) => sites.push([x, y, 1]));
  sites.forEach(([x, y, f]) => {
    for (let i = 0; i < Math.round(o.perTip * f); i++) {
      const lx = x + (r() - 0.5) * 190, ly = y + (r() - 0.5) * 150;
      const v = r(), idx = Math.min(palette.length - 1, Math.floor(v * palette.length));
      buckets[idx].push(leafD(lx, ly, o.size * (0.7 + r() * 0.8), o.size * (0.26 + r() * 0.12), r() * Math.PI * 2));
    }
  });
  let b = '';
  limbs.sort((p, q) => p.depth - q.depth).forEach(L => {
    b += `<polyline points="${L.pts.map(p => p.map(n).join(',')).join(' ')}" fill="none" stroke="#0b0f17" stroke-width="${n(L.wid)}" stroke-linecap="round" stroke-linejoin="round"/>`;
    b += `<polyline points="${L.pts.map(p => [n(p[0] - L.wid * 0.2), n(p[1] - L.wid * 0.25)].join(',')).join(' ')}" fill="none" stroke="${RIM}" stroke-width="${n(Math.max(1, L.wid * 0.12))}" stroke-linecap="round"/>`;
  });
  palette.forEach((c, i) => (b += `<path fill="${c}" d="${buckets[i].join('')}"/>`));
  let defs = '';
  /* a loop of festoon lights strung between two limbs */
  if (o.string) {
    defs += BLUR('bulb', 7) + `<radialGradient id="bulbg"><stop offset="0" stop-color="#fff0c8"/><stop offset=".35" stop-color="#ffb25a" stop-opacity=".9"/><stop offset="1" stop-color="#ffb25a" stop-opacity="0"/></radialGradient>`;
    const [x0, y0, x1, y1, sag] = o.string;
    let d = `M${x0} ${y0}Q${(x0 + x1) / 2} ${Math.max(y0, y1) + sag} ${x1} ${y1}`;
    b += `<path d="${d}" stroke="#05080d" stroke-width="3" fill="none"/>`;
    for (let i = 1; i < 12; i++) {
      const t = i / 12, qx = (1 - t) * (1 - t) * x0 + 2 * (1 - t) * t * ((x0 + x1) / 2) + t * t * x1;
      const qy = (1 - t) * (1 - t) * y0 + 2 * (1 - t) * t * (Math.max(y0, y1) + sag) + t * t * y1;
      b += `<circle cx="${n(qx)}" cy="${n(qy + 12)}" r="46" fill="url(#bulbg)" opacity=".6"/><circle cx="${n(qx)}" cy="${n(qy + 12)}" r="8" fill="#fff4d6"/>`;
    }
  }
  return wrap(W, H, defs, b);
}

/* ------------------------------------------------------------ 6 · street lamp */
function lamp() {
  const W = 1024, H = 1499;
  const defs = BLUR('glow', 30) + `
    <linearGradient id="steel" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#0a101b"/><stop offset=".4" stop-color="#2b3d5a"/><stop offset="1" stop-color="#070b13"/></linearGradient>
    <radialGradient id="halo"><stop offset="0" stop-color="#ffd9a0" stop-opacity=".85"/><stop offset=".3" stop-color="#ff9a3e" stop-opacity=".35"/><stop offset="1" stop-color="#ff7a1a" stop-opacity="0"/></radialGradient>
    <linearGradient id="cone" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#ffc47a" stop-opacity=".42"/><stop offset="1" stop-color="#ff9a3e" stop-opacity="0"/></linearGradient>`;
  let b = '';
  b += `<circle cx="776" cy="196" r="420" fill="url(#halo)"/>`;
  b += `<polygon points="676,214 880,214 1040,1040 520,1040" fill="url(#cone)"/>`;
  /* plinth and pole */
  b += rect(398, H - 70, 150, 70, '#0a111c') + rect(398, H - 70, 150, 3, RIM) + rect(424, H - 118, 98, 48, '#0d1522');
  b += `<polygon points="446,${H - 118} 500,${H - 118} 486,300 460,300" fill="url(#steel)"/>`;
  b += `<path d="M460 300L446 ${H - 118}" stroke="${RIM}" stroke-width="2.5"/>`;
  /* arm */
  b += `<path d="M458 330Q462 190 620 176L800 160V190L624 206Q500 218 486 330Z" fill="url(#steel)"/>`;
  /* head */
  b += `<g transform="rotate(-4 776 190)">`;
  b += `<rect x="650" y="150" width="246" height="58" rx="26" fill="#0a111b"/><rect x="650" y="150" width="246" height="4" rx="2" fill="${RIM}"/>`;
  b += `<rect x="676" y="196" width="196" height="14" rx="7" fill="#fff4dc"/>`;
  b += `<g filter="url(#glow)" opacity=".9"><rect x="676" y="196" width="196" height="14" rx="7" fill="#ffb25a"/></g>`;
  b += `</g>`;
  /* a sensor box and a municipal banner arm */
  b += rect(486, 690, 46, 84, '#080d16') + rect(486, 690, 46, 3, RIM) + `<circle cx="509" cy="714" r="6" fill="#35d0ff"/><circle cx="509" cy="740" r="4" fill="#2cf09a"/>`;
  b += rect(460, 470, 120, 7, '#080d16') + rect(560, 477, 50, 180, '#0b2540', 'opacity=".9"') + rect(560, 477, 50, 3, RIM);
  return wrap(W, H, defs, b);
}

/* ------------------------------------------------------------ 7 · hedge */
function hedge() {
  const W = 1717, H = 876, r = rng(77);
  const palette = ['#07110f', '#0a1a16', '#0e2620', '#133329', '#1a4234', '#245443'];
  const buckets = palette.map(() => []);
  const circles = [];
  const clumps = 11;
  for (let c = 0; c < clumps; c++) {
    const cx = ((c + 0.5) / clumps) * W + (r() - 0.5) * 70, base = H, rad = 150 + r() * 120;
    const hh = 330 + 220 * Math.sin((c / clumps) * Math.PI) * (0.6 + r() * 0.5) + r() * 90;
    for (let k = 0; k < 90; k++) {
      const a = r() * Math.PI, rr = rad * (0.4 + r() * 0.7);
      const x = cx + Math.cos(a) * rr * 1.1, y = base - Math.sin(a) * hh * (0.5 + r() * 0.5) - 20;
      circles.push([x, y, 34 + r() * 56, r()]);
    }
  }
  circles.sort((p, q) => q[1] - p[1]);
  circles.forEach(([x, y, rad, v]) => {
    const open = clamp(1 - y / H, 0, 1) * 1.6, idx = clamp(Math.floor((open * 0.7 + v * 0.45) * palette.length), 0, palette.length - 1);
    buckets[idx].push(`M${n(x - rad)} ${n(y)}a${n(rad)} ${n(rad * 0.86)} 0 1 0 ${n(rad * 2)} 0a${n(rad)} ${n(rad * 0.86)} 0 1 0 ${n(-rad * 2)} 0z`);
  });
  let b = rect(0, H - 150, W, 150, '#050a0a');
  palette.forEach((c, i) => (b += `<path fill="${c}" d="${buckets[i].join('')}"/>`));
  /* leaf speckle catching the lamp light, and a few warm blooms */
  const sp = [], bl = [];
  for (let i = 0; i < 520; i++) sp.push([r() * W, H * 0.25 + r() * H * 0.7, 3 + r() * 5, 2 + r() * 4]);
  b += rectsPath(sp, 'rgba(120,200,160,.16)');
  for (let i = 0; i < 38; i++) bl.push([r() * W, H * 0.3 + r() * H * 0.5, 6, 6]);
  b += rectsPath(bl, '#ffb25a', 'opacity=".75"');
  const defs = `<linearGradient id="root" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#04070d" stop-opacity="0"/><stop offset="1" stop-color="#04070d" stop-opacity=".82"/></linearGradient>`;
  b += rect(0, H * 0.35, W, H * 0.65, 'url(#root)');
  return wrap(W, H, defs, b);
}

/* ------------------------------------------------------------ 8 · barriers */
function barriers() {
  const W = 1536, H = 996;
  const defs = BLUR('glow', 14) + GRAIN + `
    <linearGradient id="conc" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#3a4558"/><stop offset=".6" stop-color="#1e2736"/><stop offset="1" stop-color="#0d131d"/></linearGradient>
    <linearGradient id="cone" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#ff9a3e"/><stop offset="1" stop-color="#c2410c"/></linearGradient>
    <pattern id="hazard" width="56" height="56" patternUnits="userSpaceOnUse" patternTransform="rotate(45)"><rect width="28" height="56" fill="#ffb02e"/><rect x="28" width="28" height="56" fill="#0a0f18"/></pattern>`;
  let b = '';
  /* three jersey barriers, left to right, each a trapezoid in profile */
  const jersey = (x, w, h, base) => {
    const t = w * 0.16, s = h * 0.34;
    let s2 = `<path d="M${x} ${base}L${x + w * 0.04} ${base - s}L${x + t} ${base - h}H${x + w - t}L${x + w - w * 0.04} ${base - s}L${x + w} ${base}Z" fill="url(#conc)"/>`;
    s2 += `<path d="M${x + t} ${base - h}H${x + w - t}" stroke="${RIM}" stroke-width="4"/>`;
    s2 += `<path d="M${x + w * 0.04} ${base - s}L${x + t} ${base - h}" stroke="${RIM}" stroke-width="2" opacity=".6"/>`;
    s2 += `<path d="M${x} ${base}H${x + w}" stroke="#04070b" stroke-width="6"/>`;
    return s2;
  };
  b += jersey(40, 520, 340, H - 20);
  b += jersey(600, 520, 340, H - 20);
  b += `<path d="M640 ${H - 20 - 250}H1080L1100 ${H - 20 - 180}H620Z" fill="url(#hazard)" opacity=".9"/>`;
  b += jersey(1160, 360, 250, H - 6);
  b += `<rect x="40" y="${H - 20 - 340}" width="1480" height="340" filter="url(#grain)" opacity=".5"/>`;
  /* reflector strips */
  [[150, 200], [720, 300], [1236, 170]].forEach(([x, y]) => {
    b += `<g filter="url(#glow)" opacity=".8"><rect x="${x}" y="${H - y}" width="120" height="14" fill="#ffb02e"/></g>` + rect(x, H - y, 120, 14, '#ffd27a');
  });
  /* bollards */
  [[1000, 440], [1090, 400]].forEach(([x, h]) => {
    b += `<rect x="${x}" y="${H - 6 - h}" width="52" height="${h}" rx="22" fill="url(#conc)"/><rect x="${x}" y="${H - 6 - h}" width="9" height="${h}" fill="${RIM}" opacity=".5"/>`;
    b += `<g filter="url(#glow)"><rect x="${x}" y="${H - 6 - h + 58}" width="52" height="22" fill="#ffb02e"/></g><rect x="${x}" y="${H - 6 - h + 58}" width="52" height="22" fill="#ffd27a"/>`;
  });
  /* a traffic cone */
  b += `<polygon points="1396,${H - 6} 1500,${H - 6} 1470,${H - 330} 1426,${H - 330}" fill="url(#cone)"/>`;
  b += `<polygon points="1436,${H - 250} 1460,${H - 250} 1466,${H - 300} 1430,${H - 300}" fill="#e8eef8"/>`;
  b += `<rect x="1380" y="${H - 18}" width="136" height="18" rx="4" fill="#0a0f18"/>`;
  b += `<g filter="url(#glow)" opacity=".6"><circle cx="1448" cy="${H - 330}" r="26" fill="#ffb02e"/></g>`;
  return wrap(W, H, defs, b);
}

/* ------------------------------------------------------------ 9 · skyline + viaduct */
function skyline() {
  const W = 1774, H = 887, r = rng(303);
  const defs = BLUR('glow', 16) + `
    <linearGradient id="far" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#16213a"/><stop offset="1" stop-color="#0a1120"/></linearGradient>
    <linearGradient id="mid" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#0d1526"/><stop offset="1" stop-color="#070c16"/></linearGradient>
    <linearGradient id="near" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#080d18"/><stop offset="1" stop-color="#04070d"/></linearGradient>
    <radialGradient id="beacon"><stop offset="0" stop-color="#ff3b30"/><stop offset="1" stop-color="#ff3b30" stop-opacity="0"/></radialGradient>`;
  let b = '';
  const layer = (fill, baseY, minH, maxH, minW, maxW, density, seed, towers, litAlpha) => {
    const q = rng(seed), wins = [], cool = [], edges = [];
    let x = -20, d = '';
    while (x < W + 20) {
      const w = minW + q() * (maxW - minW), tall = q() < towers;
      const h = tall ? maxH * (0.7 + q() * 0.3) : minH + q() * (maxH - minH) * 0.5;
      d += `M${n(x)} ${baseY}V${n(baseY - h)}H${n(x + w)}V${baseY}Z`;
      if (tall) {                                  /* a setback and a spire */
        const sw = w * 0.5, sh = h * 0.18;
        d += `M${n(x + w * 0.25)} ${n(baseY - h)}V${n(baseY - h - sh)}H${n(x + w * 0.25 + sw)}V${n(baseY - h)}Z`;
        d += `M${n(x + w * 0.5 - 2)} ${n(baseY - h - sh)}V${n(baseY - h - sh - 60 - q() * 80)}h4V${n(baseY - h - sh)}Z`;
      }
      edges.push([x + w - 2, baseY - h, 2, h]);
      for (let wy = baseY - h + 14; wy < baseY - 10; wy += 15)
        for (let wx = x + 8; wx < x + w - 10; wx += 13)
          if (q() < density) (q() < 0.78 ? wins : cool).push([wx, wy, 5, 8]);
      if (tall && q() < 0.7) b += `<circle cx="${n(x + w * 0.5)}" cy="${n(baseY - h - h * 0.18 - 66)}" r="14" fill="url(#beacon)" opacity=".8"/>`;
      x += w + q() * 6;
    }
    b += `<path d="${d}" fill="${fill}"/>`;
    b += rectsPath(edges, 'rgba(120,165,230,.2)');
    b += rectsPath(wins, '#ffb25a', `opacity="${litAlpha}"`);
    b += rectsPath(cool, '#bfe0ff', `opacity="${litAlpha * 0.85}"`);
  };
  layer('url(#far)', H, 230, 560, 70, 150, 0.06, 1, 0.22, 0.4);
  layer('url(#mid)', H, 160, 400, 64, 130, 0.10, 2, 0.16, 0.55);
  layer('url(#near)', H, 70, 250, 80, 170, 0.14, 3, 0.1, 0.75);
  /* a viaduct along the foot: deck, piers, lamp posts and light trails */
  const deckY = 790;
  b += rect(0, deckY, W, 34, '#05080e') + rect(0, deckY, W, 3, RIM);
  for (let x = 90; x < W; x += 270) b += rect(x, deckY + 34, 54, H - deckY, '#04070c') + rect(x, deckY + 34, 3, H - deckY, 'rgba(120,165,230,.2)');
  for (let x = 40; x < W; x += 135) b += rect(x, deckY - 64, 4, 64, '#05080e') + `<circle cx="${x + 2}" cy="${deckY - 66}" r="7" fill="#ffd9a0"/>`;
  b += `<g filter="url(#glow)">`;
  for (let i = 0; i < 26; i++) {
    const x = r() * W, w = 40 + r() * 150, red = r() < 0.5;
    b += rect(x, deckY - 9 - r() * 10, w, 5, red ? '#ff3b30' : '#ffe6b0', 'opacity=".85"');
  }
  b += `</g>`;
  return wrap(W, H, defs, b);
}

/* ------------------------------------------------------------ 10 · crane + scaffold */
function crane() {
  const W = 1536, H = 1001, r = rng(9);
  const defs = BLUR('glow', 14) + `
    <radialGradient id="beacon"><stop offset="0" stop-color="#ff3b30"/><stop offset="1" stop-color="#ff3b30" stop-opacity="0"/></radialGradient>
    <linearGradient id="net" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#1e4a3a" stop-opacity=".5"/><stop offset="1" stop-color="#0c2a20" stop-opacity=".7"/></linearGradient>`;
  const INK = '#070c15';
  let b = '';
  /* scaffold with its safety net */
  const sx0 = 40, sx1 = 590, sy0 = 520;
  b += rect(sx0, sy0 + 30, sx1 - sx0, H - sy0 - 30, 'url(#net)');
  for (let x = sx0; x <= sx1; x += 110) b += rect(x - 3, sy0, 6, H - sy0, INK) + rect(x - 3, sy0, 1.5, H - sy0, RIM);
  for (let y = sy0; y < H; y += 110) b += rect(sx0, y - 3, sx1 - sx0, 6, INK) + rect(sx0 + 4, y + 3, sx1 - sx0 - 8, 7, '#10192a');
  for (let y = sy0; y < H - 110; y += 110) b += `<path d="M${sx0} ${y + 110}L${sx0 + 110} ${y}M${sx1 - 110} ${y}L${sx1} ${y + 110}" stroke="${INK}" stroke-width="5"/>`;
  [[sx0, sy0], [sx1, sy0], [sx0 + 220, sy0 + 220]].forEach(([x, y]) => (b += `<g filter="url(#glow)"><circle cx="${x}" cy="${y - 10}" r="13" fill="#ffb02e"/></g><circle cx="${x}" cy="${y - 10}" r="6" fill="#ffe2a0"/>`));
  /* the tower crane: mast, slewing unit, jib, counter-jib, hook and load */
  const mx = 900, mw = 70;
  let lat = `<path d="M${mx - mw / 2} ${H}V160M${mx + mw / 2} ${H}V160" stroke="${INK}" stroke-width="9" fill="none"/>`;
  let zig = '';
  for (let y = H, k = 0; y > 190; y -= 70, k++) zig += `M${mx - mw / 2} ${k % 2 ? y : y - 70}L${mx + mw / 2} ${k % 2 ? y - 70 : y}`;
  lat += `<path d="${zig}" stroke="${INK}" stroke-width="5" fill="none"/>`;
  b += lat + rect(mx - mw / 2 - 2, 160, 3, H - 160, RIM);
  b += rect(mx - 58, 150, 116, 26, INK) + rect(mx - 58, 150, 116, 3, RIM);
  b += rect(mx - 46, 108, 62, 44, '#0b1220') + rect(mx - 38, 118, 26, 20, 'rgba(255,200,120,.75)');        /* the cab */
  b += `<path d="M${mx - 36} 150L${mx} 40L${mx + 36} 150" stroke="${INK}" stroke-width="7" fill="none"/>`;
  const J1 = 1500, jy = 176;
  b += `<path d="M${mx} 40L${J1} ${jy - 6}M${mx} 40L${mx - 280} ${jy - 6}" stroke="${INK}" stroke-width="3.5" fill="none"/>`;
  b += `<path d="M${mx - 40} ${jy}H${J1}M${mx - 40} ${jy + 26}H${J1 - 24}" stroke="${INK}" stroke-width="8" fill="none"/>`;
  let jz = '';
  for (let x = mx; x < J1 - 40; x += 62) jz += `M${x} ${jy + 26}L${x + 31} ${jy}L${x + 62} ${jy + 26}`;
  b += `<path d="${jz}" stroke="${INK}" stroke-width="4" fill="none"/>`;
  b += `<path d="M${mx - 280} ${jy}H${mx} M${mx - 280} ${jy + 26}H${mx}" stroke="${INK}" stroke-width="8" fill="none"/>`;
  b += rect(mx - 300, jy - 4, 72, 78, '#0a101c') + rect(mx - 300, jy - 4, 72, 3, RIM) + rect(mx - 224, jy + 6, 56, 62, '#0a101c');      /* counterweights */
  const hx = 1250;
  b += rect(hx - 14, jy + 26, 28, 18, INK) + rect(hx - 1.5, jy + 44, 3, 330, INK);
  b += `<path d="M${hx} ${jy + 374}v22a14 14 0 1 1 -14 14" stroke="${INK}" stroke-width="7" fill="none"/>`;
  b += rect(hx - 70, jy + 440, 140, 70, '#0b1220') + rect(hx - 70, jy + 440, 140, 3, RIM) + rect(hx - 58, jy + 456, 116, 6, '#ff9a3e', 'opacity=".8"');
  b += `<path d="M${hx - 40} ${jy + 440}L${hx} ${jy + 396}L${hx + 40} ${jy + 440}" stroke="${INK}" stroke-width="3" fill="none"/>`;
  /* aviation beacons */
  [[mx, 34, 24], [J1 - 6, jy - 2, 16], [mx - 296, jy - 6, 16]].forEach(([x, y, rad]) => (b += `<circle cx="${x}" cy="${y}" r="${rad * 2.4}" fill="url(#beacon)" opacity=".85"/><circle cx="${x}" cy="${y}" r="${rad * 0.38}" fill="#ff7a6e"/>`));
  return wrap(W, H, defs, b);
}

/* ------------------------------------------------------------ write */
save('facade.svg', facade());
save('signal-pole.svg', signalPole());
save('grass.svg', grass(5));
save('bough-left.svg', bough(21, {
  roots: [[-40, 760, -0.42, 520, 56], [-40, 980, -0.78, 460, 44]],
  palette: ['#0a1c17', '#0f2b22', '#153a2d', '#1c4a39', '#265b46'], perTip: 11, size: 74,
  string: [60, 520, 860, 300, 190]
}));
save('bough-right.svg', bough(34, {
  roots: [[1590, 700, Math.PI + 0.42, 500, 54], [1590, 940, Math.PI + 0.8, 440, 42]],
  palette: ['#2a2208', '#4a3a0c', '#7a5c12', '#b07c1a', '#e0a02a'], perTip: 10, size: 70
}));
save('street-lamp.svg', lamp());
save('hedge.svg', hedge());
save('barriers.svg', barriers());
save('skyline.svg', skyline());
save('crane.svg', crane());
