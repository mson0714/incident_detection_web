/* the plate: the card's own still, cover-cropped, carrying the scrims the CSS
   used to lay over it — baked in so they ripple with the cloth instead of
   sitting flat on top of it. The caption rides the top edge (the near plane
   of foliage and facades owns the bottom), so the heavier scrim is up there. */
function clothPlate(img, w, h) {
  const c = cvs(Math.max(1, w | 0), Math.max(1, h | 0)), x = c.getContext('2d');
  const s = Math.max(c.width / img.width, c.height / img.height);
  const dw = img.width * s, dh = img.height * s;
  x.drawImage(img, (c.width - dw) / 2, (c.height - dh) / 2, dw, dh);
  let g = x.createLinearGradient(0, 0, 0, c.height);
  g.addColorStop(.36, 'rgba(4,8,16,.05)'); g.addColorStop(1, 'rgba(4,8,16,.60)');
  x.fillStyle = g; x.fillRect(0, 0, c.width, c.height);
  g = x.createLinearGradient(0, 0, 0, c.height);
  g.addColorStop(0, 'rgba(4,8,16,.70)'); g.addColorStop(.36, 'rgba(4,8,16,0)');
  x.fillStyle = g; x.fillRect(0, 0, c.width, c.height);
  return c;
}

/* The one lit object in a still: the cell that stands furthest above its own
   surroundings — a lamp head against a dark street, where a crosswalk or a lit
   facade is bright but no brighter than what is around it — and bright in every
   channel, since gold foliage is only bright in two. Returned as a point in the
   picture (u right, v down, both 0..1). The outer margin is skipped, since the
   frame crops it and a halo there would sit on the edge. */
function findLight(cv) {
  const W = 48, H = Math.max(2, Math.round(W * cv.height / cv.width)), M = 3, R = 4;
  const w = cv.width, h = cv.height, d = cv.getContext('2d').getImageData(0, 0, w, h).data;
  /* box-averaged on the grid: a resampled draw would skip over a lamp head and
     land on grain instead */
  const L = new Float32Array(W * H), B = new Float32Array(W * H), N = new Float32Array(W * H);
  for (let y = 0; y < h; y += 2) {
    const j = Math.min(H - 1, (y * H / h) | 0);
    for (let x = 0; x < w; x += 2) {
      const k = j * W + Math.min(W - 1, (x * W / w) | 0), o = (y * w + x) * 4;
      L[k] += d[o] * .3 + d[o + 1] * .59 + d[o + 2] * .11; B[k] += d[o + 2]; N[k]++;
    }
  }
  for (let k = 0; k < W * H; k++) { L[k] /= N[k] || 1; B[k] /= N[k] || 1; }
  let best = -1e9, bi = 0;
  for (let j = M; j < H - M; j++) for (let i = M; i < W - M; i++) {
    let s = 0, n = 0;
    for (let b = -R; b <= R; b++) for (let a = -R; a <= R; a++) {
      const ii = i + a, jj = j + b;
      if (ii >= 0 && jj >= 0 && ii < W && jj < H) { s += L[jj * W + ii]; n++; }
    }
    const score = (L[j * W + i] - s / n) * Math.pow(B[j * W + i] / 255, 1.2);
    if (score > best) { best = score; bi = j * W + i; }
  }
  return [((bi % W) + .5) / W, (((bi / W) | 0) + .5) / H];
}

/* The better answer, when the scene knows where its own lights are: the
   strongest light sprite in that card's view, found by projecting the scene's
   light list through the card's camera (u right, v down, 0..1 in the still). */
function flareLight(cam, aspect) {
  const keep = cam.aspect;
  cam.aspect = aspect; cam.updateProjectionMatrix(); cam.updateMatrixWorld(true);
  const v = new THREE.Vector3();
  let best = 0, at = null;
  FLARES.forEach(f => {
    v.set(f[0], f[1], f[2]);
    const d = v.distanceTo(cam.position);
    v.project(cam);
    /* the frames are wider than the portrait still, so they crop its top and
       bottom: only the middle of it is certain to be on the card */
    if (v.z > 1 || Math.abs(v.x) > .8 || Math.abs(v.y) > .5) return;
    const s = f[3] * f[7] / Math.max(3, d);
    if (s > best) { best = s; at = [(v.x + 1) / 2, (1 - v.y) / 2]; }
  });
  cam.aspect = keep; cam.updateProjectionMatrix();
  return at;
}

