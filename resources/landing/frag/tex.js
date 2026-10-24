/* ------------------------------------------------------- 2 · surfaces */
/* cast concrete — board-formed panels, tie holes and rain streaks: the plaza walls */
//@grab:texWall

/* paving — big granite slabs, tight joints, standing water */
//@grab:texFloor

/* wet asphalt and its markings. One tile is 8 m across and 18 m long: solid edge
   lines, a dashed centre line, two polished wheel paths in each lane. */
function texRoad() {
  const W = 256, H = 576, c = cvs(W, H), x = c.getContext('2d'), rnd = mulberry32(61);
  x.fillStyle = '#0b1118'; x.fillRect(0, 0, W, H);
  for (let i = 0; i < 5600; i++) {                       /* the aggregate */
    const v = 26 + rnd() * 48;
    x.fillStyle = 'rgba(' + (v | 0) + ',' + ((v + 5) | 0) + ',' + ((v + 12) | 0) + ',' + (.10 + rnd() * .28) + ')';
    x.fillRect(rnd() * W, rnd() * H, 1 + rnd() * 1.7, 1 + rnd() * 1.7);
  }
  [W * .26, W * .74].forEach(cx => [-.11, .11].forEach(o => {        /* wheel paths */
    const px = cx + o * W, g = x.createLinearGradient(px - 18, 0, px + 18, 0);
    g.addColorStop(0, 'rgba(0,0,0,0)'); g.addColorStop(.5, 'rgba(0,0,0,.30)'); g.addColorStop(1, 'rgba(0,0,0,0)');
    x.fillStyle = g; x.fillRect(px - 18, 0, 36, H);
  }));
  x.globalCompositeOperation = 'overlay'; x.globalAlpha = .5;
  x.drawImage(fbmCanvas(W, H, 67, 5, 3, 1), 0, 0);
  x.globalAlpha = 1; x.globalCompositeOperation = 'source-over';
  x.fillStyle = 'rgba(214,224,236,.80)';
  x.fillRect(W * .045, 0, 6, H); x.fillRect(W * .955 - 6, 0, 6, H);
  for (let y = 0; y < H; y += 288) x.fillRect(W / 2 - 3, y + 24, 6, 96);
  for (let i = 0; i < 700; i++) {                          /* worn paint, tar repairs */
    x.fillStyle = 'rgba(9,13,19,' + (.22 + rnd() * .5) + ')';
    x.fillRect(rnd() * W, rnd() * H, 1 + rnd() * 3, 1 + rnd() * 4);
  }
  const r = cvs(256, 256), rx = r.getContext('2d');        /* roughness: mostly wet */
  rx.fillStyle = '#242424'; rx.fillRect(0, 0, 256, 256);
  rx.globalAlpha = .9; rx.globalCompositeOperation = 'lighten';
  rx.drawImage(fbmCanvas(256, 256, 83, 4, 3, 1.5), 0, 0);
  return { map: c, rough: r };
}

/* A glazed facade tile: dark glass in a frame, some floors lit. Returns the
   albedo and a separate emissive plate — black where the glass is dark — so the
   windows can burn above 1 and feed the bloom. */
