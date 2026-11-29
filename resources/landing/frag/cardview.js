/* How a card's live view reaches the frame.

   The view is a second camera on the same scene, drawn into a small buffer of its
   own. It used to be pasted into the frame after the scene had been drawn: one more
   render() into the multisampled scene buffer, and three.js resolves that whole
   1280 × 720 half-float target at the end of every render() into one, scissor or
   not. For a 205 × 128 card that was ≈ 3.5 ms a frame on the Intel iGPU (1.8 ms
   once the depth stopped being resolved, see render.js), all of it the resolve. The
   view is now a quad in the scene itself, drawn last in the same pass and on a layer
   only the main camera draws, so the card cameras never see it: the same pixels, one
   resolve instead of two. `?cards=blit` brings the old paste back, for comparing. */
let CARD_QUADS = WANT_POST && qs('cards', 'quad') !== 'blit';
const CARD_VS = 'uniform vec4 uRect;\nvarying vec2 vUv;\nvoid main(){ vUv = uv; gl_Position = vec4( mix( uRect.xy, uRect.zw, uv ), 0.0, 1.0 ); }';
const CARD_FS = 'uniform sampler2D tS;\nvarying vec2 vUv;\nvoid main(){ gl_FragColor = vec4( texture2D( tS, vUv ).rgb, 1.0 ); }';

function cardQuad(C) {
  if (C.quad) return C.quad;
  const q = new THREE.Mesh(new THREE.PlaneGeometry(2, 2), new THREE.ShaderMaterial({
    uniforms: { tS: { value: null }, uRect: { value: new THREE.Vector4() } },
    vertexShader: CARD_VS, fragmentShader: CARD_FS,
    blending: THREE.NoBlending, transparent: true, depthTest: false, depthWrite: false
  }));
  q.frustumCulled = false; q.visible = false;
  q.renderOrder = 1000;                       /* after every veil, flare and sheet */
  q.layers.set(1); camera.layers.enable(1);   /* the card cameras stay on layer 0 */
  scene.add(q);
  return (C.quad = q);
}

/* the screen rect of a card whose view belongs in this frame, or null */
function liveRect(C) {
  const r = C.el.getBoundingClientRect();
  if (r.bottom < -40 || r.top > vpH() + 40 || r.width < 4) return null;
  if (cardAlpha(C.el) < .995) return null;
  /* a card carrying cloth has no background left of its own, so the paste would
     show through the fabric's rounded corners and past its edges */
  if (C.el.classList.contains('on-cloth')) return null;
  return r;
}

/* the card's buffer, redrawn when it is moving, dirty, or its slot in the refresh
   rota comes round — the views are static, so four scene traversals a frame buy nothing */
function cardView(C, i, r) {
  const buf = cardBuffer(C, r.width, r.height), u = C.cam.userData;
  if (C.dirty || Math.abs(u.push - u.want) > .002 || (FRAME + i * 7) % 24 === 0) {
    aimCard(C, r.width / r.height);
    renderer.setRenderTarget(buf);
    renderer.render(scene, C.cam);            /* clears the buffer first, like every render() */
    C.dirty = false;
  }
  return buf;
}

/* before the scene is drawn: refresh the views that are due and put each live
   card's quad over its rectangle. The rectangle is the one the paste used — the
   same four integers, truncated the way gl.viewport truncates them. */
function stageCards() {
  const W = POST.scene.width, H = POST.scene.height, pr = renderer.getPixelRatio();
  for (let i = 0; i < CARDS.length; i++) {
    const C = CARDS[i], q = cardQuad(C), r = liveRect(C);
    q.visible = !!r;
    if (!r) continue;
    const buf = cardView(C, i, r);
    const x = Math.trunc(r.left * pr), y = Math.trunc((vpH() - r.bottom) * pr), w = Math.trunc(r.width * pr), h = Math.trunc(r.height * pr);
    q.material.uniforms.uRect.value.set(2 * x / W - 1, 2 * y / H - 1, 2 * (x + w) / W - 1, 2 * (y + h) / H - 1);
    q.material.uniforms.tS.value = buf.texture;
  }
}

/* after the scene: the paste (`?cards=blit`, and the no-post debug path) */
function renderCards(rt) {
  if (!CARDS.length) return;
  let drew = false;
  for (let i = 0; i < CARDS.length; i++) {
    const C = CARDS[i], r = liveRect(C);
    if (!r) continue;
    if (!WANT_POST) {                              /* debug path: straight in */
      setRegion(rt, r.left, vpH() - r.bottom, r.width, r.height);
      renderer.clear(true, true, false);
      aimCard(C, r.width / r.height);
      renderer.render(scene, C.cam);
      drew = true; continue;
    }
    const buf = cardView(C, i, r);
    setRegion(rt, r.left, vpH() - r.bottom, r.width, r.height);
    POST.up.blending = THREE.NoBlending;
    POST.up.uniforms.uAmt.value = 1;
    POST.up.uniforms.tS.value = buf.texture;
    pass(POST.up, rt);
    drew = true;
  }
  if (drew) clearRegion(rt);
}