/* The glow over each card sits on that card's lit object, wherever the frame's
   own shape (it changes with the layout and the viewport) puts it after the
   still has been cover-cropped into it. */
function placeGlows() {
  CARDS.forEach(C => {
    const g = C.el.querySelector('.glow'), L = C.light, s = C.still;
    if (!g || !L || !s) return;
    const W = C.el.offsetWidth, H = C.el.offsetHeight;
    if (W < 4 || H < 4) return;
    const k = Math.max(W / s.width, H / s.height);
    g.style.setProperty('--gx', ((L[0] * s.width * k + (W - s.width * k) / 2) / W * 100).toFixed(1) + '%');
    g.style.setProperty('--gy', ((L[1] * s.height * k + (H - s.height * k) / 2) / H * 100).toFixed(1) + '%');
  });
}

/* ============================================================ the stills
   The cards hang a picture of the city on their cloth, and nothing here is a
   picture until the city exists. So each one is taken from the scene itself:
   the card's camera renders into a half-float buffer, a small bloom chain lifts
   the lights, the same composite that grades the page grades the plate, and the
   result is read back into a canvas. The plate is then the card's background —
   what the cloth carries, and what a touch screen with no cloth shows.      */
function snapView(cam, W, H) {
  const O = { minFilter: THREE.LinearFilter, magFilter: THREE.LinearFilter, type: THREE.HalfFloatType, depthBuffer: false, stencilBuffer: false };
  const src = new THREE.WebGLRenderTarget(W, H, Object.assign({}, O, { depthBuffer: true, samples: 2 }));
  const out = new THREE.WebGLRenderTarget(W, H, { minFilter: THREE.LinearFilter, magFilter: THREE.LinearFilter,
    type: THREE.UnsignedByteType, depthBuffer: false, stencilBuffer: false });
  const L = [], keep = {};
  let lw = Math.max(2, W >> 1), lh = Math.max(2, H >> 1);
  for (let i = 0; i < 3; i++) {
    L.push({ a: new THREE.WebGLRenderTarget(lw, lh, O), b: new THREE.WebGLRenderTarget(lw, lh, O), w: lw, h: lh });
    lw = Math.max(2, lw >> 1); lh = Math.max(2, lh >> 1);
  }
  const prevAspect = cam.aspect;
  cam.aspect = W / H; cam.updateProjectionMatrix();
  flareScale(cam.fov, H);
  renderer.setRenderTarget(src); renderer.clear(true, true, false);
  renderer.render(scene, cam);

  POST.bright.uniforms.tS.value = src.texture;
  pass(POST.bright, L[0].a);
  for (let i = 0; i < L.length; i++) {
    if (i > 0) { POST.up.blending = THREE.NoBlending; POST.up.uniforms.uAmt.value = 1; POST.up.uniforms.tS.value = L[i - 1].a; pass(POST.up, L[i].a); }
    POST.blur.uniforms.tS.value = L[i].a; POST.blur.uniforms.uDir.value.set(1 / L[i].w, 0); pass(POST.blur, L[i].b);
    POST.blur.uniforms.tS.value = L[i].b; POST.blur.uniforms.uDir.value.set(0, 1 / L[i].h); pass(POST.blur, L[i].a);
  }
  POST.up.blending = THREE.AdditiveBlending; POST.up.uniforms.uAmt.value = .52;
  for (let i = L.length - 1; i > 0; i--) { POST.up.uniforms.tS.value = L[i].a; pass(POST.up, L[i - 1].a, true); }

  const U = POST.comp.uniforms;
  keep.res = U.uRes.value.clone(); keep.vig = U.uVig.value; keep.ca = U.uCA.value; keep.gr = U.uGrain.value; keep.fade = U.uFade.value;
  U.tS.value = src.texture; U.tB.value = L[0].a;
  U.uRes.value.set(W, H); U.uVig.value = .55; U.uCA.value = 0; U.uGrain.value = .012; U.uFade.value = 1;
  pass(POST.comp, out);
  U.uRes.value.copy(keep.res); U.uVig.value = keep.vig; U.uCA.value = keep.ca; U.uGrain.value = keep.gr; U.uFade.value = keep.fade;
  POST.up.blending = THREE.AdditiveBlending;

  const px = new Uint8Array(W * H * 4);
  renderer.readRenderTargetPixels(out, 0, 0, W, H, px);
  renderer.setRenderTarget(null);
  const c = cvs(W, H), x = c.getContext('2d'), im = x.createImageData(W, H), d = im.data;
  for (let y = 0; y < H; y++) d.set(px.subarray((H - 1 - y) * W * 4, (H - y) * W * 4), y * W * 4);
  x.putImageData(im, 0, 0);
  cam.aspect = prevAspect; cam.updateProjectionMatrix();
  src.dispose(); out.dispose(); L.forEach(l => { l.a.dispose(); l.b.dispose(); });
  return c;
}

