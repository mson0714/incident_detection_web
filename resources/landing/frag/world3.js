
/* ----------------------------------------------------------- light sprites
   Every point of light that is not a real light — lamp heads, beacons, the
   lit tops of bollards — is one vertex in a single Points draw, sized in metres
   and scaled to the pixels of whichever camera is rendering (the main frame and
   each card view differ). Real lights are kept to a handful: each one is paid
   for by every lit fragment in the scene.                                 */
const FLARES = [];
/* mode: 0 steady, 1 flicker, 2 aviation blink */
function flare(x, y, z, size, c, a, ph, mode) {
  FLARES.push([x, y, z, size, c[0], c[1], c[2], a, ph === undefined ? Math.random() : ph, mode || 0]);
}
function flareScale(fov, px) {
  if (WORLD.flares) WORLD.flares.material.uniforms.uScale.value = px / (2 * Math.tan(fov * Math.PI / 360));
}
function buildFlares() {
  const masts = [];
  WORLD.beacons.forEach((b, i) => {
    if (!b[3]) masts.push(gbox(.2, 4.4, .2, b[0], b[1] - 2.2, b[2]));
    flare(b[0], b[1], b[2], b[3] || 1.5, [1.0, .14, .09], .95, (i * .37) % 1, 2);
  });
  if (masts.length) scene.add(new THREE.Mesh(mergeGeos(masts), metalMat()));

  const n = FLARES.length;
  const P = new Float32Array(n * 3), S = new Float32Array(n), C = new Float32Array(n * 4), M = new Float32Array(n * 2);
  FLARES.forEach((f, i) => {
    P.set([f[0], f[1], f[2]], i * 3); S[i] = f[3]; C.set([f[4], f[5], f[6], f[7]], i * 4); M.set([f[8], f[9]], i * 2);
  });
  const g = new THREE.BufferGeometry();
  g.setAttribute('position', new THREE.BufferAttribute(P, 3));
  g.setAttribute('aSize', new THREE.BufferAttribute(S, 1));
  g.setAttribute('aCol', new THREE.BufferAttribute(C, 4));
  g.setAttribute('aPm', new THREE.BufferAttribute(M, 2));
  const pts = new THREE.Points(g, new THREE.ShaderMaterial({
    uniforms: { uT: WORLD.uT, uScale: { value: 600 }, uTex: { value: tx(texGlow()) } },
    transparent: true, blending: THREE.AdditiveBlending, depthWrite: false,
    vertexShader:
      'attribute float aSize; attribute vec4 aCol; attribute vec2 aPm;\n' +
      'uniform float uT; uniform float uScale; varying vec4 vC;\n' +
      'void main(){ vec4 mv = modelViewMatrix * vec4(position, 1.0);\n' +
      ' float tw = 1.0;\n' +
      ' if (aPm.y > 1.5) { float f = fract(uT * 0.55 + aPm.x);\n' +
      '   tw = 0.07 + 0.93 * smoothstep(0.0, 0.10, f) * (1.0 - smoothstep(0.14, 0.30, f)); }\n' +
      ' else if (aPm.y > 0.5) tw = 0.88 + 0.12 * sin(uT * (1.7 + aPm.x * 2.3) + aPm.x * 40.0);\n' +
      ' vC = vec4(aCol.rgb * tw, aCol.a * tw);\n' +
      ' gl_PointSize = min(aSize * uScale / max(-mv.z, 0.4), 220.0);\n' +
      ' gl_Position = projectionMatrix * mv; }',
    fragmentShader:
      'uniform sampler2D uTex; varying vec4 vC;\n' +
      'void main(){ vec4 t = texture2D(uTex, gl_PointCoord);\n' +
      ' gl_FragColor = vec4(t.rgb * vC.rgb, t.a * vC.a); }'
  }));
  pts.frustumCulled = false; pts.renderOrder = 6;
  scene.add(pts); WORLD.flares = pts;
}

