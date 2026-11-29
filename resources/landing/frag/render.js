let FRAME = 0;
/* render() clears whatever it draws into before it draws, so the clears this used
   to make by hand ahead of it — the scene buffer, each card's buffer, every quad
   pass — never did anything the render itself did not do again. */
function render() {
  FRAME++;
  if (CARD_QUADS) stageCards();
  renderer.setRenderTarget(WANT_POST ? POST.scene : null);
  /* Nothing reads this target's depth, but three r149 resolves it along with the
     colour at the end of every render() into a multisampled target — ≈ 1.8 ms a
     resolve at 1280 × 720 on the Intel iGPU — unless it is told to ignore it, the
     way its own WebXR path does. The flag lives with the target's properties, which
     a resize throws away, so it is set again each frame. */
  if (WANT_POST && POST.scene.samples > 0 && renderer.properties) renderer.properties.get(POST.scene).__ignoreDepthValues = true;
  flareScale(camera.fov, renderer.domElement.height);
  renderer.render(scene, camera);
  clothRun(renderer.getContext());              /* the fabrics' frames, if the paving did not run them (clothsched.js) */
  if (!CARD_QUADS) renderCards(WANT_POST ? POST.scene : null);
  renderer.setRenderTarget(null);
  if (WANT_POST) {
    POST.comp.uniforms.uT.value = clock;
    POST.comp.uniforms.uFade.value = fadeIn;
    renderPost();
  }
}