/* Every card and the hero window get their own still, set as the element's
   background under the same scrim the stylesheet used to lay over a photograph. */
function buildStills() {
  if (!WANT_POST) return;
  CARDS.forEach(C => {
    const host = C.el, portrait = host.classList.contains('card-fr');
    const still = snapView(C.cam, portrait ? 720 : 800, portrait ? 900 : 500);
    C.still = still;
    if (portrait) C.light = flareLight(C.cam, 720 / 900) || findLight(still);
    const scrim = portrait ? 'linear-gradient(180deg,rgba(4,8,16,.70),rgba(4,8,16,0) 36%), linear-gradient(180deg,rgba(4,8,16,.05) 36%,rgba(4,8,16,.60) 100%)'
                           : 'linear-gradient(180deg, rgba(4,8,16,.04) 24%, rgba(4,8,16,.48) 100%)';
    host.style.background = scrim + ', url(' + still.toDataURL('image/jpeg', .9) + ') center / cover no-repeat';
  });
  placeGlows();
}

/* The fabric is drawn at the page's own pixel ratio — the same cap, times the
   governor's scale — so a machine that has to give up pixels gives them up in
   the three cloth canvases as well as in the scene. They are the other big
   fill on the page: a window and its bleed, at full density, each with its own
   multisampled buffer. */
const CLOTHS = [];
const clothRatio = () => Math.min(devicePixelRatio || 1, DPR_CAP) * PERF.scale;

function buildCardCloth() {
  if (COARSE) return;                     /* no pointer to brush it with */
  CARDS.forEach(C => {
    const fr = C.el, img = C.still;
    if (!img || !fr.classList.contains('card-fr')) return;
    const dpr = Math.min(devicePixelRatio || 1, 2);
    let plate = null, pw = 0, ph = 0;
    const get = () => {
      const w = Math.round(fr.clientWidth * dpr), h = Math.round(fr.clientHeight * dpr);
      if (!plate || w !== pw || h !== ph) { plate = clothPlate(img, w, h); pw = w; ph = h; }
      return plate;
    };
    const out = document.createElement('canvas');
    out.className = 'cloth-out'; out.setAttribute('aria-hidden', 'true');
    fr.appendChild(out);
    const inst = createCloth(out, get, { wind: 3, speed: .5, amplitude: 30, drape: 40,
      brush: 2.05, brushSize: 150, damping: 1, light: .5, sheen: .1, shadow: .25,
      cornerRadius: 20, perspective: 1200, pin: 'top' });
    /* only hide the card's own painting once the fabric is really carrying it */
    if (!inst) { out.remove(); return; }
    CLOTHS.push(inst);
    fr.classList.add('on-cloth');
    const card = fr.closest('.card') || fr;
    card.addEventListener('pointerenter', () => inst.setEdge(.185), { passive: true });
    card.addEventListener('pointerleave', () => inst.setEdge(.048), { passive: true });
  });
}