const FACADE = [
  { seed: 11, cols: 8,  rows: 8,  bay: [3.2, 3.6],  litProb: .34, rowLit: .35, warm: .82, wall: [24, 32, 44], gapx: .18, gapy: .24 },  /* 0 warm office  */
  { seed: 23, cols: 8,  rows: 8,  bay: [3.2, 3.6],  litProb: .28, rowLit: .30, warm: .28, wall: [22, 30, 44], gapx: .18, gapy: .24 },  /* 1 cool office  */
  { seed: 37, cols: 8,  rows: 8,  bay: [3.2, 3.6],  litProb: .44, rowLit: .45, warm: .60, wall: [26, 34, 46], gapx: .18, gapy: .24 },  /* 2 dense        */
  { seed: 41, cols: 3,  rows: 2,  bay: [4.3, 2.6],  litProb: .90, rowLit: .90, warm: .55, wall: [18, 26, 38], gapx: .05, gapy: .34 },  /* 3 ribbon glass */
  { seed: 53, cols: 14, rows: 10, bay: [.79, 1.3],  litProb: .62, rowLit: .65, warm: .12, wall: [16, 24, 38], gapx: .36, gapy: .10 },  /* 4 tower fins   */
  { seed: 67, cols: 6,  rows: 3,  bay: [1.17, 1.17], litProb: 1.0, rowLit: 1.0, warm: .00, wall: [14, 26, 44], gapx: .08, gapy: .26 }   /* 5 crown        */
];
function texFacade(k) {
  const o = FACADE[k], W = 512, H = 512, cols = o.cols, rows = o.rows;
  const m = cvs(W, H), mx = m.getContext('2d'), e = cvs(W, H), ex = e.getContext('2d');
  const rnd = mulberry32(o.seed);
  mx.fillStyle = hex(o.wall[0], o.wall[1], o.wall[2]); mx.fillRect(0, 0, W, H);
  mx.globalCompositeOperation = 'overlay'; mx.globalAlpha = .55;
  mx.drawImage(fbmCanvas(W, H, o.seed + 5, 5, 4, 1), 0, 0);
  mx.globalAlpha = 1; mx.globalCompositeOperation = 'source-over';
  ex.fillStyle = '#000'; ex.fillRect(0, 0, W, H);
  const cw = W / cols, ch = H / rows, gx = cw * o.gapx, gy = ch * o.gapy;
  for (let r = 0; r < rows; r++) {
    const rowLit = rnd() < o.rowLit;
    mx.fillStyle = 'rgba(150,175,210,.09)'; mx.fillRect(0, r * ch, W, 2);         /* floor slab */
    for (let c2 = 0; c2 < cols; c2++) {
      const x0 = c2 * cw + gx / 2, y0 = r * ch + gy / 2, w = cw - gx, h = ch - gy;
      const g = mx.createLinearGradient(x0, y0, x0 + w * .4, y0 + h);
      g.addColorStop(0, 'rgb(18,30,48)'); g.addColorStop(1, 'rgb(7,12,22)');
      mx.fillStyle = g; mx.fillRect(x0, y0, w, h);
      mx.fillStyle = 'rgba(170,205,255,.06)';                                     /* sky reflected in the glass */
      mx.beginPath(); mx.moveTo(x0, y0 + h); mx.lineTo(x0 + w * .6, y0); mx.lineTo(x0 + w * .85, y0); mx.lineTo(x0 + w * .25, y0 + h); mx.fill();
      const lit = rowLit ? rnd() < .72 : rnd() < o.litProb * .22;
      if (lit) {
        const warm = rnd() < o.warm, b = .55 + rnd() * .45;
        const col = warm ? [255, 196, 118] : [186, 222, 255];
        ex.fillStyle = 'rgba(' + col[0] + ',' + col[1] + ',' + col[2] + ',' + b.toFixed(2) + ')';
        ex.fillRect(x0, y0, w, h);
        mx.fillStyle = 'rgba(' + col[0] + ',' + col[1] + ',' + col[2] + ',.16)'; mx.fillRect(x0, y0, w, h);
        if (rnd() < .4) for (let s = 1; s < 6; s++) { ex.fillStyle = 'rgba(0,0,0,.38)'; ex.fillRect(x0, y0 + s * h / 6, w, 1.5); }   /* blinds */
      }
      mx.fillStyle = 'rgba(2,4,9,.8)'; mx.fillRect(x0 + w / 2 - 1, y0, 2, h);       /* mullion */
      ex.fillStyle = 'rgba(0,0,0,.9)'; ex.fillRect(x0 + w / 2 - 1, y0, 2, h);
    }
  }
  return { map: m, emissive: e };
}

/* the facade of the operations centre carries a live dashboard — bars, a trace and
   a few counters, drawn once and lit from behind */
