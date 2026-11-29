/* When the fabrics' frames run.

   A fabric's frame — the wave step, the shape of the cloth, two draw calls — is
   about 3 ms of plain JavaScript on this iGPU, and the browser used to run it as a
   callback of its own, next to the scene's. The GPU sat idle for those milliseconds
   while the main thread worked out folds, and then the main thread sat blocked for
   as long while the GPU drew the scene: in the chapter that shows all three
   fabrics that was ≈ 7.6 ms of every frame.

   The scene is drawn long after the main thread has sent it. So the frames now run
   from inside the scene's own draw stream (the paving's onBeforeRender, which is
   about two thirds of the way through it), after a flush that hands the GPU what
   has been issued so far: it works through the scene while the main thread does the
   fabrics' arithmetic. The same simulation, the same draws, the same timestamp
   each of them would have been given — about half of that cost is gone, and the
   rest is the fabrics' own two draws. If the paving is not in view the frames run
   right after the scene instead (render.js), as they used to run after it.

   `?cloth=raf` brings back the browser's own scheduling, for comparing. */
let CLOTH_MID = qs('cloth', 'mid') !== 'raf';
const CLOTH_Q = new Set();
let CLOTH_NOW = 0, CLOTH_DONE = -1;
const clothRaf = fn => { if (CLOTH_MID) { CLOTH_Q.add(fn); return fn; } return requestAnimationFrame(fn); };
const clothCancel = h => { CLOTH_Q.delete(h); if (typeof h === 'number') cancelAnimationFrame(h); };
/* once a frame: what is waiting runs; what it asks for next waits for the next frame */
function clothRun(gl) {
  if (CLOTH_DONE === FRAME) return;
  CLOTH_DONE = FRAME;
  if (!CLOTH_Q.size) return;
  if (gl) gl.flush();
  const due = [...CLOTH_Q]; CLOTH_Q.clear();
  for (let i = 0; i < due.length; i++) due[i](CLOTH_NOW);
}
