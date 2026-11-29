import assert from 'node:assert/strict';
import fs from 'node:fs';
import { test } from 'node:test';

/* These read the built page, because that is the file that ships: a rebuild that quietly lost one of
   the performance changes (the build only fails when a patch no longer matches the template) shows here. */
const page = fs.readFileSync(new URL('../../public/landing/index.html', import.meta.url), 'utf8');
const governor = fs.readFileSync(new URL('../../resources/landing/frag/governor.js', import.meta.url), 'utf8');
const css = page.slice(page.indexOf('<style>') + 7, page.indexOf('</style>')).replace(/\/\*[\s\S]*?\*\//g, '');

/* the effective value of a declaration for a selector: flat rules in order, the last one wins */
function effective(selector, property) {
    let value = null;
    for (const [, sel, body] of css.matchAll(/([^{}]+)\{([^{}]*)\}/g)) {
        if (!sel.split(',').some(one => one.trim().replace(/\s+/g, ' ') === selector)) continue;
        const m = body.match(new RegExp(`(?:^|;)\\s*${property}\\s*:\\s*([^;]+)`));
        if (m) value = m[1].trim();
    }
    return value;
}
const properties = list => list.split(/,(?![^()]*\))/).map(x => x.trim().split(/\s+/)[0]);

test('the page ships the governor that is tested, and nothing else adjusts the resolution', () => {
    assert.ok(page.includes(governor), 'frag/governor.js is part of the page, byte for byte');
    assert.ok(page.includes('govern(PERF, raw, now / 1000)'), 'the frame loop asks it');
    assert.ok(!page.includes('PERF.acc += raw'), "the template's own thresholds are gone");
});