function texDashboard() {
  const W = 768, H = 128, c = cvs(W, H), x = c.getContext('2d'), rnd = mulberry32(5);
  x.fillStyle = 'rgba(5,12,24,.94)'; x.fillRect(0, 0, W, H);
  x.strokeStyle = 'rgba(120,180,255,.35)'; x.lineWidth = 2; x.strokeRect(2, 2, W - 4, H - 4);
  for (let i = 0; i < 38; i++) {
    const h = 10 + rnd() * 72;
    x.fillStyle = i % 9 === 4 ? 'rgba(255,176,70,.96)' : 'rgba(86,206,255,.88)';
    x.fillRect(22 + i * 11.4, H - 16 - h, 7, h);
  }
  x.strokeStyle = 'rgba(255,255,255,.92)'; x.lineWidth = 2.4; x.beginPath();
  for (let i = 0; i <= 48; i++) { const px = 460 + i * 6, py = 70 + Math.sin(i * .4) * 18 + (rnd() - .5) * 14; i ? x.lineTo(px, py) : x.moveTo(px, py); }
  x.stroke();
  [[460, 22], [560, 22], [660, 22]].forEach(([px, py], i) => {
    x.fillStyle = i === 1 ? 'rgba(255,176,70,.95)' : 'rgba(86,206,255,.9)'; x.fillRect(px, py, 70, 12);
    x.fillStyle = 'rgba(190,210,235,.5)'; x.fillRect(px, py + 18, 44, 5);
  });
  return c;
}

/* a variable-message sign: two lines of amber LED text */
function texSign() {
  const W = 1024, H = 288, c = cvs(W, H), x = c.getContext('2d');
  x.fillStyle = '#070b12'; x.fillRect(0, 0, W, H);
  x.textAlign = 'center'; x.textBaseline = 'middle';
  const dots = (s, y, size, wt) => {
    x.font = wt + ' ' + size + 'px "Be Vietnam Pro", system-ui, sans-serif';
    x.shadowColor = 'rgba(255,170,60,.95)'; x.shadowBlur = 22;
    x.fillStyle = '#ffb454'; x.fillText(s, W / 2, y);
    x.shadowBlur = 0;
  };
  dots('TRUNG TÂM ĐIỀU HÀNH', 92, 74, 600);
  dots('AIRSCOPE  ·  ĐÔ THỊ', 196, 58, 500);
  x.globalCompositeOperation = 'destination-out';                                  /* LED pitch */
  x.fillStyle = 'rgba(0,0,0,.34)';
  for (let yy = 0; yy < H; yy += 6) x.fillRect(0, yy, W, 2);
  x.globalCompositeOperation = 'source-over';
  return c;
}

/* one ginkgo leaf — a fan with a notch in its crown and veins running out of
   the stalk — white on transparent, tinted per instance. The veins darken the
   colour but leave the alpha alone, so alpha-tested instances keep a solid
   silhouette instead of turning to lace. */
function texLeaf() {
  const S = 128, c = cvs(S, S), x = c.getContext('2d');
  x.fillStyle = '#fff'; x.beginPath();
  x.moveTo(S * .5, S * .98);
  x.bezierCurveTo(S * .42, S * .80, S * .08, S * .64, S * .05, S * .32);
  x.bezierCurveTo(S * .10, S * .10, S * .34, S * .04, S * .47, S * .15);
  x.lineTo(S * .50, S * .36);
  x.lineTo(S * .53, S * .15);
  x.bezierCurveTo(S * .66, S * .04, S * .90, S * .10, S * .95, S * .32);
  x.bezierCurveTo(S * .92, S * .64, S * .58, S * .80, S * .5, S * .98);
  x.fill();
  x.globalCompositeOperation = 'source-atop';
  x.strokeStyle = 'rgba(0,0,0,.20)'; x.lineWidth = 1.4;
  for (let i = 0; i < 11; i++) {
    const a = (i / 10 - .5) * 2.1;
    x.beginPath(); x.moveTo(S * .5, S * .95);
    x.lineTo(S * .5 + Math.sin(a) * S * .62, S * .95 - Math.cos(a) * S * .84);
    x.stroke();
  }
  x.globalCompositeOperation = 'source-over';
  return c;
}

