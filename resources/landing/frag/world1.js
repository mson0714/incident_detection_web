/* ========================================================== 5 · the world */
const WORLD = {};                 /* named handles the page can animate */
const RW = THREE.RepeatWrapping;

/* ---- the site plan, in metres ----------------------------------------
   Everything downstream — camera waypoints, lamp rows, the moon — is pinned
   to these, so the approach can be re-proportioned in one place. */
const PODIUM    = 7.0;            /* how far the operations centre stands above the plaza */
const STEPS     = 40;
const STAIR_Z0  = -11.0;          /* the bottom riser                        */
const STAIR_RUN = .55;            /* → the flight tops out at z = −33        */
const STAIR_W   = 8.4;
const CIVIC_Z   = -44;            /* the operations centre's centre line      */
const ROAD_Z0   = -9.6;           /* the cross street, kerb to kerb           */
const ROAD_Z1   = -1.6;

const gbox = (w, h, d, x, y, z) => new THREE.BoxGeometry(w, h, d).translate(x, y, z);
const gcyl = (rt, rb, h, x, y, z, seg) => new THREE.CylinderGeometry(rt, rb, h, seg || 10).translate(x, y, z);

/* the glazed-facade materials: one per tile kind, shared by every building that
   wears it. The window plate is an emissive map, so the glass burns above 1 and
   feeds the bloom while the frame between the panes stays dark. */
const FACADE_GLOW = [1.35, 1.35, 1.5, 1.8, 2.2, 2.4];
function facadeMat(k) {
  return lib('fac' + k, () => {
    const t = texFacade(k);
    const m = new THREE.MeshStandardMaterial({
      map: tx(t.map, { wrap: RW }), emissive: 0xffffff,
      emissiveMap: tx(t.emissive, { wrap: RW }), emissiveIntensity: FACADE_GLOW[k],
      roughness: .42, metalness: .30, color: 0xb8c4d8
    });
    m.userData.glow = FACADE_GLOW[k];
    (WORLD.facades = WORLD.facades || []).push(m);
    return m;
  });
}
const roofMat  = () => lib('roofMat',  () => new THREE.MeshStandardMaterial({ color: 0x1b2230, roughness: .9,  metalness: .10 }));
const metalMat = () => lib('metalMat', () => new THREE.MeshStandardMaterial({ color: 0x1c2434, roughness: .5,  metalness: .65 }));

/* Boxes that wear a facade are accumulated per tile kind and merged: a hundred
   towers become six draw calls and one for the roofs. The UVs are set in metres
   against the tile, so a window is the same size on a 12 m block and a 60 m tower. */
function newAcc() { return { sides: [[], [], [], [], [], []], roofs: [] }; }
function facadeBox(acc, k, x, y0, z, w, h, d, rnd) {
  const F = FACADE[k], tw = F.cols * F.bay[0], th = F.rows * F.bay[1];
  const g = new THREE.BoxGeometry(w, h, d), uv = g.attributes.uv;
  const ox = Math.floor(rnd() * F.cols) / F.cols, oy = Math.floor(rnd() * F.rows) / F.rows;
  for (let f = 0; f < 6; f++) for (let i = 0; i < 4; i++) {
    const n = f * 4 + i, u = uv.getX(n), v = uv.getY(n);
    if (f < 2) uv.setXY(n, u * d / tw + ox, v * h / th + oy);
    else if (f > 3) uv.setXY(n, u * w / tw + ox, v * h / th + oy);
  }
  const ix = g.index.array, side = [], roof = [];
  for (let f = 0; f < 6; f++) for (let j = 0; j < 6; j++) {
    if (f === 2) roof.push(ix[f * 6 + j]); else if (f !== 3) side.push(ix[f * 6 + j]);
  }
  acc.sides[k].push(g.clone().setIndex(side).translate(x, y0 + h / 2, z));
  acc.roofs.push(g.setIndex(roof).translate(x, y0 + h / 2, z));
}
function flushBoxes(acc, parent) {
  acc.sides.forEach((list, k) => { if (list.length) parent.add(new THREE.Mesh(mergeGeos(list), facadeMat(k))); });
  if (acc.roofs.length) parent.add(new THREE.Mesh(mergeGeos(acc.roofs), roofMat()));
}