test('the per-element loops normalise with a square root, and the cloth is drawn at the page pixel ratio', () => {
    assert.ok(!page.includes('Math.hypot(dzdx') && !page.includes('Math.hypot(nx, ny, nz)'), 'Math.hypot is several times slower than the square root it stands for');
    assert.ok(page.includes('const dpr = clothRatio();'), 'the canvas follows the cap and the governor');
    assert.ok(!/const dpr = Math\.min\(devicePixelRatio \|\| 1, 2\);\s*const w = Math\.max\(1, Math\.round\(output\.clientWidth/.test(page), 'no cap of its own');
    assert.ok(page.includes('CLOTHS.forEach(c => c.fit())'), 'a change of scale reaches the cloth canvases');
});

test('the load bar, the rail ticks and the hovered row move by transform, not by a layout property', () => {
    assert.deepEqual(properties(effective('.pre-bar i', 'transition')), ['transform']);
    assert.ok(page.includes("preFill.style.transform = 'scaleX('") && !page.includes('preFill.style.right'));
    assert.deepEqual(properties(effective('.rail i', 'transition')), ['transform', 'background-color']);
    assert.equal(effective('.les', 'transition'), 'none');
    for (const child of ['.les > .k', '.les > h3', '.les > p', '.les > .t']) {
        assert.ok(properties(effective(child, 'transition')).includes('transform'), child);
    }
});

test('the scene keeps seven point lights: each is shaded on every lit fragment, in range or not', () => {
    /* about 1.1 ms a frame each at 1280×720 on the Intel iGPU (skipping out-of-range lights with an `if` in the
       shader made no measurable difference). A blue glow on the hall sign and a blue fill over the flight were the
       other two; without them no chapter moves by more than 0.3 of 255 on average, so putting a light back
       should be a decision and not an accident. */
    const sites = page.match(/new THREE\.PointLight\(/g) || [];
    assert.equal(sites.length, 4, 'hall, moon, stair, and the one constructor inside the lamp helper');
    const lampRows = page.match(/i === 0, (?:true|false)\)/g) || [];
    assert.equal(lampRows.length, 2, 'the kerb and the stair cheeks light their first lamp, one per side');
    assert.equal(sites.length - 1 + lampRows.length * 2, 7);
    assert.ok(!/PointLight\(0x7ab4ff|PointLight\(0x78a8ff/.test(page), 'the dropped blue lights have not come back');
});

/* what the frame costs: each of these was measured on the Intel iGPU with GPU timer queries and checked to leave the
   picture bit-identical (clock frozen, the old way switched back on in the same page), see the README ("Hiệu năng") */
test('the paving is drawn after every other opaque mesh', () => {
    /* three.js draws opaque meshes grouped by material in the order the materials were made, and the paving's came
       first, so each fragment was lit by every light and then covered: 3.7 ms a frame in the hero and in the plaza */
    assert.ok(/floor\.renderOrder = 1;[\s\S]*?scene\.add\(floor\);/.test(page));
});

test('the card views are drawn inside the scene pass, so the multisampled target is resolved once', () => {
    assert.ok(page.includes('function stageCards()'));
    assert.ok(page.includes('q.layers.set(1); camera.layers.enable(1);'), 'the quads are on a layer only the main camera draws');
    assert.ok(page.includes("let CARD_QUADS = WANT_POST && qs('cards', 'quad') !== 'blit';"), '?cards=blit is the way back to the paste');
    const render = page.slice(page.indexOf('function render() {\n  FRAME++;'), page.indexOf('function frame(now) {', page.indexOf('function render() {\n  FRAME++;')));
    assert.ok(/if \(CARD_QUADS\) stageCards\(\);[\s\S]*renderer\.render\(scene, camera\);[\s\S]*?if \(!CARD_QUADS\) renderCards/.test(render), 'staged before the scene; pasted after it only on the old path');
    assert.equal((render.match(/renderer\.render\(/g) || []).length, 1, 'one render of the scene per frame');
});

test('nothing is cleared twice and the depth of the scene buffer is not resolved', () => {
    const render = page.slice(page.indexOf('function render() {\n  FRAME++;'), page.indexOf('function frame(now) {', page.indexOf('function render() {\n  FRAME++;')));
    assert.ok(!/renderer\.clear\(/.test(render), 'render() clears what it draws into, so a clear ahead of it does the same thing twice');
    assert.ok(page.includes('renderer.autoClear = !!additive;'), 'a quad pass writes all of its target; only the additive one is laid on the clear colour');
    assert.ok(!page.includes('if (!additive) renderer.clear(true, false, false);'));
    assert.ok(render.includes('renderer.properties.get(POST.scene).__ignoreDepthValues = true;'), 'three r149 resolves depth with colour unless told not to, and nothing reads it');
});

test('the fabrics run inside the scene\'s draw stream, once a frame, after a flush', () => {
    assert.equal((page.match(/raf = clothRaf\(frame\);/g) || []).length, 2, 'the loop and its start');
    assert.ok(page.includes('running = false; clothCancel(raf); } else start(); };'));
    assert.ok(page.includes('function frame(now) {\n  if (!running) return;\n  CLOTH_NOW = now;'), 'they are given the timestamp the browser would have given them');
    assert.ok(page.includes('floor.onBeforeRender = (r, s, cam) => { if (cam === camera) clothRun(r.getContext()); };'), 'the paving is the hook, and only for the main camera');
    const render = page.slice(page.indexOf('function render() {\n  FRAME++;'), page.indexOf('function frame(now) {', page.indexOf('function render() {\n  FRAME++;')));
    assert.ok(/renderer\.render\(scene, camera\);\s*clothRun\(renderer\.getContext\(\)\);/.test(render), 'and what the paving did not run is run right after the scene');

    /* the scheduler itself, with the browser stubbed out */
    const src = page.slice(page.indexOf('let CLOTH_MID ='), page.indexOf('function createCloth(output, plate, options) {'));
    const make = mode => {
        const log = { raf: [], cancelled: [] };
        const api = new Function('qs', 'requestAnimationFrame', 'cancelAnimationFrame', `let FRAME = 0; ${src}
            return { clothRaf, clothCancel, clothRun, frame: n => { FRAME = n; }, now: t => { CLOTH_NOW = t; }, size: () => CLOTH_Q.size };`)(
            () => mode, fn => { log.raf.push(fn); return log.raf.length; }, id => log.cancelled.push(id));
        return { api, log };
    };
    const gl = () => ({ n: 0, flush() { this.n++; } });

    const { api, log } = make('mid');
    const seen = [], g = gl();
    const loop = t => { seen.push(t); api.clothRaf(loop); };            /* a fabric: runs, then asks for its next frame */
    api.clothRaf(loop);
    assert.equal(log.raf.length, 0, 'the browser is not asked for a frame of its own');
    api.frame(1); api.now(16.5); api.clothRun(g); api.clothRun(g);
    assert.deepEqual(seen, [16.5], 'it ran once, with the frame\'s timestamp, however often it is asked');
    assert.equal(g.n, 1, 'after one flush');
    api.frame(2); api.now(33); api.clothRun(g);
    assert.deepEqual(seen, [16.5, 33], 'what it asked for runs a frame later');
    const empty = gl(); api.clothCancel(loop); api.frame(3); api.clothRun(empty);
    assert.equal(empty.n, 0, 'nothing waiting, nothing flushed');
    assert.equal(api.size(), 0);

    const raf = make('raf'), h = raf.api.clothRaf(loop);
    assert.equal(raf.log.raf.length, 1, '?cloth=raf hands the callback to the browser');
    assert.equal(raf.api.size(), 0);
    raf.api.clothCancel(h);
    assert.deepEqual(raf.log.cancelled, [h], 'and cancels it there');
});

test('only the cells of a foreground sheet that hold something are drawn', () => {
    assert.ok(page.includes('m.geometry.setIndex(litCells(m.geometry, L[1], 12, 12));'));
    /* the real function, on a synthetic sheet: a 12 × 12 grid of 120 × 60 texel cells with two marks on it */
    const src = page.match(/function litCells\(geo, cv, gx, gy\) \{[\s\S]*?\n\}\n/)[0];
    const litCells = new Function('THREE', src + '; return litCells;')({ BufferAttribute: class { constructor(array) { this.array = array; } } });
    const gx = 12, gy = 12, w = gx * 120, h = gy * 60, a = new Uint8Array(w * h * 4);
    const mark = (x, y) => { a[(y * w + x) * 4 + 3] = 1; };
    mark(5 * 120 + 60, 3 * 60 + 30);                 /* inside cell (5, 3) */
    mark(9 * 120 - 1, 8 * 60 + 59);                  /* the last texel of cell (8, 8): its right and lower neighbours are within reach */
    const index = []; for (let j = 0; j < gy; j++) for (let i = 0; i < gx; i++) { const p = j * (gx + 1) + i, q = p + gx + 1; index.push(p, q, p + 1, q, q + 1, p + 1); }
    const cells = litCells({ index: { array: Uint16Array.from(index) } }, { width: w, height: h, getContext: () => ({ getImageData: () => ({ data: a }) }) }, gx, gy);
    /* the first index of a cell is its own top-left vertex, j * (gx + 1) + i, which says which cell it is */
    const kept = new Set(); for (let k = 0; k < cells.array.length; k += 6) { const v = cells.array[k]; kept.add(Math.floor(v / (gx + 1)) * gx + v % (gx + 1)); }
    const at = (i, j) => j * gx + i;
    assert.ok(kept.has(at(5, 3)) && kept.has(at(8, 8)), 'the cells that hold a mark stay');
    assert.ok(kept.has(at(9, 8)) && kept.has(at(8, 9)) && kept.has(at(9, 9)), 'so do the neighbours the texture filter can reach from it');
    assert.equal(kept.size, 1 + 4, 'and nothing else');
    assert.equal(cells.array.length, kept.size * 6, 'whole cells, six indices each');
});

test('a heading word gives its layer back once its reveal has landed', () => {
    assert.ok(page.includes("e.target.style.willChange = 'auto'"));
});

test('layout properties are transitioned only on the two small fixed elements that keep them on purpose', () => {
    const layout = /^(width|height|margin(-[a-z]+)?|padding(-[a-z]+)?|left|right|top|bottom|inset|gap|font-size|all)$/;
    const offenders = new Map();
    for (const [, sel] of css.matchAll(/([^{}]+)\{([^{}]*)\}/g)) {
        for (const one of sel.split(',')) {
            const key = one.trim().replace(/\s+/g, ' ');
            const value = effective(key, 'transition');
            if (value && properties(value).some(p => layout.test(p))) offenders.set(key, value);
        }
    }
    /* the cursor ring (its 1px border would thicken if it were scaled) and the burger's bars */
    assert.deepEqual([...offenders.keys()].sort(), ['.cur-dot', '.nav-burger i']);
});
