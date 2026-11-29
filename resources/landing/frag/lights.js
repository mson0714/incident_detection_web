function buildLights() {
  scene.add(new THREE.HemisphereLight(0x4a6ca8, 0x080a12, .20));

  const key = new THREE.DirectionalLight(0xa4c0ff, 1.05);
  key.position.set(2.6, 21, 2.5);
  key.target.position.set(0, 2.2, -12.5); scene.add(key.target);
  if (WANT_SHADOW) {
    key.castShadow = true;
    const S = LOW ? 1024 : 2048;
    key.shadow.mapSize.set(S, S);
    const c = key.shadow.camera;
    c.left = -26; c.right = 26; c.top = 34; c.bottom = -16; c.near = 3; c.far = 78;
    key.shadow.bias = -0.0012; key.shadow.normalBias = .035; key.shadow.radius = 2.2;
  }
  scene.add(key); WORLD.key = key;

  /* skyglow from the moon's side: no shadow, no fill, purely a rim down the
     right-hand face of every tower — without it the skyline is a flat cut-out */
  const moonKey = new THREE.DirectionalLight(0x86a8ff, .55);
  moonKey.position.set(26, 30, -60);
  moonKey.target.position.set(0, 8, -40); scene.add(moonKey.target);
  scene.add(moonKey);

  /* Point lights are the one lighting cost that grows with what is on screen:
     three.js runs every light's shading on every lit fragment, in range or not
     (≈ 1.1 ms a frame each at 1280×720 on the Intel iGPU). Seven are kept — the
     four street lamps in world3.js and the three below. A blue glow on the hall
     sign and a blue fill over the flight used to be two more; with them gone the
     picture moves by under 0.3 of 255 on average in every chapter (no 64 px
     tile by more than 7, and that one is the hall sign), so they were not worth
     2.3 ms. Merging more of them looked worse for a few percent more: see the
     README ("Hiệu năng"). */

  /* The centre's own light. It pools on the podium and the head of the flight
     and nothing else — a range that reaches the tower turns the whole building
     into a lantern and the silhouette disappears. */
  const hallL = new THREE.PointLight(0xffc27a, 2.4, 16, 2);
  hallL.position.set(0, PODIUM + 1.4, CIVIC_Z + 9.0); scene.add(hallL); WORLD.hallLight = hallL;

  /* the moon itself throws little, but this blue high on the right is the
     biggest single light in the frame: it is the right-hand face of the trees,
     the towers and the flight, and keeps the moon attached to the scene */
  const moonL = new THREE.PointLight(0x7aa4ff, 2.2, 46, 2);
  moonL.position.set(11.0, 17.0, -24.0); scene.add(moonL); WORLD.moonLight = moonL;

  /* the flight is the spine of the composition — without a lamp of its own it
     falls into the same black as the ground and the eye has nothing to climb */
  const stairL = new THREE.PointLight(0xffa049, 4.2, 17, 2);
  stairL.position.set(0, 7.6, -26.0); scene.add(stairL);
}