function buildShell() {
  const wallT = lib('t.wall', () => texWall());
  const wallMat = new THREE.MeshStandardMaterial({
    map: tx(wallT.map, { wrap: RW, repeat: [4, 1.4] }),
    normalMap: tx(wallT.normal, { wrap: RW, repeat: [4, 1.4], srgb: false }),
    normalScale: new THREE.Vector2(.85, .85), roughness: .78, metalness: .05, color: 0x56627a
  });
  LIB.wallMat = wallMat;

  /* the sky, hung far enough back that the whole frustum sits inside it */
  const sky = new THREE.Mesh(new THREE.PlaneGeometry(360, 190),
    new THREE.MeshBasicMaterial({ color: hdr(.95, 1.0, 1.15), map: tx(texSky()),
      depthWrite: false, fog: false, toneMapped: false }));
  sky.position.set(0, 62, -108); sky.renderOrder = 0; scene.add(sky);
  WORLD.sky = sky;

  /* two skylines that close the far end of the avenue — mostly eaten by haze,
     which is the only reason the ground plane can just stop out there */
  [[-96, 19, 300, 40, 0, 7, { density: .10, maxW: 120, tall: .22 }, hdr(.40, .50, .74)],
   [-70, 12, 220, 28, 14, 19, { density: .16, maxW: 92, tall: .26 }, hdr(.22, .28, .46)]].forEach((r, i) => {
    const m = new THREE.Mesh(new THREE.PlaneGeometry(r[2], r[3]),
      new THREE.MeshBasicMaterial({ map: tx(texSkyline(r[5], r[6])), transparent: true,
        color: r[7], depthWrite: false, fog: false }));
    m.position.set(r[4], r[1], r[0]); m.renderOrder = 1; scene.add(m);
  });

  /* the paving: big granite slabs, tight joints, rain standing in the low ones */
  const fT = lib('t.floor', () => texFloor());
  const floorMat = new THREE.MeshStandardMaterial({
    map: tx(fT.map, { wrap: RW, repeat: [7, 7], aniso: 16 }),
    normalMap: tx(fT.normal, { wrap: RW, repeat: [7, 7], srgb: false, aniso: 16 }),
    roughnessMap: tx(fT.rough, { wrap: RW, repeat: [3.4, 3.4], srgb: false }),
    normalScale: new THREE.Vector2(.30, .30), roughness: .74, metalness: .06, color: 0x5d6a86
  });
  const floor = new THREE.Mesh(new THREE.PlaneGeometry(150, 150), floorMat);
  floor.rotation.x = -Math.PI / 2; floor.position.set(0, 0, -18); floor.receiveShadow = true;
  /* three.js draws opaque meshes grouped by material, in the order the materials were
     made, and the paving's came first: every one of its fragments was lit by every
     light in the scene, and then the road, the podium, the towers or the trees were
     drawn over most of them. Drawn last, the depth test throws those fragments away
     before they are shaded — the same picture to the last bit (frame by frame, clock
     frozen), and 3.7 ms a frame cheaper in the hero and in the plaza on the Intel iGPU.
     Nothing opaque sits exactly in its plane: the road is lifted 12 mm and the
     crossing has a polygon offset, so the order cannot flip a tie. */
  floor.renderOrder = 1;
  /* about two thirds of the way through the scene's draw stream: where the fabrics' frames run (clothsched.js) */
  floor.onBeforeRender = (r, s, cam) => { if (cam === camera) clothRun(r.getContext()); };
  scene.add(floor);
  WORLD.floor = floor;

  /* the cross street: 8 m of asphalt running the width of the frame, between the
     plaza and the foot of the flight. The tile's long axis is the lane. */
  const rT = texRoad(), rep = [1, 150 / 18];
  const roadMat = new THREE.MeshStandardMaterial({
    map: tx(rT.map, { wrap: RW, repeat: rep, aniso: 16 }),
    roughnessMap: tx(rT.rough, { wrap: RW, repeat: rep, srgb: false }),
    roughness: .92, metalness: .06, color: 0xa8b4c8
  });
  const road = new THREE.Mesh(new THREE.PlaneGeometry(ROAD_Z1 - ROAD_Z0, 150)
    .rotateX(-Math.PI / 2).rotateY(Math.PI / 2).translate(0, .012, (ROAD_Z0 + ROAD_Z1) / 2), roadMat);
  road.receiveShadow = true; scene.add(road);
  WORLD.road = road;

  /* the crossing that leads the eye to the stair */
  const bars = [];
  for (let i = -4; i <= 4; i++) bars.push(new THREE.PlaneGeometry(.55, ROAD_Z1 - ROAD_Z0)
    .rotateX(-Math.PI / 2).translate(i * 1.1, .024, (ROAD_Z0 + ROAD_Z1) / 2));
  scene.add(new THREE.Mesh(mergeGeos(bars), new THREE.MeshStandardMaterial({
    color: 0xb4bfd0, roughness: .62, metalness: 0, polygonOffset: true, polygonOffsetFactor: -2 })));

  /* The podium and the flight use their own material, deliberately matte: with
     the paving's metalness the forty risers strobed as the camera drifted. */
  const platMat = new THREE.MeshStandardMaterial({
    map: tx(fT.map, { wrap: RW, repeat: [3, 1.2], aniso: 16 }),
    normalMap: tx(fT.normal, { wrap: RW, repeat: [3, 1.2], srgb: false, aniso: 16 }),
    normalScale: new THREE.Vector2(.18, .18), roughness: .93, metalness: .02, color: 0x4f5c76
  });
  const plat = new THREE.Mesh(new THREE.BoxGeometry(42, PODIUM, 24), platMat);
  plat.position.set(0, PODIUM / 2, -45); plat.receiveShadow = true; plat.castShadow = true;
  scene.add(plat);
  const cope = new THREE.Mesh(new THREE.BoxGeometry(43, .34, 25), wallMat);
  cope.position.set(0, PODIUM - .17, -45); cope.receiveShadow = true; scene.add(cope);

  /* The flight. Forty risers merged into one buffer — as separate meshes it is
     forty draw calls for a shape nobody ever gets close to — and a lit nosing on
     every one, so the stair reads as a ribbon of light climbing the frame. */
  const treads = [], cheeks = [], leds = [], rise = PODIUM / STEPS;
  for (let i = 0; i < STEPS; i++) {
    const y = (i + 1) * rise, z = STAIR_Z0 - (i + .5) * STAIR_RUN;
    const w = STAIR_W + (STEPS - i) * .052;               /* splayed at the foot */
    treads.push(new THREE.BoxGeometry(w, rise + .04, STAIR_RUN + .04).translate(0, y - rise / 2, z));
    leds.push(new THREE.BoxGeometry(w - .5, .045, .05).translate(0, y - .05, STAIR_Z0 - i * STAIR_RUN + .03));
    [-1, 1].forEach(s => cheeks.push(new THREE.BoxGeometry(.9, 1.5, STAIR_RUN + .06)
      .translate(s * (w / 2 + .45), y - .3, z)));
  }
  const stair = new THREE.Mesh(mergeGeos(treads), platMat);
  stair.receiveShadow = true; stair.castShadow = true; scene.add(stair);
  const rail = new THREE.Mesh(mergeGeos(cheeks), wallMat);
  rail.receiveShadow = true; rail.castShadow = true; scene.add(rail);
  WORLD.stairLeds = new THREE.MeshBasicMaterial({ color: hdr(1.5, .86, .36), fog: true, toneMapped: false });
  scene.add(new THREE.Mesh(mergeGeos(leds), WORLD.stairLeds));
}