/* the lobby behind the operations centre's glass: warm light pooling from the
   ceiling, a reception desk, a few people standing in it */
function texLobby() {
  const W = 1024, H = 320, c = cvs(W, H), x = c.getContext('2d'), rnd = mulberry32(19);
  const g = x.createLinearGradient(0, 0, 0, H);
  g.addColorStop(0, 'rgb(150,112,70)'); g.addColorStop(.55, 'rgb(232,182,120)'); g.addColorStop(1, 'rgb(255,214,150)');
  x.fillStyle = g; x.fillRect(0, 0, W, H);
  for (let i = 0; i < 9; i++) {
    const cx = (i + .5) * W / 9, rg = x.createRadialGradient(cx, 0, 4, cx, 0, 150);
    rg.addColorStop(0, 'rgba(255,240,210,.55)'); rg.addColorStop(1, 'rgba(255,240,210,0)');
    x.fillStyle = rg; x.fillRect(cx - 150, 0, 300, 170);
  }
  for (let i = 0; i < 7; i++) {
    const px = rnd() * W, h = 120 + rnd() * 40;
    x.fillStyle = 'rgba(40,24,18,.78)';
    x.beginPath(); x.ellipse(px, H - h, 9, 11, 0, 0, TAU); x.fill();
    x.fillRect(px - 8, H - h + 10, 16, h * .46);
    x.fillRect(px - 7, H - h * .56, 5, h * .56); x.fillRect(px + 2, H - h * .56, 5, h * .56);
  }
  x.fillStyle = 'rgba(30,20,16,.85)'; x.fillRect(W * .36, H - 54, W * .28, 54);
  x.fillStyle = 'rgba(255,196,120,.9)'; x.fillRect(W * .36, H - 56, W * .28, 3);
  return c;
}

/* the night sky itself: indigo at altitude, going to the fog colour at the
   horizon so the backdrop and the depth cue meet without a seam, and the amber
   wash of a city's own light underneath */
function texSky() {
  const W = 512, H = 512, c = cvs(W, H), x = c.getContext('2d');
  const g = x.createLinearGradient(0, 0, 0, H);
  g.addColorStop(0, 'rgb(4,8,19)');     g.addColorStop(.34, 'rgb(9,18,40)');
  g.addColorStop(.66, 'rgb(17,31,62)'); g.addColorStop(.88, 'rgb(34,50,86)');
  g.addColorStop(1, 'rgb(20,32,58)');
  x.fillStyle = g; x.fillRect(0, 0, W, H);
  x.globalAlpha = .30; x.globalCompositeOperation = 'overlay';
  x.drawImage(fbmCanvas(W, H, 313, 5, 3, .9), 0, 0);
  x.globalAlpha = 1; x.globalCompositeOperation = 'source-over';
  const wg = x.createRadialGradient(W * .5, H * .98, 4, W * .5, H * .98, W * .62);
  wg.addColorStop(0, 'rgba(255,148,66,.30)'); wg.addColorStop(.5, 'rgba(210,104,52,.10)');
  wg.addColorStop(1, 'rgba(0,0,0,0)');
  x.fillStyle = wg; x.fillRect(0, 0, W, H);
  const rnd = mulberry32(881);
  for (let i = 0; i < 300; i++) {
    const sx = rnd() * W, sy = rnd() * H * .7, r = .5 + rnd() * rnd() * 1.5;
    x.fillStyle = 'rgba(214,230,255,' + (.10 + rnd() * .36) * (1 - sy / H) + ')';
    x.beginPath(); x.arc(sx, sy, r, 0, TAU); x.fill();
  }
  return c;
}

/* a skyline strip: towers with setbacks and spires, a scatter of lit windows,
   and the red aviation lights that blink on the tallest of them */
