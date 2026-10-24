
/* ------------------------------------------------- the operations centre
   A wide glazed hall on the podium at the head of the flight, lit like a
   control room, and a slim tower rising out of the back of it. The tower is
   outlined in four lines of cyan so it still reads as a shape once the haze has
   taken the windows; the hall carries the live dashboard.                  */
function buildCivic() {
  const g = new THREE.Group(), F = PODIUM, rnd = mulberry32(88), acc = newAcc();
  const conc = LIB.wallMat, steel = metalMat();
  const TZ = CIVIC_Z - 7.5, TH = 56;                     /* the tower's centre line and shaft */

  facadeBox(acc, 3, 0, F, CIVIC_Z, 34, 12, 14, rnd);     /* the operations hall */
  facadeBox(acc, 4, 0, F, TZ, 11, TH, 11, rnd);          /* the tower           */
  facadeBox(acc, 5, 0, F + TH, TZ, 9, 7, 9, rnd);        /* its crown           */
  flushBoxes(acc, g);

  /* the dashboard across the hall's face, and the lobby under it */
  const dash = new THREE.Mesh(new THREE.PlaneGeometry(22, 22 / 6),
    new THREE.MeshBasicMaterial({ map: tx(texDashboard(), { aniso: 16 }), color: hdr(1.25, 1.25, 1.25), toneMapped: false }));
  dash.position.set(0, F + 9.2, CIVIC_Z + 7.07); g.add(dash);
  const lobby = new THREE.Mesh(new THREE.PlaneGeometry(14, 4.2),
    new THREE.MeshBasicMaterial({ map: tx(texLobby()), color: hdr(1.15, 1.1, 1.0), toneMapped: false }));
  lobby.position.set(0, F + 2.3, CIVIC_Z + 7.06); g.add(lobby);
  const mull = [];
  for (let i = -4; i <= 4; i++) mull.push(gbox(.12, 4.2, .12, i * 1.75, F + 2.3, CIVIC_Z + 7.14));
  g.add(new THREE.Mesh(mergeGeos(mull), steel));

  /* the canopy over the entrance, standing on five round columns */
  const can = [gbox(16, .5, 5.5, 0, F + 4.6, CIVIC_Z + 9.7)];
  for (let i = -2; i <= 2; i++) can.push(gcyl(.34, .38, 4.6, i * 3.6, F + 2.3, CIVIC_Z + 12.0, 14));
  const canopy = new THREE.Mesh(mergeGeos(can), conc); canopy.castShadow = true; g.add(canopy);
  const under = new THREE.Mesh(new THREE.BoxGeometry(15, .06, .16),
    new THREE.MeshBasicMaterial({ color: hdr(1.5, .9, .42), toneMapped: false }));
  under.position.set(0, F + 4.32, CIVIC_Z + 12.2); g.add(under);

  /* the tower's outline, its cap, the mast and the light on the mast */
  const led = new THREE.MeshBasicMaterial({ color: hdr(.28, .95, 1.6), toneMapped: false });
  const strips = [];
  [-1, 1].forEach(sx => [-1, 1].forEach(sz =>
    strips.push(gbox(.22, TH + 7, .22, sx * 5.62, F + (TH + 7) / 2, TZ + sz * 5.62))));
  strips.push(gbox(9.5, .4, 9.5, 0, F + TH + 7.1, TZ));
  g.add(new THREE.Mesh(mergeGeos(strips), led)); WORLD.towerLed = led;
  g.add(new THREE.Mesh(gcyl(.16, .3, 16, 0, F + TH + 15.3, TZ, 8), steel));
  WORLD.beacons.push([0, F + TH + 23.6, TZ, 3.2]);
  WORLD.towerTop = F + TH + 24;

  /* the line of light along the podium's lip */
  const lip = new THREE.Mesh(new THREE.BoxGeometry(41, .08, .1),
    new THREE.MeshBasicMaterial({ color: hdr(1.4, .78, .3), toneMapped: false }));
  lip.position.set(0, PODIUM - .34, -32.42); scene.add(lip);
  scene.add(g); WORLD.civic = g;

  const glow = (a, b) => tx(texGlow(a, b));
  const add = (w, h, map, op, x, y, z, ro) => {
    const m = new THREE.Mesh(new THREE.PlaneGeometry(w, h), new THREE.MeshBasicMaterial({
      map: map, transparent: true, blending: THREE.AdditiveBlending, depthWrite: false, fog: false, opacity: op }));
    m.position.set(x, y, z); m.renderOrder = ro || 2; scene.add(m); return m;
  };
  /* the air around the tower, and the glow the hall pushes out over its own steps */
  WORLD.towerHalo = add(46, 84, glow('rgba(120,170,255,.55)', 'rgba(70,120,230,.18)'), .20, 0, F + 30, TZ - 4);
  WORLD.hallHalo  = add(30, 16, glow('rgba(190,214,255,.70)', 'rgba(255,170,90,.24)'), .30, 0, F + 3.0, CIVIC_Z + 9.2);
  /* the band of haze that separates the hall from the towers behind it */
  add(64, 20, glow('rgba(120,150,210,.62)', 'rgba(90,120,190,.20)'), .17, 0, F - 1.4, CIVIC_Z + 10);
}

