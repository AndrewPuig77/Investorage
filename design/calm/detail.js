// One small 3D object per look: a box, a shelf or a forklift. It turns a little towards the pointer
// and does one thing when you point at it or tap it. It only redraws while something is moving.
function makeDetail(canvas) {
  const T = THREE, look = +(canvas.dataset.object || document.documentElement.dataset.look), colour = document.documentElement.dataset.color, night = document.documentElement.dataset.color === 'E'; let r;
  const body = tone(night || !colour ? 'hot' : look === 3 ? 'side' : 'c3');
  try { r = new T.WebGLRenderer({ canvas, antialias: true, alpha: true }); } catch (e) { document.body.classList.add('no3d'); return; }
  r.setPixelRatio(Math.min(devicePixelRatio, 2)); r.shadowMap.enabled = true; r.shadowMap.type = T.PCFSoftShadowMap; r.setClearAlpha(0);
  const scene = new T.Scene(), cam = new T.PerspectiveCamera(24, 1, .1, 60), all = new T.Group(); scene.add(all); cam.position.set(0, 3.4, 11); cam.lookAt(0, .05, 0);
  const M = (color, rough = .7) => new T.MeshStandardMaterial({ color, roughness: rough }), mix = (a, b, t) => a + (b - a) * t;
  const rb = (p, w, h, d, m, x = 0, y = 0, z = 0, rad = .04) => { const o = new T.Mesh(new T.RoundedBoxGeometry(w, h, d, 4, Math.min(rad, w / 2.05, h / 2.05, d / 2.05)), m); o.position.set(x, y, z); o.castShadow = o.receiveShadow = true; p.add(o); return o; };
  const face = (base, tape) => { const c = document.createElement('canvas'); c.width = c.height = 512; const g = c.getContext('2d'); g.fillStyle = base; g.fillRect(0, 0, 512, 512); if (tape) { g.fillStyle = tape; g.fillRect(222, 0, 68, 512); g.fillStyle = '#FBFAF7'; g.fillRect(330, 310, 140, 120); g.fillStyle = '#26282B'; for (let i = 0; i < 14; i++) g.fillRect(346 + i * 7.6, 328, i % 3 ? 3 : 5, 50); g.fillRect(346, 394, 84, 9); } const t = new T.CanvasTexture(c); t.colorSpace = T.SRGBColorSpace; t.anisotropy = 8; return new T.MeshStandardMaterial({ map: t, roughness: .85 }); };
  let act, base = -.5;   // act(t): the one thing it does, t from 0 to 1

  if (look === 1) {
    const W = 2.3, H = 1.5, D = 1.7, K = .045, side = face('#D9A066', '#EFCF9F'), plain = M('#CF965C', .9), inner = M('#B27F49', .95), flaps = [];
    const wall = (w, h, d, x, y, z, m) => { const o = new T.Mesh(new T.BoxGeometry(w, h, d), m); o.position.set(x, y, z); o.castShadow = o.receiveShadow = true; all.add(o); };
    wall(W, K, D, 0, -H / 2, 0, inner); wall(W, H, K, 0, 0, D / 2, side); wall(W, H, K, 0, 0, -D / 2, plain); wall(K, H, D, W / 2, 0, 0, plain); wall(K, H, D, -W / 2, 0, 0, plain);
    const flap = (w, d, x, z, axis, dir, up) => { const h = new T.Group(); h.position.set(x, H / 2 + up, z); const o = new T.Mesh(new T.BoxGeometry(w, .035, d), plain); o.castShadow = o.receiveShadow = true; o.position.set(axis === 'z' ? dir * w / 2 : 0, 0, axis === 'x' ? dir * d / 2 : 0); h.add(o); all.add(h); flaps.push([h, axis, dir]); };
    flap(W, D / 2, 0, D / 2, 'x', -1, .04); flap(W, D / 2, 0, -D / 2, 'x', 1, .04); flap(W / 2.4, D, -W / 2, 0, 'z', 1, 0); flap(W / 2.4, D, W / 2, 0, 'z', -1, 0);
    const inside = new T.Group(); all.add(inside); const hot = M(body, .45); rb(inside, .8, .8, .8, hot, -.45, 0, .1, .1); rb(inside, .62, .62, .62, M(tone('c2'), .5), .5, -.06, -.15, .08); inside.children[1].rotation.y = .4;
    act = t => { flaps.forEach(([h, axis, dir], i) => { const u = Math.min(1, Math.max(0, t * 1.5 - (i < 2 ? 0 : .5))); h.rotation[axis] = (axis === 'x' ? -dir : dir) * (axis === 'x' ? -1 : 1) * u * (axis === 'x' ? -2.2 : 2.2); }); inside.position.y = -.25 + Math.max(0, t - .3) * 1.1; };
    all.position.y = -.3;
  } else if (look === 2) {
    const post = M(tone(night ? 'on-band' : colour ? 'side' : 'muted'), .5), shelf = M('#F4F5F7', .7), beam = M(tone('c2'), .6), card = face('#B98650', '#D9B27E'), lit = new T.MeshStandardMaterial({ color: body, emissive: body, emissiveIntensity: .15, roughness: .5 });
    for (const x of [-1.45, 0, 1.45]) for (const z of [-.45, .45]) rb(all, .09, 3.1, .09, post, x, 0, z, .02);
    for (const y of [-1.42, -.45, .52]) { rb(all, 2.98, .04, .92, shelf, 0, y, 0, .01); for (const z of [-.45, .45]) rb(all, 2.98, .12, .06, beam, 0, y - .03, z, .02); }
    [[-1.05, -1.42, .6, .55], [-.4, -1.42, .52, .42], [.75, -1.42, .95, .62], [-.75, -.45, .9, .5], [.42, -.45, .5, .6], [1.05, -.45, .55, .4], [-1.02, .52, .55, .5]].forEach(([x, y, w, h]) => rb(all, w, h, .7, card, x, y + .02 + h / 2, 0, .02));
    const one = rb(all, .85, .62, .72, lit, .73, .86, 0, .05); act = t => { one.position.z = t * .62; one.position.y = .86 + Math.sin(t * Math.PI / 2) * .06; lit.emissiveIntensity = .12 + t * .3; }; base = -.45; all.position.y = -.02;
  } else {
    const blue = M(body, .35), dark = M(tone('on-band'), .5), pale = M('#F4F7F9', .5), card = face('#D9A066', '#EFCF9F'), truck = new T.Group(); all.add(truck);
    rb(truck, 1.7, .62, 1.15, blue, .1, -.45, 0, .16); rb(truck, .5, .62, 1.05, blue, .78, -.05, 0, .16); rb(truck, .55, .14, .62, dark, .12, -.08, 0, .06); rb(truck, .14, .6, .6, dark, .42, .2, 0, .06); rb(truck, .1, .5, .1, dark, -.42, .02, 0, .03).rotation.z = .4;
    for (const z of [-.5, .5]) { rb(truck, .08, 1.5, .08, dark, .82, .82, z, .03); rb(truck, .08, 1.75, .08, dark, -.5, .7, z, .03).rotation.z = -.12; } rb(truck, 1.5, .08, 1.12, dark, .2, 1.56, 0, .04);
    for (const x of [-.45, .68]) for (const z of [-.6, .6]) { const w = new T.Mesh(new T.CylinderGeometry(.33, .33, .24, 40), dark); w.rotation.x = Math.PI / 2; w.position.set(x, -.8, z); w.castShadow = true; truck.add(w); const c = new T.Mesh(new T.CylinderGeometry(.15, .15, .26, 32), pale); c.rotation.x = Math.PI / 2; c.position.copy(w.position); truck.add(c); }
    for (const z of [-.3, .3]) rb(truck, .1, 2.5, .1, dark, -.95, .15, z, .03); const forks = new T.Group(); truck.add(forks); rb(forks, .08, .5, .95, dark, -1.03, -.7, 0, .03); for (const z of [-.28, .28]) rb(forks, 1.05, .07, .16, dark, -1.55, -.95, z, .02); rb(forks, .9, .75, .95, card, -1.6, -.53, 0, .03);
    act = t => { forks.position.y = t * 1.35; }; base = .5; truck.position.x = .4; all.position.y = -.05;
  }
  const ground = new T.Mesh(new T.PlaneGeometry(30, 30), new T.ShadowMaterial({ opacity: .2 })); ground.rotation.x = -Math.PI / 2; ground.position.y = look === 1 ? -1.08 : look === 2 ? -1.58 : -1.18; ground.receiveShadow = true; scene.add(ground);
  scene.add(new T.HemisphereLight('#FFFFFF', '#B9C0C7', 2)); const sun = new T.DirectionalLight('#FFF7EA', 1.9); sun.position.set(-3.5, 7, 5); sun.castShadow = true; sun.shadow.mapSize.set(1024, 1024); Object.assign(sun.shadow.camera, { left: -4, right: 4, top: 4, bottom: -4, near: 1, far: 18 }); sun.shadow.normalBias = .02; sun.shadow.radius = 5; scene.add(sun);

  let W = 0, H = 0, turn = 0, tip = 0, on = 0, t = 0, turnTo = 0, tipTo = 0, running = false;
  const draw = () => { all.rotation.set(tip, base + turn, 0); act(t * t * (3 - 2 * t)); r.render(scene, cam); };
  function step() { turn = mix(turn, turnTo, .1); tip = mix(tip, tipTo, .1); t += Math.sign(on - t) * Math.min(.035, Math.abs(on - t)); if (calm) { turn = turnTo; tip = tipTo; t = on; } draw(); running = Math.abs(turn - turnTo) + Math.abs(tip - tipTo) > .002 || t !== on; if (running) requestAnimationFrame(step); }
  canvas.play = v => { on = +v; wake(); };   // lets the page trigger it too
  const wake = () => { if (!running) { running = true; requestAnimationFrame(step); } };
  new ResizeObserver(() => { W = canvas.clientWidth; H = canvas.clientHeight; if (!W || !H) return; r.setSize(W, H, false); cam.aspect = W / H; cam.fov = W / H < 1 ? 30 : 24; cam.updateProjectionMatrix(); draw(); }).observe(canvas);
  if (!calm) addEventListener('pointermove', e => { if (e.pointerType === 'touch') return; const b = canvas.getBoundingClientRect(); turnTo = Math.max(-1, Math.min(1, (e.clientX - b.left - W / 2) / innerWidth * 2)) * .4; tipTo = Math.max(-1, Math.min(1, (e.clientY - b.top - H / 2) / innerHeight * 2)) * .1; wake(); });
  canvas.addEventListener('pointerenter', e => { if (e.pointerType !== 'touch') { on = 1; wake(); } }); canvas.addEventListener('pointerleave', e => { if (e.pointerType !== 'touch') { on = 0; wake(); } }); canvas.addEventListener('click', e => { if (e.pointerType === 'touch') { on = on ? 0 : 1; wake(); } });
}
document.querySelectorAll('.detail').forEach(makeDetail);
