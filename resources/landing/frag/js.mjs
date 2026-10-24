/* Turns kage.html's engine into the urban scene: whole regions of the original
   script are swapped for the fragments beside this file, and everything else —
   the camera rig, the post chain, the cloth, the page wiring — is kept and
   patched in place. Anything that fails to match throws, so a changed source
   cannot be half-applied. */
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const FR = path.dirname(fileURLToPath(import.meta.url));
const read = n => fs.readFileSync(path.join(FR, n), 'utf8');

/* pull a whole function out of the original by name, brace-matched */
function grab(src, name) {
  const i = src.indexOf('\nfunction ' + name + '(');
  if (i < 0) throw new Error('grab: no function ' + name);
  const start = i + 1;
  let depth = 0;
  for (let k = src.indexOf('{', start); k < src.length; k++) {
    const ch = src[k];
    if (ch === '/' && src[k + 1] === '/') { k = src.indexOf('\n', k); continue; }
    if (ch === '/' && src[k + 1] === '*') { k = src.indexOf('*/', k + 2) + 1; continue; }
    if (ch === '\'' || ch === '"' || ch === '`') {
      for (k++; k < src.length && src[k] !== ch; k++) if (src[k] === '\\') k++;
      continue;
    }
    if (ch === '{') depth++;
    else if (ch === '}' && --depth === 0) return src.slice(start, k + 1);
  }
  throw new Error('grab: unbalanced ' + name);
}

/* the retints applied to functions that are kept verbatim otherwise */
const GRAB_EDITS = {
  texGrassCutout: [
    ["'#1a2416'", "'#142033'"], ["'#0e150c'", "'#0b131f'"], ["'#040604'", "'#04060b'"],
    ["'rgba(180,40,16,.24)'", "'rgba(255,150,50,.20)'"], ["'rgba(140,32,14,.07)'", "'rgba(220,120,40,.06)'"],
    ["'rgba(146,182,180,.13)'", "'rgba(140,172,235,.14)'"]
  ],
  texBranchCutout: [
    ["hex(96 + v * 96, 14 + v * 22, 16 + v * 18)", "hex(118 + v * 82, 84 + v * 60, 14 + v * 20)"],
    ["for (let i = 0; i < 9; i++)", "for (let i = 0; i < 6; i++)"],
    ["12 + rnd() * 20, rnd()]", "9 + rnd() * 15, rnd()]"]
  ]
};