/* --------------------------------------------------------- the moon
   Hung well behind the tower so its crown crosses the lower left — near enough
   to the skyline to sit in the haze, far enough that it never moves against
   the buildings when the rig drifts.                                      */
const MOON = { x: 17.9, y: 31.9, z: -72, r: 8.6 };
function buildMoon() {
  const disc = new THREE.Mesh(new THREE.PlaneGeometry(MOON.r * 2, MOON.r * 2),
    /* the whole grade lives here, on a near-neutral albedo: a cool, slightly
       over-exposed white that the bloom can bite on */
    new THREE.MeshBasicMaterial({ map: tx(texMoon()), color: hdr(2.0, 2.18, 2.6),
      transparent: true, depthWrite: false, fog: false, toneMapped: false }));
  disc.position.set(MOON.x, MOON.y, MOON.z); disc.renderOrder = 1;
  scene.add(disc); WORLD.moon = disc;

  const halo = new THREE.Mesh(new THREE.PlaneGeometry(MOON.r * 6.4, MOON.r * 6.4),
    new THREE.MeshBasicMaterial({ map: tx(texGlow('rgba(160,196,255,.90)', 'rgba(90,130,230,.26)')),
      transparent: true, blending: THREE.AdditiveBlending, depthWrite: false, fog: false, opacity: .44 }));
  halo.position.set(MOON.x, MOON.y, MOON.z - .3); halo.renderOrder = 0;
  scene.add(halo); WORLD.moonHalo = halo;
}
/* On a tall frame the rig steps back and its horizontal reach narrows, which
   would slide the moon off the right edge — draw it in by the same amount. */
function placeMoon() {
  if (!WORLD.moon) return;
  const x = MOON.x * (1 - .40 * aspectFix());
  WORLD.moon.position.x = x;
  WORLD.moonHalo.position.x = x;
}

/* ------------------------------------------------------ the gantry portal
   A steel portal across the foot of the flight, carrying the variable-message
   sign — the gate every chapter walks through. The lamps on its posts are
   signal heads that cycle.                                                 */
function buildPortal() {
  const g = new THREE.Group(), steel = metalMat(), parts = [];
  const X = 8.4, H = 9.4, Z = -10.7;
  [-1, 1].forEach(s => {
    parts.push(gbox(.62, H, .62, s * X, H / 2, Z));
    parts.push(gbox(1.5, .34, 1.5, s * X, .17, Z));
  });
  parts.push(gbox(2 * X + 1.4, .26, .6, 0, H + .22, Z));                  /* top chord    */
  parts.push(gbox(2 * X + 1.4, .26, .6, 0, H - .42, Z));                  /* bottom chord */
  for (let x = -X - .4; x <= X + .41; x += 1.2) parts.push(gbox(.09, .66, .09, x, H - .1, Z));
  [-4.4, 4.4].forEach(x => parts.push(gbox(.12, 1.2, .12, x, H - 1.1, Z + .3)));  /* hangers */
  parts.push(gbox(10.9, 3.2, .26, 0, H - 2.4, Z + .32));                  /* the sign's body */
  g.add(new THREE.Mesh(mergeGeos(parts), steel));

  const sign = new THREE.Mesh(new THREE.PlaneGeometry(10.5, 10.5 * 288 / 1024),
    new THREE.MeshBasicMaterial({ map: tx(texSign(), { aniso: 16 }), color: hdr(1.25, 1.25, 1.25), toneMapped: false }));
  sign.position.set(0, H - 2.4, Z + .46); g.add(sign); WORLD.sign = sign;

  /* signal heads: three lamps a post, one lit; the cycle is run from updateWorld */
  WORLD.signals = [];
  const lamp = (c) => new THREE.MeshBasicMaterial({ color: c, toneMapped: false });
  [-1, 1].forEach((s, si) => {
    const housing = new THREE.Mesh(new THREE.BoxGeometry(.46, 1.34, .34), steel);
    housing.position.set(s * X, 3.6, Z + .48); g.add(housing);
    const cols = [[2.4, .16, .12], [2.4, 1.3, .16], [.16, 2.0, .7]];
    const mats = cols.map((c, i) => {
      const m = lamp(hdr(c[0], c[1], c[2]));
      const d = new THREE.Mesh(new THREE.CircleGeometry(.15, 16), m);
      d.position.set(s * X, 4.05 - i * .4, Z + .66); g.add(d);
      return m;
    });
    WORLD.signals.push({ mats: mats, cols: cols, ph: si * 6.2 });
  });
  scene.add(g); WORLD.portal = g;
}