/* -------------------------------------------------------- the street's lamps
   One pole, one arm, one lit head. Each gets a flare for the lamp itself and,
   on the paving, a pool of light and a streak laid toward the camera — the
   reflection the wet ground would throw back if the floor were a mirror.  */
function buildStreet() {
  const parts = [], heads = [], pools = [];
  WORLD.lampLights = [];
  const WARM = [1.0, .62, .26];
  /* x, z of the pole, the height of its foot, its height, the arm's direction */
  function lamp(x, y0, z, H, dx, dz, light, pool) {
    const L = 2.3, hx = x + dx * L, hz = z + dz * L, hy = y0 + H;
    parts.push(gcyl(.075, .11, H, x, y0 + H / 2, z, 8));
    parts.push(gcyl(.2, .26, .5, x, y0 + .25, z, 8));
    parts.push(dx ? gbox(L, .09, .09, x + dx * L / 2, hy, z) : gbox(.09, .09, L, x, hy, z + dz * L / 2));
    parts.push(dx ? gbox(.95, .13, .4, hx, hy - .05, hz) : gbox(.4, .13, .95, hx, hy - .05, hz));
    heads.push(dx ? gbox(.82, .025, .3, hx, hy - .12, hz) : gbox(.3, .025, .82, hx, hy - .12, hz));
    flare(hx, hy - .2, hz, 6.5, WARM, .72, undefined, 1);
    flare(hx, hy - .14, hz, 1.5, [1, .92, .78], .95, undefined, 0);
    if (pool) pools.push([hx, hz]);
    if (light) {
      const l = new THREE.PointLight(0xffa860, 3.0, 15, 2);
      l.position.set(hx, hy - .5, hz); scene.add(l); WORLD.lampLights.push(l);
    }
  }
  /* the two kerbs of the cross street — arms reach out over the lanes */
  [12.5, 20.5, 29, 38].forEach((x, i) => [-1, 1].forEach(s => lamp(s * x, 0, ROAD_Z0 - 1.0, 8.2, 0, 1, i === 0, true)));
  [10, 17, 24.5, 33].forEach(x => [-1, 1].forEach(s => lamp(s * x, 0, ROAD_Z1 + 1.0, 8.2, 0, -1, false, true)));

  /* the flight's cheeks carry shorter lamps over the stair edge */
  const stepAt   = z => Math.max(0, (STAIR_Z0 - z) / STAIR_RUN - .5);
  const cheekTop = z => (stepAt(z) + 1) * (PODIUM / STEPS) + .45;
  const cheekX   = z => (STAIR_W + (STEPS - stepAt(z)) * .052) / 2 + .45;
  [-14.4, -23.5, -31.2].forEach((z, i) => [-1, 1].forEach(s =>
    lamp(s * cheekX(z), cheekTop(z), z, 3.7, -s, 0, i === 0, false)));

  scene.add(new THREE.Mesh(mergeGeos(parts), metalMat()));
  scene.add(new THREE.Mesh(mergeGeos(heads), new THREE.MeshBasicMaterial({ color: hdr(2.4, 1.6, .7), toneMapped: false })));

  const gl = [], st = [];
  pools.forEach(p => {
    gl.push(new THREE.PlaneGeometry(7, 7).rotateX(-Math.PI / 2).translate(p[0], .03, p[1]));
    st.push(new THREE.PlaneGeometry(1.7, 9).rotateX(-Math.PI / 2).translate(p[0], .035, p[1] + 3.6));
  });
  const wash = (geos, op) => {
    const m = new THREE.Mesh(mergeGeos(geos), new THREE.MeshBasicMaterial({
      map: tx(texGlow('rgba(255,196,120,.9)', 'rgba(255,150,60,.30)')), transparent: true,
      blending: THREE.AdditiveBlending, depthWrite: false, fog: true, opacity: op }));
    m.renderOrder = 3; scene.add(m); return m;
  };
  WORLD.pools = wash(gl, .30); WORLD.streaks = wash(st, .16);
}