function texSkyline(seed, o) {
  o = o || {};
  const W = 2048, H = 512, c = cvs(W, H), x = c.getContext('2d'), r = mulberry32(seed);
  const wins = [], cool = [], beacons = [];
  let px = -10;
  x.fillStyle = o.body || '#070b14';
  while (px < W + 10) {
    const w = 34 + r() * (o.maxW || 110), tall = r() < (o.tall || .2);
    const h = tall ? H * (.62 + r() * .34) : H * (.14 + r() * .34);
    x.fillRect(px, H - h, w, h + 2);
    if (tall) {
      const s1 = w * .64, s2 = w * .30;
      x.fillRect(px + (w - s1) / 2, H - h - H * .05, s1, H * .05 + 1);
      x.fillRect(px + (w - s2) / 2, H - h - H * .10, s2, H * .05 + 1);
      x.fillRect(px + w / 2 - 1.5, H - h - H * .17, 3, H * .07 + 1);
      beacons.push([px + w / 2, H - h - H * .17]);
    }
    for (let wy = H - h + 10; wy < H - 6; wy += 11)
      for (let wx = px + 6; wx < px + w - 6; wx += 9)
        if (r() < (o.density || .12)) (r() < .74 ? wins : cool).push([wx, wy]);
    px += w + r() * 4;
  }
  x.fillStyle = 'rgba(255,190,110,.72)'; wins.forEach(q => x.fillRect(q[0], q[1], 4, 6));
  x.fillStyle = 'rgba(190,225,255,.62)'; cool.forEach(q => x.fillRect(q[0], q[1], 4, 6));
  beacons.forEach(q => {
    const g = x.createRadialGradient(q[0], q[1], 0, q[0], q[1], 14);
    g.addColorStop(0, 'rgba(255,70,56,.95)'); g.addColorStop(1, 'rgba(255,70,56,0)');
    x.fillStyle = g; x.fillRect(q[0] - 14, q[1] - 14, 28, 28);
  });
  return c;
}

/* the lunar disc, kept as it was — its colour is applied once, on the material */
//@grab:texMoon

/* soft round falloff — haze, embers, glows */
//@grab:texGlow

//@grab:texWisp

/* ---------------------------------------------- 3 · the foreground cut-outs
   Painted at high resolution with a ragged alpha edge, then hung in front of
   the type as real geometry so they parallax and sway.                    */
/* ornamental grass in a median planting — cool blades, a lamp's amber on the crest */
//@grab:texGrassCutout