export default function (script, sub) {
  const orig = script;
  let s = script;

  const expand = t => t.replace(/^\/\/@grab:(\w+)[ \t]*$/gm, (_, name) => {
    let fn = grab(orig, name);
    (GRAB_EDITS[name] || []).forEach(([a, b]) => { fn = sub(fn, a, b, true); });
    return fn;
  });
  /* swap everything from one banner up to (not including) the next */
  const region = (from, to, text) => {
    const a = s.indexOf(from);
    if (a < 0) throw new Error('region start missing: ' + from.slice(0, 80));
    const b = s.indexOf(to, a + from.length);
    if (b < 0) throw new Error('region end missing: ' + to.slice(0, 80));
    s = s.slice(0, a) + text + s.slice(b);
  };
  const S = (a, b, all) => { s = sub(s, a, b, all); };

  /* the banner */
  S('   KAGE — a live Kyoto mountain temple, after dark.\n   Everything on this page is generated at runtime: no photographs,\n   no video, no external assets beyond three.js and two subset fonts.',
    '   AIRSCOPE — a live city operations centre, after dark.\n   Everything on this page is generated at runtime: no photographs,\n   no video, no external assets beyond three.js and one web font.');

  /* surfaces and cut-outs */
  region('/* ------------------------------------------------------- 2 · surfaces */',
         '/* ================================================================= 4 · gl */',
         expand(read('tex.js')) + '\n');
  /* the temple's board library, sweeps and roof are gone */
  region('/* the walls are boarded; a column, a sill and a rail are each one stick of', 'function mergeGeos(list) {', '');
  /* the world */
  region('/* ========================================================== 5 · the world */',
         '/* --------------------------------------------------- the giant wordmark */',
         expand(['world1.js', 'world2.js', 'world3.js', 'world4.js'].map(read).join('\n')) + '\n');
  region('/* --------------------------------------------------------- atmospherics */',
         '/* ====================================================== 6b · the leaf fall',
         read('atmo.js'));
  region('/* the plate: the card\'s own still, cover-cropped',
         '/* ====================================================== 6 · planar mirror */',
         read('cards.js') + '\n' + read('lights.js') + '\n');
  region('function updateWorld(dt) {', 'let FRAME = 0;', read('update.js'));
  region('const JOBS = [', 'function boot() {', read('jobs.js'));

  /* initGL */
  S('renderer.setClearColor(0x05070a, 1);', 'renderer.setClearColor(0x050810, 1);');
  S('scene.fog = new THREE.FogExp2(0x050a0e, 0.0168);', 'scene.fog = new THREE.FogExp2(0x0a1226, 0.0150);');
  S('scene.background = new THREE.Color(0x060a0d);', 'scene.background = new THREE.Color(0x070b16);');

  /* the wordmark: the brand name in the page's own face */
  S("m.font = '600 ' + SZ + 'px Wordmark, sans-serif';", "m.font = '600 ' + SZ + 'px \"Be Vietnam Pro\", system-ui, sans-serif';");
  S("x.font = '600 ' + SZ + 'px Wordmark, sans-serif';", "x.font = '600 ' + SZ + 'px \"Be Vietnam Pro\", system-ui, sans-serif';");
  S('const SZ = 320, TRACK = .40, PAD = 26;', 'const SZ = 320, TRACK = .24, PAD = 26;');
  S("const word = 'KAGE', gl = [];", "const word = 'AIRSCOPE', gl = [];");
  S("'rgb(226,236,229)'", "'rgb(234,242,252)'"); S("'rgb(198,214,203)'", "'rgb(190,208,232)'"); S("'rgb(150,170,157)'", "'rgb(128,152,188)'");
  S(/  \/\* The word is set to the frame width, so a short word is a \*taller\* word\.[\s\S]*?headline block\. \*\//,
    '  /* The word is set to the frame width, so a short word is a *taller* word.\n     Eight letters at this tracking keep the cap height low enough to read as\n     a title across the steps rather than a wall in front of them. */');
  S(/  \/\* Four wide-tracked letters reach the frame edge exactly;[\s\S]*?letter into\. \*\//,
    '  /* The tracked word is held a little inside the frame edge: eight letters\n     have no spare width, and at the edge itself the final E loses its right\n     half to the frame and reads as an F. */');
  S('const fill = narrow ? .96 : 1.00;', 'const fill = narrow ? .94 : .95;');
  /* and the baseline rides a little higher, so the grass mounds at either end
     leave the A and the E their feet */
  S('const base = hit(0, narrow ? -.16 : -.585);', 'const base = hit(0, narrow ? -.16 : -.50);');

  /* the leaf fall: ginkgo gold instead of maple red */
  S('The maples shed all the way through the chapter.', 'The ginkgos shed all the way through the chapter.');
  S('color: 0x40080a, roughness: .84, metalness: 0,', 'color: 0x7a5a0c, roughness: .84, metalness: 0,');
  S('new THREE.InstancedMesh(new THREE.PlaneGeometry(.40, .40), mat, N)', 'new THREE.InstancedMesh(new THREE.PlaneGeometry(.30, .30), mat, N)');
  S(/\/\* green and blue driven to nothing[\s\S]*?emissive: 0x780200, emissiveIntensity: \.72/, 'emissive: 0x6a4600, emissiveIntensity: .62');

  /* the grade: cooler shadows, a touch more bloom for the glass */
  S('vec3(0.74,1.03,1.11)', 'vec3(0.78,0.97,1.16)');
  S('vec3(1.035,0.995,0.968)', 'vec3(1.05,0.995,0.94)');
  S('uBloom: { value: .34 }', 'uBloom: { value: .40 }');

  /* the rig's chapter names, and the card cameras */
  S('/* 1 the sanmon  */', '/* 1 the portal   */'); S('/* 2 gardens     */', '/* 2 the plaza    */');
  S('/* 3 craft       */', '/* 3 the kerb     */'); S('/* 4 afterlight  */', '/* 4 the tower    */');
  S("['The Hidden Gate', 'The Sanmon', 'Still Gardens', 'Sacred Craft', 'Afterlight', 'Colophon']",
    "['Trang chủ', 'Tổng quan', 'Năng lực', 'Quy trình', 'Bắt đầu', 'Chân trang']");
  /* the last link in the bar leaves the page for the dashboard: it has no chapter to light up */
  S("const linkSec = links.map(l => SECS.indexOf(document.querySelector(l.getAttribute('href'))));",
    "const linkSec = links.map(l => { const h = l.getAttribute('href'); return h.charAt(0) === '#' ? SECS.indexOf(document.querySelector(h)) : -1; });");
  S(/const defs = \[[\s\S]*?\n  \];/,
    'const defs = [\n' +
    '    { p: [-12.5, 2.20, -0.8], t: [14, 2.6, -6.4], fov: 44 },    /* traffic: along the cross street */\n' +
    '    { p: [6.5, 1.70, 3.0], t: [11.5, 6.2, -9.0], fov: 40 },     /* lighting: the lamp row         */\n' +
    '    { p: [-2.0, 2.40, 6.0], t: [-7.0, 6.0, -14.0], fov: 42 },   /* environment: the trees         */\n' +
    '    { p: [0.6, 3.40, -12.0], t: [0, 12.0, -40.0], fov: 26 }     /* hero window                    */\n' +
    '  ];');

  /* every camera that draws the scene must tell the light sprites its own pixel scale */
  S('c.aspect = aspect; c.updateProjectionMatrix();\n  _push',
    'c.aspect = aspect; c.updateProjectionMatrix();\n  flareScale(c.fov, C.rt ? C.rt.height : renderer.domElement.height);\n  _push');
  S('  renderer.render(scene, camera);\n  renderCards(',
    '  flareScale(camera.fov, renderer.domElement.height);\n  renderer.render(scene, camera);\n  renderCards(');
  S("console.error('[kage] job \"'", "console.error('[airscope] job \"'");
  /* the debug handle also carries the card viewports and the light finder */
  S('anchors: () => anchors };', 'anchors: () => anchors, CARDS: CARDS, findLight: findLight, placeGlows: placeGlows };');
  /* a resize reshapes every card frame, so the glows follow the lit objects again */
  S('placeMoon();\n  layoutWord();\n  measure();\n}', 'placeMoon();\n  layoutWord();\n  measure();\n  placeGlows();\n}');
  return s;
}
