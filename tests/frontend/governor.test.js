import assert from 'node:assert/strict';
import fs from 'node:fs';
import { test } from 'node:test';

/* the governor is a fragment of the landing page's script, so it is loaded the way the page loads it */
const source = fs.readFileSync(new URL('../../resources/landing/frag/governor.js', import.meta.url), 'utf8');
const { GOV, govern } = new Function(`${source}\nreturn { GOV, govern };`)();

/* A display that shows a frame every `vsync` seconds, and a GPU that needs gpu(scale, t) seconds to draw one:
   an interval is the GPU time rounded up to whole refreshes, plus whatever a stall adds. */
function run({ vsync = 1 / 60, gpu, seconds, stalls = {} }) {
    const state = { scale: 1, acc: 0, n: 0, cool: 0, wait: GOV.wait, probe: false, settle: 0 };
    const changes = [];
    let t = 0;
    let slowWindowSeconds = 0;
    while (t < seconds) {
        let raw = Math.ceil(Math.max(vsync, gpu(state.scale, t)) / vsync - 1e-9) * vsync;
        for (const [at, extra] of Object.entries(stalls)) {
            if (t <= +at && t + raw > +at) raw += extra;
        }
        t += raw;
        if (raw > GOV.slow) slowWindowSeconds += raw;
        if (t > 2.2) {
            const to = govern(state, raw, t);
            if (to) {
                changes.push({ t: +t.toFixed(1), from: state.scale, to });
                state.scale = to;
            }
        }
    }
    return { scale: state.scale, changes, slowSeconds: slowWindowSeconds };
}

test('a GPU with room to spare keeps full resolution and is never touched', () => {
    const r = run({ gpu: () => 0.004, seconds: 120 });
    assert.equal(r.scale, 1);
    assert.deepEqual(r.changes, []);
});

test('one stall is a long frame, not a reason to lose resolution for the rest of the visit', () => {
    for (const extra of [0.4, 0.9, 2.5]) {
        const r = run({ gpu: () => 0.004, seconds: 90, stalls: { 10: extra, 40: extra } });
        assert.equal(r.scale, 1, `stall of ${extra}s`);
        assert.deepEqual(r.changes, [], `stall of ${extra}s`);
    }
});

test('a GPU that cannot keep up is brought down to a scale it can afford, and no lower than the floor', () => {
    const r = run({ gpu: s => 0.04 * s * s, seconds: 300 });
    assert.ok(r.scale >= GOV.min && r.scale < 0.8, `settled at ${r.scale}`);
    assert.ok(r.changes[0].to < 1 && r.changes[0].t < 6, 'the first step down comes within a few seconds');
    const floor = run({ gpu: () => 0.5, seconds: 600 });
    assert.equal(floor.scale, GOV.min);
    assert.ok(floor.changes.every(c => c.to >= GOV.min));
});

test('probing upward backs off, so a GPU that cannot afford the pixels is only asked now and then', () => {
    const r = run({ gpu: s => 0.04 * s * s, seconds: 900 });
    const ups = r.changes.filter(c => c.to > c.from);
    assert.ok(ups.length <= 8, `${ups.length} probes in fifteen minutes`);
    assert.ok(r.slowSeconds < 30, `${r.slowSeconds.toFixed(1)}s of slow frames spent probing`);
    for (let i = 2; i < ups.length; i++) {
        assert.ok(ups[i].t - ups[i - 1].t >= ups[i - 1].t - ups[i - 2].t - 1, 'the gaps between probes never shrink');
    }
});

test('a probe that comes back slow is taken back to the scale that had held, not below it', () => {
    const r = run({ gpu: s => 0.04 * s * s, seconds: 900 });
    const c = r.changes;
    let pairs = 0;
    for (let i = 0; i + 1 < c.length; i++) {
        if (c[i].to > c[i].from && c[i + 1].to < c[i + 1].from) {
            pairs++;
            assert.equal(c[i + 1].to, c[i].from, `probe to ${c[i].to} at ${c[i].t}s`);
        }
    }
    assert.ok(pairs >= 3, `${pairs} failed probes seen`);
    const settled = c.filter(x => x.t > 100).flatMap(x => [x.from, x.to]);
    assert.ok(Math.max(...settled) - Math.min(...settled) < 0.1, 'after the first minutes the scale only moves within one probe step');
});

test('on a 60 Hz screen the resolution comes back once the slowdown is over', () => {
    /* slow for the first twenty seconds, then the GPU is free again: at 60 Hz no frame ever reports under 16.7 ms,
       which is why a fixed "fast enough" interval could never let the scale climb */
    const r = run({ gpu: (s, t) => (t < 20 ? 0.04 * s * s : 0.004), seconds: 140 });
    assert.ok(r.changes.some(c => c.to < c.from), 'it did drop while the GPU was busy');
    assert.equal(r.scale, 1);
});

test('a high refresh screen with headroom climbs back window by window', () => {
    const r = run({ vsync: 1 / 144, gpu: (s, t) => (t < 12 ? 0.04 * s * s : 0.004), seconds: 40 });
    assert.equal(r.scale, 1);
    const back = r.changes.filter(c => c.to > c.from);
    assert.ok(back.length >= 2 && back.at(-1).t < 30, `back at full resolution by ${back.at(-1).t}s`);
});

test('the frames right after a resize are not counted against the new scale', () => {
    const state = { scale: 1, acc: 0, n: 0, cool: 0, wait: GOV.wait, probe: false, settle: 0 };
    let t = 3;
    let to = 0;
    for (let i = 0; i < 60 && !to; i++) to = govern(state, 0.06, (t += 0.06));
    assert.ok(to > 0 && to < 1, 'a slow run drops the scale');
    assert.equal(state.settle, GOV.settle);
    const before = state.n;
    for (let i = 0; i < GOV.settle; i++) govern(state, 0.2, (t += 0.2));
    assert.equal(state.n, before, 'the settling frames add nothing to the next window');
    assert.equal(state.acc, 0);
});
