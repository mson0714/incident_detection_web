
/* ------------------------------- the transparent-PNG foreground layers */
//@grab:cutoutMaterial

/* The cells of a sheet that hold anything the alpha test could let through, as an
   index buffer. Each sheet covers the whole frame but the grass, the barriers and
   the bough only fill part of their canvas, and the alpha test fetches the texture
   for every pixel of the empty rest before throwing it away: six frame-sized sheets
   in the hero. The other cells are dropped here; the vertices stay where they are,
   so the sway, the feathering and every pixel that survives are untouched. A cell
   counts as empty only if no texel within MARGIN of it has any alpha at all, which
   is further than the texture filter reaches. */
function litCells(geo, cv, gx, gy) {
  const MARGIN = 16, w = cv.width, h = cv.height, px = cv.getContext('2d').getImageData(0, 0, w, h).data;
  const src = geo.index.array, out = [];
  for (let j = 0; j < gy; j++) for (let i = 0; i < gx; i++) {
    const x0 = Math.max(0, (i * w / gx | 0) - MARGIN), x1 = Math.min(w, Math.ceil((i + 1) * w / gx) + MARGIN);
    const y0 = Math.max(0, (j * h / gy | 0) - MARGIN), y1 = Math.min(h, Math.ceil((j + 1) * h / gy) + MARGIN);
    let lit = false;
    for (let y = y0; y < y1 && !lit; y++) for (let x = x0; x < x1; x++) if (px[(y * w + x) * 4 + 3]) { lit = true; break; }
    if (lit) for (let k = (j * gx + i) * 6, e = k + 6; k < e; k++) out.push(src[k]);
  }
  return new THREE.BufferAttribute(new src.constructor(out), 1);
}

function buildForeground() {
  /* the plane widths are sized against the frustum at their own depth: a
     26-unit sheet two metres from the lens only shows its middle tenth */
  const layers = [
    /* name        canvas                                                                     x     y     z     w     h   sway */
    ['grassFar',  texGrassCutout(101, { crest: .30, peak: .46, wide: .42, blades: 11000, len: 34, warm: .70, crest2: .46, crest3: .40, tintR: .78, tintB: 1.14 }),
                  -3.4,  2.85, -0.4, 24, 12, .040],
    ['barrierLeft', texBarrierCutout(404, { items: [[.02, .40, .44], [.38, .38, .40], [.72, .30, .32]], hazard: true }),
                  -7.2,  2.55,  1.8, 17, 11.3, .010],
    ['grassMid',  texGrassCutout(202, { crest: .60, peak: .55, wide: .40, blades: 13000, len: 40, warm: .95, crest2: -.44, crest3: .34, tintR: .78, tintB: 1.14 }),
                   3.9,  2.86,  3.6, 15,  7.5, .062],
    ['grassNear', texGrassCutout(303, { crest: .42, peak: .62, wide: .48, blades: 16000, len: 50, warm: .85, crest2: .42, crest3: .44, tintR: .78, tintB: 1.14 }),
                  -1.9,  2.92,  5.6, 12,  6, .092],
    ['bough',     texBranchCutout(505), 4.6, 2.95, 6.4, 13, 8.7, .045],
    ['barrierNear', texBarrierCutout(606, { items: [[.04, .52, .60], [.62, .34, .46]], bollards: [[.57, .40]], cone: [.92, .30] }),
                  -6.6,  1.70,  6.0, 9, 6, .008]
  ];
  WORLD.fg = [];
  layers.forEach(L => {
    const m = new THREE.Mesh(new THREE.PlaneGeometry(L[5], L[6], 12, 12), cutoutMaterial(L[1], L[7]));
    m.userData.cells = m.geometry.index;                  /* the full grid, for comparing against it */
    m.geometry.setIndex(litCells(m.geometry, L[1], 12, 12));
    m.position.set(L[2], L[3], L[4]);
    m.renderOrder = 20 + WORLD.fg.length;
    m.name = L[0];
    m.frustumCulled = false;
    scene.add(m);
    WORLD.fg.push(m);
  });
}

