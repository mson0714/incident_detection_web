const JOBS = [
  ['Reading the type', () => {
    if (!document.fonts) return;
    const msg = 'TRUNG TÂM ĐIỀU HÀNH AIRSCOPE ĐÔ THỊ';
    const ld = Promise.all([
      document.fonts.load('600 320px "Be Vietnam Pro"', 'AIRSCOPE'),
      document.fonts.load('600 74px "Be Vietnam Pro"', msg),
      document.fonts.load('500 58px "Be Vietnam Pro"', msg)]);
    /* a slow or absent font host must not hold the whole page at 0% */
    return Promise.race([ld, new Promise(r => setTimeout(r, 2600))]);
  }],
  ['Pouring the ground', () => { initGL(); WORLD.uT = { value: 0 }; buildRig(); buildLights(); }],
  ['Cutting the approach', () => buildShell()],
  ['Raising the city', () => buildCity()],
  ['Raising the operations centre', () => buildCivic()],
  ['Hanging the moon', () => buildMoon()],
  ['Setting the portal', () => buildPortal()],
  ['Lighting the street', () => { buildStreet(); buildTraffic(); }],
  ['Planting the trees', () => {
    buildTree(71, 12.4, -13.8, 1.15, 1); buildTree(72, -12.2, -13.0, 1.05, 0);
    buildTree(73, 9.8, -20.5, .95, 0);   buildTree(74, -10.2, -22.5, 1.1, 1);
    buildTree(75, 11.6, -28.0, 1.0, 1);  buildTree(76, -11.4, -29.0, 1.0, 0);
  }],
  ['Painting the foreground', () => buildForeground()],
  ['Cutting the word', () => buildWordmark()],
  ['Hanging the lights', () => buildFlares()],
  ['Raising the haze', () => { buildAtmosphere(); buildLeafFall(); buildWisps(); }],
  ['Taking the views', () => {
    initPost(); buildCards();
    WORLD.fg.forEach(m => m.layers.set(1));
    WORD.glyphs.forEach(m => m.layers.set(2));
    if (WORLD.rain) WORLD.rain.layers.set(1);
    /* the fall is all around the rig, including behind it — the card views
       would show leaves drifting through rooms they are nowhere near */
    if (WORLD.leaves) WORLD.leaves.mesh.layers.set(1);
    WORLD.ripples.forEach(r => r.layers.set(1));
    layoutWord(); measure();
    /* nothing that casts a shadow ever moves, so bake it once */
    if (WANT_SHADOW && WORLD.key) { WORLD.key.shadow.autoUpdate = false; WORLD.key.shadow.needsUpdate = true; }
    buildStills(); buildCardCloth();
  }]
];

