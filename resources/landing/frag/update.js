function updateWorld(dt) {
  WORLD.uT.value = clock;

  /* the focused chapter warms the lamps and brightens the glass */
  RIG.focusAmt = damp(RIG.focusAmt, RIG.focus >= 0 ? 1 : 0, 5, dt);
  const f = RIG.focusAmt;
  if (WORLD.hallHalo) WORLD.hallHalo.material.opacity = .30 + f * .14 + Math.sin(clock * .6) * .035;
  if (WORLD.towerHalo) WORLD.towerHalo.material.opacity = .20 + f * .08 + Math.sin(clock * .37) * .03;
  if (WORLD.hallLight) WORLD.hallLight.intensity = 2.4 * (1 + f * .30) * (1 + Math.sin(clock * .43) * .045);
  /* the moon only breathes — the haze in front of it is what actually moves */
  if (WORLD.moonHalo) WORLD.moonHalo.material.opacity = .44 + f * .10 + Math.sin(clock * .34) * .05;
  if (WORLD.lampLights) WORLD.lampLights.forEach((l, i) => {
    l.intensity = 3.0 * (1 + f * .55) * (.94 + .06 * Math.sin(clock * (1.3 + i * .4) + i * 2.1));
  });
  if (WORLD.facades) WORLD.facades.forEach(m => { m.emissiveIntensity = m.userData.glow * (1 + f * .22); });
  if (WORLD.towerLed) { const p = .88 + .12 * Math.sin(clock * 1.1); WORLD.towerLed.color.setRGB(.28 * p, .95 * p, 1.6 * p); }
  if (WORLD.stairLeds) { const p = .86 + .14 * Math.sin(clock * 1.7); WORLD.stairLeds.color.setRGB(1.5 * p, .86 * p, .36 * p); }
  if (WORLD.pools) { WORLD.pools.material.opacity = .30 * (1 + f * .5); WORLD.streaks.material.opacity = .16 * (1 + f * .6); }
  /* signal heads: green, then amber, then red — offset between the two posts */
  if (WORLD.signals) WORLD.signals.forEach(s => {
    const t = (clock + s.ph) % 14, on = t < 7 ? 2 : (t < 9 ? 1 : 0);
    s.mats.forEach((m, i) => { const k = i === on ? 1 : .06; m.color.setRGB(s.cols[i][0] * k, s.cols[i][1] * k, s.cols[i][2] * k); });
  });

  /* haze slides across the plaza */
  if (WORLD.haze) WORLD.haze.forEach(h => {
    h.position.x = h.userData.x0 + Math.sin(clock * h.userData.sp + h.userData.ph) * 5.5;
    h.quaternion.copy(camera.quaternion);
  });

  /* ripples on the standing water */
  if (WORLD.ripples) WORLD.ripples.forEach(r => {
    const u = r.userData;
    u.t += dt * u.sp;
    if (u.t > 4) { u.t = 0; u.x = (Math.random() - .5) * 26; u.z = -.2 + Math.random() * 16; }
    const k = u.t / 4;
    const s = .3 + k * 4.2;
    r.scale.set(s, s, 1);
    r.position.set(u.x, .02, u.z);
    r.material.opacity = Math.sin(k * Math.PI) * .16;
  });

  /* the type rises from behind the planting, then dissolves as you close on it */
  if (WORD.group) {
    const near = smooth(0.02, 0.92, RIG.smooth);
    WORD.glyphs.forEach((g, i) => {
      const st = clamp((WORD.reveal - i * .075) / .62, 0, 1);
      const e = easeOut(st);
      g.position.y = g.userData.baseY - (1 - e) * (WORD.ink.asc * 1.15);
      g.material.opacity = e * (1 - near * .96);
      g.visible = g.material.opacity > .004;
    });
  }
  /* the cut-out layers dissolve as the camera reaches them, so the path can
     walk straight through the planting instead of steering around the veil */
  if (WORLD.fg) WORLD.fg.forEach(m => {
    const a = smooth(.9, 4.6, camera.position.z - m.position.z);
    m.material.opacity = a;
    m.visible = a > .006;
  });
  updateLeaves(dt);
  updateWisps(dt);
  if (CARDS.length) CARDS.forEach(C => { const u = C.cam.userData; u.push = damp(u.push, u.want, 3.4, dt); });
}