/* --------------------------------------------------------------- the traffic
   Light trails on the cross street. Each is a streak with a bright head and a
   tail that falls away, drawn as an instanced quad and moved entirely in the
   vertex shader — thirty-odd vehicles cost one draw call and no JavaScript.
   The near lane runs left to right with headlights, the far lane right to left
   with taillights, as on a street that drives on the right.                */
function buildTraffic() {
  const N = LOW ? 20 : 36, rnd = mulberry32(77);
  const base = new THREE.PlaneGeometry(1, 1);
  const g = new THREE.InstancedBufferGeometry();
  g.index = base.index;
  g.setAttribute('position', base.attributes.position);
  g.setAttribute('uv', base.attributes.uv);
  const iP = new Float32Array(N * 3), iC = new Float32Array(N * 4), iD = new Float32Array(N * 3);
  for (let i = 0; i < N; i++) {
    const dir = i % 2 ? -1 : 1;
    const lane = dir > 0 ? ROAD_Z1 - 1.9 : ROAD_Z0 + 1.9;
    iP.set([rnd() * 160, .5 + rnd() * .3, lane + (rnd() - .5) * .5], i * 3);
    iD.set([3 + rnd() * 6, .10 + rnd() * .10, (5 + rnd() * 9) * dir], i * 3);
    const c = dir > 0 ? (rnd() < .72 ? [1.0, .93, .78] : [1.0, .66, .26]) : [1.0, .10, .07];
    iC.set([c[0], c[1], c[2], .95], i * 4);
  }
  g.setAttribute('iP', new THREE.InstancedBufferAttribute(iP, 3));
  g.setAttribute('iC', new THREE.InstancedBufferAttribute(iC, 4));
  g.setAttribute('iD', new THREE.InstancedBufferAttribute(iD, 3));
  g.instanceCount = N;
  const mesh = new THREE.Mesh(g, new THREE.ShaderMaterial({
    uniforms: { uT: WORLD.uT },
    transparent: true, blending: THREE.AdditiveBlending, depthWrite: false,
    vertexShader:
      'attribute vec3 iP; attribute vec4 iC; attribute vec3 iD;\n' +
      'uniform float uT; varying vec2 vUv; varying vec4 vC; varying float vH;\n' +
      'void main(){\n' +
      ' float x = mod(iP.x + iD.z * uT + 80.0, 160.0) - 80.0;\n' +
      ' vec3 p = vec3(x + position.x * iD.x, iP.y + position.y * iD.y, iP.z);\n' +
      ' vUv = uv; vH = iD.z > 0.0 ? uv.x : 1.0 - uv.x;\n' +
      ' vC = iC; vC.a *= smoothstep(78.0, 50.0, abs(x));\n' +
      ' gl_Position = projectionMatrix * viewMatrix * vec4(p, 1.0); }',
    fragmentShader:
      'varying vec2 vUv; varying vec4 vC; varying float vH;\n' +
      'void main(){\n' +
      ' float core = 1.0 - smoothstep(0.0, 0.5, abs(vUv.y - 0.5)); core *= core;\n' +
      ' float a = pow(vH, 2.4);\n' +
      ' gl_FragColor = vec4(vC.rgb * (0.35 + 1.7 * a), vC.a * core * (0.12 + 0.88 * a)); }'
  }));
  mesh.frustumCulled = false; mesh.renderOrder = 5;
  scene.add(mesh); WORLD.traffic = mesh;
}

/* ---------------------------------------------------------------- the trees
   Street trees, grown the way a tree grows: a short trunk, four limbs, each
   forking three or four times, a cluster of broad leaves on every tip. Half of
   them are ginkgo, gone to gold, which is the one warm thing in the canopy.  */
