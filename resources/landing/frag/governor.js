/* ======================================================== the resolution governor
   The scene is fill-bound, so pixels are the one knob worth turning, and the
   frame loop turns it from the raw frame interval. A single number has to tell
   apart three things that look alike in it:
     · a GPU that cannot keep up   — slow on every frame: step the scale down;
     · a display that caps the rate — a 60 Hz screen never reports under 16.7 ms
                                      however idle the GPU is, so "fast enough
                                      to climb" cannot be an absolute number;
     · a stall                      — one shader compile or one resize is a
                                      single long frame, not a slow second.
   Down is quick. Up is a probe: after a cool-down it tries one step, and a step
   that comes back slow is taken back to the scale that had held, and doubles
   the wait before the next try — so a GPU that really cannot afford the pixels
   is only asked now and then, and never ends up lower for having been asked.
   The frame loop passes the raw interval; the answer is the new scale, or 0
   for "leave it". */
const GOV = { min: .55, win: 40, span: .9, slow: .0230, fast: .0138, stall: .1, settle: 4, wait: 8, maxWait: 240 };
function govern(P, raw, now) {
  if (P.settle > 0) { P.settle--; return 0; }       /* the frames after a resize carry the cost of the resize */
  P.acc += Math.min(raw, GOV.stall); P.n++;         /* a stall counts as one slow frame, not as seconds */
  if (P.n < GOV.win && P.acc <= GOV.span) return 0;
  const avg = P.acc / P.n; P.acc = 0; P.n = 0;
  let next = 0;
  if (avg > GOV.slow) {
    if (P.probe) { P.wait = Math.min(P.wait * 2, GOV.maxWait); next = P.back; }                          /* too much: back to what held */
    else if (P.scale > GOV.min) next = Math.max(GOV.min, P.scale * (avg > .05 ? .64 : .85));
    P.cool = now + P.wait;
  } else {
    if (P.probe) P.wait = Math.max(GOV.wait, P.wait / 2);      /* it held: ask again sooner */
    if (P.scale < 1 && now >= P.cool) {
      next = Math.min(1, P.scale + .08); P.back = P.scale;
      P.cool = avg < GOV.fast ? 0 : now + P.wait;              /* a screen with room to spare climbs window by window */
    }
  }
  P.probe = next > P.scale;
  if (next) P.settle = GOV.settle;
  return next;
}