/* concrete road barriers, a bollard and a cone — the hard edge of the street */
function texBarrierCutout(seed, opt) {
  opt = opt || {};
  const W = opt.w || 1536, H = opt.h || 1024;
  const c = cvs(W, H), x = c.getContext('2d'), rnd = mulberry32(seed);
  const items = opt.items || [[.04, .42, .34], [.40, .40, .32], [.74, .30, .22]];
  const base = H - 6;
  items.forEach(([u, wf, hf], bi) => {
    const bx = u * W, bw = wf * W, bh = hf * H, t = bw * .16, s = bh * .34;
    const g = x.createLinearGradient(0, base - bh, 0, base);
    g.addColorStop(0, 'rgb(' + (62 - bi * 4) + ',74,92)'); g.addColorStop(.55, 'rgb(34,43,58)'); g.addColorStop(1, 'rgb(13,19,29)');
    x.beginPath();
    x.moveTo(bx, base); x.lineTo(bx + bw * .04, base - s); x.lineTo(bx + t, base - bh);
    x.lineTo(bx + bw - t, base - bh); x.lineTo(bx + bw - bw * .04, base - s); x.lineTo(bx + bw, base); x.closePath();
    x.fillStyle = g; x.fill();
    x.save(); x.clip();
    x.globalCompositeOperation = 'overlay'; x.globalAlpha = .6;
    x.drawImage(fbmCanvas(512, 256, seed + bi * 31, 6, 4, 1.1), bx, base - bh, bw, bh);
    x.globalAlpha = 1; x.globalCompositeOperation = 'source-over';
    for (let i = 0; i < 160; i++) {                          /* pitting and scuffs */
      x.fillStyle = rnd() > .5 ? 'rgba(0,0,0,.22)' : 'rgba(170,200,240,.06)';
      x.fillRect(bx + rnd() * bw, base - rnd() * bh, 1 + rnd() * 3, 1 + rnd() * 3);
    }
    x.restore();
    x.strokeStyle = 'rgba(160,196,255,.34)'; x.lineWidth = 4;                 /* lit top edge */
    x.beginPath(); x.moveTo(bx + t, base - bh); x.lineTo(bx + bw - t, base - bh); x.stroke();
    const ry = base - bh * .56;                                                 /* reflector */
    x.shadowColor = 'rgba(255,170,50,.9)'; x.shadowBlur = 24;
    x.fillStyle = '#ffc25a'; x.fillRect(bx + bw * .34, ry, bw * .32, bh * .06);
    x.shadowBlur = 0;
    if (opt.hazard && bi === 1) {                                               /* hazard chevrons */
      x.save(); x.beginPath(); x.rect(bx + bw * .12, base - bh * .86, bw * .76, bh * .2); x.clip();
      for (let k = -4; k < 14; k++) { x.fillStyle = k % 2 ? '#0a0f18' : '#ffb02e'; x.save(); x.translate(bx + bw * .12 + k * bw * .07, base - bh * .86); x.transform(1, 0, -.6, 1, 0, 0); x.fillRect(0, 0, bw * .07, bh * .2); x.restore(); }
      x.restore();
    }
  });
  if (opt.bollards) opt.bollards.forEach(([u, hf]) => {
    const bx = u * W, bw = W * .034, bh = H * hf;
    const g = x.createLinearGradient(bx, 0, bx + bw, 0);
    g.addColorStop(0, 'rgb(60,74,96)'); g.addColorStop(.5, 'rgb(30,40,56)'); g.addColorStop(1, 'rgb(12,18,28)');
    x.fillStyle = g; x.beginPath(); x.roundRect ? x.roundRect(bx, base - bh, bw, bh, bw * .5) : x.rect(bx, base - bh, bw, bh); x.fill();
    x.shadowColor = 'rgba(255,170,50,.9)'; x.shadowBlur = 20; x.fillStyle = '#ffc25a';
    x.fillRect(bx, base - bh + bh * .12, bw, bh * .05); x.shadowBlur = 0;
  });
  if (opt.cone) {
    const [u, hf] = opt.cone, cx2 = u * W, ch = H * hf, cw = ch * .42;
    const g = x.createLinearGradient(0, base - ch, 0, base);
    g.addColorStop(0, '#ff9a3e'); g.addColorStop(1, '#b8420c');
    x.fillStyle = g; x.beginPath(); x.moveTo(cx2 - cw / 2, base); x.lineTo(cx2 - cw * .12, base - ch); x.lineTo(cx2 + cw * .12, base - ch); x.lineTo(cx2 + cw / 2, base); x.fill();
    x.fillStyle = '#e8eef8'; x.fillRect(cx2 - cw * .3, base - ch * .62, cw * .6, ch * .13);
    x.fillStyle = '#0a0f18'; x.fillRect(cx2 - cw * .62, base - ch * .06, cw * 1.24, ch * .06);
  }
  const rb = x.createLinearGradient(W, 0, 0, 0);                               /* a street lamp's amber from the right */
  x.globalCompositeOperation = 'source-atop';
  rb.addColorStop(0, 'rgba(255,150,60,.16)'); rb.addColorStop(.7, 'rgba(0,0,0,0)');
  x.fillStyle = rb; x.fillRect(0, 0, W, H);
  x.globalCompositeOperation = 'source-over';
  return c;
}

/* a street-tree bough leaning into the top of frame */
//@grab:texBranchCutout