function buildTree(seed, x, z, scale, gold) {
  const rnd = mulberry32(seed);
  const parts = [], tips = [];
  const M = new THREE.Matrix4(), Q = new THREE.Quaternion(), UP = new THREE.Vector3(0, 1, 0);
  const dir = new THREE.Vector3(), pos = new THREE.Vector3();

  function seg(from, to, r0, r1) {
    dir.subVectors(to, from);
    const len = dir.length(); dir.normalize();
    const geo = new THREE.CylinderGeometry(r1, r0, len, 6, 1, true);
    Q.setFromUnitVectors(UP, dir);
    pos.addVectors(from, to).multiplyScalar(.5);
    M.compose(pos, Q, new THREE.Vector3(1, 1, 1));
    geo.applyMatrix4(M);
    parts.push(geo);
  }
  function branch(from, dirV, len, rad, depth) {
    const to = from.clone().addScaledVector(dirV, len);
    to.y += len * .10;
    seg(from, to, rad, rad * .68);
    if (depth >= 4 || len < .34) { tips.push(to.clone()); return; }
    const n = depth < 2 ? 3 : 2;
    for (let i = 0; i < n; i++) {
      const d = dirV.clone();
      d.x += (rnd() - .5) * 1.25; d.z += (rnd() - .5) * 1.25; d.y += .30 + rnd() * .5;
      d.normalize();
      branch(to, d, len * (.62 + rnd() * .16), rad * .66, depth + 1);
    }
  }
  const root = new THREE.Vector3(0, 0, 0);
  seg(root, new THREE.Vector3(0, 1.7, 0), .22, .16);
  for (let i = 0; i < 4; i++) {
    const a = i / 4 * TAU + rnd();
    branch(new THREE.Vector3(0, 1.7, 0), new THREE.Vector3(Math.cos(a) * .8, .8, Math.sin(a) * .8).normalize(), 1.45, .155, 0);
  }
  const trunk = new THREE.Mesh(mergeGeos(parts),
    new THREE.MeshStandardMaterial({ color: 0x1a1816, roughness: .94, metalness: 0, side: THREE.DoubleSide }));
  trunk.castShadow = true;

  const leafMat = new THREE.MeshStandardMaterial({
    map: tx(texLeaf()), alphaTest: .42, side: THREE.DoubleSide, roughness: .86, metalness: 0,
    color: gold ? 0x9a7410 : 0x1a4a36, emissive: gold ? 0x6a4400 : 0x06201a, emissiveIntensity: gold ? .55 : .35
  });
  const per = LOW ? 5 : 9;
  const inst = new THREE.InstancedMesh(new THREE.PlaneGeometry(.36, .36), leafMat, tips.length * per);
  const m4 = new THREE.Matrix4(), e = new THREE.Euler(), q2 = new THREE.Quaternion(), sc = new THREE.Vector3();
  let k = 0;
  tips.forEach(t => {
    for (let i = 0; i < per; i++) {
      const p = new THREE.Vector3(t.x + (rnd() - .5) * .95, t.y + (rnd() - .5) * .8, t.z + (rnd() - .5) * .95);
      e.set(rnd() * TAU, rnd() * TAU, rnd() * TAU);
      q2.setFromEuler(e);
      const s = .7 + rnd() * .75; sc.set(s, s, s);
      m4.compose(p, q2, sc);
      inst.setMatrixAt(k++, m4);
    }
  });
  inst.instanceMatrix.needsUpdate = true;
  inst.castShadow = false; inst.frustumCulled = false;

  const g = new THREE.Group();
  g.add(trunk); g.add(inst);
  g.position.set(x, 0, z); g.scale.setScalar(scale || 1);
  g.rotation.y = rnd() * TAU;
  scene.add(g);
  /* leaves breathe in the wind */
  leafMat.onBeforeCompile = sh => {
    sh.uniforms.uT = WORLD.uT;
    sh.vertexShader = 'uniform float uT;\n' + sh.vertexShader.replace('#include <begin_vertex>',
      '#include <begin_vertex>\n' +
      'vec3 wp = (instanceMatrix * vec4(0.0,0.0,0.0,1.0)).xyz;\n' +
      'float ph = wp.x*1.7 + wp.z*1.3 + wp.y*.7;\n' +
      'transformed.x += sin(uT*1.35 + ph)*0.055;\n' +
      'transformed.z += cos(uT*1.05 + ph*1.3)*0.045;\n');
  };
  return g;
}