/* ------------------------------------------------------- the city around it
   Three rows of towers a side, stepping back and getting taller, so the avenue
   reads as a canyon whose walls are made of lit windows. */
function buildCity() {
  const rnd = mulberry32(2024), acc = newAcc();
  const span = (a, b) => a + rnd() * (b - a);
  const rows = [
    { x0: 15, w: [9, 15],  h: [16, 42], d: [10, 17], z0: 6,   z1: -72, gap: [1.2, 4], kinds: [0, 1, 2, 0, 1] },
    { x0: 33, w: [12, 20], h: [30, 70], d: [12, 22], z0: -2,  z1: -80, gap: [2, 6],   kinds: [1, 2, 0, 1, 2] },
    { x0: 55, w: [16, 26], h: [40, 86], d: [14, 26], z0: -10, z1: -90, gap: [3, 8],   kinds: [2, 1, 0, 2, 1] }
  ];
  const C1 = ROAD_Z1 + 1.8, C0 = ROAD_Z0 - 1.8;           /* the cross street and its pavements stay open */
  WORLD.beacons = [];
  [-1, 1].forEach(s => rows.forEach((R, ri) => {
    let z = R.z0;
    while (z > R.z1) {
      if (z <= C1 && z > C0) { z = C0; continue; }
      let d = span(R.d[0], R.d[1]);
      const w = span(R.w[0], R.w[1]);
      if (z > C1 && z - d < C1) { d = z - C1; if (d < 4) { z = C1; continue; } }
      const h = R.h[0] + Math.pow(rnd(), 1.5) * (R.h[1] - R.h[0]);
      /* the podium owns the head of the avenue */
      const x0 = (ri === 0 && z - d < -28 && z > -62) ? 25 : R.x0;
      const k = R.kinds[(rnd() * R.kinds.length) | 0];
      const cx = s * (x0 + w / 2 + rnd() * 2.5), cz = z - d / 2;
      facadeBox(acc, k, cx, 0, cz, w, h, d, rnd);
      if (h > 34 && rnd() < .7) {                         /* a setback crown */
        const h2 = h * span(.14, .26);
        facadeBox(acc, k, cx, h, cz, w * .66, h2, d * .66, rnd);
        if (h + h2 > 54 && rnd() < .8) WORLD.beacons.push([cx, h + h2 + 2.2, cz]);
      }
      acc.roofs.push(gbox(w * .28, 1.6, d * .28, cx + (rnd() - .5) * w * .3, h + .8, cz));  /* plant room */
      z -= d + span(R.gap[0], R.gap[1]);
    }
  }));
  const g = new THREE.Group(); flushBoxes(acc, g);
  scene.add(g); WORLD.city = g;
}
