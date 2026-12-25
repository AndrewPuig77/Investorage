// The 3D map: racks and boxes built from RACKS and the stock. Returns null when the browser has no 3D.
function buildModel(canvas, tag, onPick) {
  const T = THREE; let r;
  try { r = new T.WebGLRenderer({ canvas, antialias: true, alpha: true }); } catch (e) { document.body.classList.add('no3d'); return null; }
  r.setPixelRatio(Math.min(devicePixelRatio, 1.75)); r.shadowMap.enabled = true; r.shadowMap.type = T.PCFSoftShadowMap; r.setClearAlpha(0);
  const scene = new T.Scene(), cam = new T.OrthographicCamera(-1, 1, 1, -1, .1, 100), world = new T.Group(); scene.add(world);
  const mix = (a, b, t) => a + (b - a) * t, M = color => new T.MeshStandardMaterial({ color, roughness: .85 });
  const add = (parent, w, h, d, m, x, y, z, rad = .03) => { const o = new T.Mesh(new T.RoundedBoxGeometry(w, h, d, 2, Math.min(rad, w / 2.1, h / 2.1, d / 2.1)), m); o.position.set(x, y, z); o.castShadow = o.receiveShadow = true; parent.add(o); return o; };
  const card = (base, tape) => { const c = document.createElement('canvas'); c.width = c.height = 64; const g = c.getContext('2d'); g.fillStyle = base; g.fillRect(0, 0, 64, 64); g.fillStyle = tape; g.fillRect(26, 0, 12, 64); const t = new T.CanvasTexture(c); t.colorSpace = T.SRGBColorSpace; return new T.MeshStandardMaterial({ map: t, roughness: .85 }); };
  // posts, beams, walls, shelves, dark parts, highlight, floor, dock floor
  const colour = document.documentElement.dataset.color, night = colour === 'E', blend = (a, b, t) => '#' + new T.Color(a).lerp(new T.Color(b), t).getHexString();
  const P = !colour ? (document.documentElement.dataset.look === '2' ? ['#7D877F', '#4A524C', '#343A36', '#3B423D', '#0D0F0E', '#FFBE3D', '#272C29', '#313733'] : ['#4A5159', '#F1F2F3', '#F1F2F3', '#D9DDE0', '#2B3035', tone('hot'), '#E3E6E8', '#EEF0F1']) : night ? ['#8E7BE0', tone('band'), '#4A3D96', '#3A2F7C', '#0E0926', tone('hot'), '#322871', '#41358A'] : [tone('side'), tone('c2'), blend(tone('band'), '#ffffff', .25), blend(tone('side'), '#ffffff', .72), tone('ink'), tone('hot'), blend(tone('band'), '#ffffff', .62), blend(tone('band'), '#ffffff', .85)];
  const [cream, coral, teal, deep, ink, sun, floor, dockFloor] = P.map(M), dark = document.documentElement.dataset.look === '2';
  const tones = [card('#E2A65A', '#F6DDB4'), card('#D8934A', '#F0CF9F'), card('#EDBC78', '#FBE8C8')], lowCard = card('#E8503A', '#FBC8B8'), litCard = card(P[5], '#FFFFFF');
  add(world, 16.6, .5, 13.4, floor, 1.2, -.27, 0, .2); add(world, 16.6, 1.9, .26, teal, 1.2, .9, -6.6); add(world, .26, 1.9, 13.4, teal, -7, .9, 0);
  
  const SH = .95, spots = {}, racks = {}, X0 = -6.8, Z0 = -6.4;   // world position of the back left corner
  function buildRacks() { for (const n in racks) { world.remove(racks[n]); racks[n].traverse(o => o.geometry && o.geometry.dispose()); delete racks[n]; } for (const c in spots) if (c !== 'DOCK') delete spots[c];
  for (const [name, R] of Object.entries(RACKS)) {
    const g = new T.Group(), len = R.bays * 1.95, bw = 1.95, top = R.shelves * SH + .15; g.position.set(X0 + R.x + len / 2, 0, Z0 + R.z); g.userData.rack = name; racks[name] = g; world.add(g);
    for (let b = 0; b <= R.bays; b++) for (const d of [-.5, .5]) add(g, .1, top, .1, cream, -len / 2 + b * bw, top / 2, d);
    for (let s = 0; s < R.shelves; s++) { add(g, len, .05, .96, deep, 0, .13 + s * SH, 0, .01); for (const d of [-.5, .5]) add(g, len, .12, .07, coral, 0, .1 + s * SH, d, .02);
      for (let b = 0; b < R.bays; b++) { const code = `${name}-${b + 1}-${s + 1}`, hit = new T.Mesh(new T.BoxGeometry(bw - .1, SH - .12, 1), new T.MeshBasicMaterial({ color: P[5], transparent: true, opacity: 0, depthWrite: false })); hit.position.set(-len / 2 + (b + .5) * bw, .16 + s * SH + (SH - .12) / 2, 0); hit.userData = { code, rack: name }; g.add(hit); spots[code] = { hit, g, kids: [], w: bw }; } }
    const c = document.createElement('canvas'); c.width = c.height = 128; const x = c.getContext('2d'); x.fillStyle = P[4]; x.fillRect(0, 0, 128, 128); x.fillStyle = '#FFFBF4'; x.font = '600 84px Arial, sans-serif'; x.textAlign = 'center'; x.textBaseline = 'middle'; x.fillText(name, 64, 70);
    const t = new T.CanvasTexture(c); t.colorSpace = T.SRGBColorSpace; const plate = new T.Mesh(new T.PlaneGeometry(.95, .95), new T.MeshBasicMaterial({ map: t })); plate.position.set(len / 2 + .08, 1.5, 0); plate.rotation.y = Math.PI / 2; g.add(plate);
  } }
  buildRacks();
  // Loading dock: striped floor, a door in the back wall, a pallet that holds what is in the dock
  const dock = new T.Group(); dock.position.set(6.6, 0, -4.2); dock.userData.rack = 'DOCK'; world.add(dock); add(dock, 3.6, .02, 3.6, dockFloor, 0, .0, 0, .005); for (const [w, d, x, z] of [[3.6, .1, 0, 1.8], [3.6, .1, 0, -1.8], [.1, 3.6, 1.8, 0], [.1, 3.6, -1.8, 0]]) add(dock, w, .03, d, sun, x, .02, z, .01);
  add(world, 2.8, 1.6, .1, cream, 6.6, .8, -6.44); for (let i = 1; i < 4; i++) add(world, 2.8, .04, .04, ink, 6.6, i * .4, -6.37, .01); add(dock, 1.5, .14, 1.5, cream, 0, .1, .2);
  { const hit = new T.Mesh(new T.BoxGeometry(1.6, 1.2, 1.6), new T.MeshBasicMaterial({ transparent: true, opacity: 0, depthWrite: false, color: P[5] })); hit.position.set(0, .8, .2); hit.userData = { code: 'DOCK', rack: 'DOCK' }; dock.add(hit); spots.DOCK = { hit, g: dock, kids: [], w: 1.5, dock: true }; }
  add(world, 2.8, .1, 1.2, cream, 6.4, .9, 4.4); for (const a of [-1.25, 1.25]) for (const b of [-.46, .46]) add(world, .1, .85, .1, ink, 6.4 + a, .44, 4.4 + b); add(world, .6, .4, .5, tones[0], 5.9, 1.15, 4.4); add(world, .5, .06, .4, coral, 7, .98, 4.4);
  const lift = new T.Group(); add(lift, 1.05, .42, .72, sun, 0, .42, 0, .1); add(lift, .3, .4, .66, ink, -.4, .78, 0, .06); add(lift, .3, .42, .34, coral, -.1, .92, 0, .1); { const head = new T.Mesh(new T.SphereGeometry(.14, 20, 14), M('#8A4B2F')); head.position.set(-.08, 1.22, 0); const hat = new T.Mesh(new T.SphereGeometry(.16, 20, 10, 0, 6.3, 0, 1.4), cream); hat.position.set(-.08, 1.25, 0); lift.add(head, hat); }
  for (const z of [-.3, .3]) { add(lift, .05, .95, .05, ink, .3, 1.08, z); add(lift, .05, .95, .05, ink, -.42, 1.08, z); add(lift, .06, 1.6, .06, ink, .58, .86, z * .6); add(lift, .72, .05, .1, ink, .95, .16, z * .6); for (const x of [-.34, .34]) { const w = new T.Mesh(new T.CylinderGeometry(.2, .2, .14, 24), ink); w.rotation.x = Math.PI / 2; w.position.set(x, .2, z * 1.15); w.castShadow = true; lift.add(w); } } add(lift, .95, .05, .74, ink, -.06, 1.56, 0); add(lift, .62, .5, .6, tones[2], .98, .45, 0); world.add(lift);
  const route = new T.CatmullRomCurve3([[3.6, 1.9], [3.8, -1], [2.4, -2], [-3, -2], [-6.1, -2], [-6.3, -.2], [-6.1, 1.9], [-2, 2]].map(([x, z]) => new T.Vector3(x, 0, z)), true);
  scene.add(new T.HemisphereLight('#FFFFFF', '#AEB6BD', night ? 1.7 : 2)); const light = new T.DirectionalLight('#FFF8EE', night ? 2 : 1.7); light.position.set(8, 13, 6); light.castShadow = true; light.shadow.mapSize.set(2048, 2048); Object.assign(light.shadow.camera, { left: -13, right: 13, top: 13, bottom: -13, near: 1, far: 36 }); light.shadow.normalBias = .04; light.shadow.radius = 4; scene.add(light);

  function fill() {   // boxes for what is really in each spot: more stock, more boxes
    Object.entries(spots).forEach(([code, s], at) => { s.kids.forEach(k => { s.g.remove(k); k.geometry.dispose(); }); s.kids = []; const its = db.items.filter(i => i.spots[code]), qty = its.reduce((a, i) => a + i.spots[code], 0); if (!qty) return;
      const n = qty <= 5 ? 1 : qty < 20 ? 2 : qty < 50 ? 3 : qty < 100 ? 5 : 6, w = s.w * .27, low = its.some(i => level(i) === 'low');
      for (let k = 0; k < n; k++) { const h = .36, o = add(s.g, w, h, .72, low ? lowCard : tones[(k + at) % 3], s.hit.position.x + (k % 3 - (Math.min(n, 3) - 1) / 2) * (w + .05) + (k > 2 && n === 5 ? .12 : 0), s.dock ? .36 + Math.floor(k / 3) * .38 : s.hit.position.y - (SH - .12) / 2 + h / 2 + Math.floor(k / 3) * .38, s.dock ? .2 : 0); o.userData = { code, rack: s.g.userData.rack, base: o.material, z: o.position.z }; s.kids.push(o); } });
  }
  fill();

  let rack = null, spot = null, down = null, spin = 0, goal = 0, zoom = 1, W, H, half, shift; const target = new T.Vector3(1.2, .8, 0), aim = new T.Vector3(), ray = new T.Raycaster(), m = new T.Vector2();
  canvas.addEventListener('pointerdown', e => { down = { x: e.clientX, s: goal, moved: false }; canvas.setPointerCapture(e.pointerId); });
  canvas.addEventListener('pointermove', e => { if (!down) return; const d = e.clientX - down.x; if (Math.abs(d) > 5) down.moved = true; goal = Math.max(-1, Math.min(.7, down.s + d * .005)); });
  canvas.addEventListener('pointercancel', () => down = null);
  canvas.addEventListener('pointerup', e => { const click = down && !down.moved; down = null; if (!click) return; const b = canvas.getBoundingClientRect(); m.set((e.clientX - b.left) / b.width * 2 - 1, 1 - (e.clientY - b.top) / b.height * 2); ray.setFromCamera(m, cam);
    const hits = ray.intersectObjects([...Object.values(racks), dock].filter(g => g.visible), true).filter(h => h.object.userData.code); if (!hits.length) return onPick(null, null);
    // First click opens the rack; once it is open, a click picks the spot
    const u = hits[0].object.userData; onPick(u.rack, u.rack === rack || u.rack === 'DOCK' || spots[u.code].kids.length ? u.code : null); });
  function size() { W = canvas.clientWidth; H = canvas.clientHeight; r.setSize(W, H, false); half = canvas.dataset.fit ? (W > 600 ? Math.max(8.4, 11 * H / W) : Math.max(7.6, 11 * H / W)) : innerWidth > 860 ? Math.max(dark ? 9.4 : 8.6, 12.6 * H / W) : Math.max(6.4, 10 * H / W); } addEventListener('resize', size); size();
  const v = new T.Vector3(); let seen = true; new IntersectionObserver(e => { seen = e[0].isIntersecting; }).observe(canvas);
  function frame(now) {
    requestAnimationFrame(frame); if (!seen) return; const step = calm ? 1 : .09, wide = innerWidth > 860, open = rack && rack !== 'DOCK';
    if (open) aim.set(racks[rack].position.x, RACKS[rack].shelves * SH / 2, racks[rack].position.z); else if (rack) aim.set(5.4, .8, -3); else aim.set(1.2, .8, 0);
    target.lerp(aim, step); zoom = mix(zoom, open ? (RACKS[rack].shelves > 3 ? 1.35 : 1.5) : rack ? 1.4 : 1, step); spin = mix(spin, goal + (open ? -.42 : 0), step);
    const a = Math.PI / 4 + spin; cam.position.set(target.x + Math.sin(a) * 24, target.y + mix(17, 11, open ? 1 : 0), target.z + Math.cos(a) * 24); cam.lookAt(target);
    const hh = half / zoom; cam.top = hh; cam.bottom = -hh; cam.left = -hh * W / H; cam.right = hh * W / H; if (wide && !canvas.dataset.fit) cam.setViewOffset(W, H, rack ? W * .04 : -W * .05, dark ? -H * .035 : 0, W, H); else cam.clearViewOffset(); cam.updateProjectionMatrix();
    // Racks standing in front of the open one drop through the floor so it can be seen
    for (const [n, g] of Object.entries(racks)) { const sink = (open && RACKS[n].z > RACKS[rack].z) || false; g.position.y = mix(g.position.y, sink ? -5.2 : 0, step); g.visible = g.position.y > -3.6; }
    for (const [code, s] of Object.entries(spots)) { const on = code === spot; s.hit.material.opacity = mix(s.hit.material.opacity, on ? (s.kids.length ? .25 : .55) : 0, step); s.kids.forEach(k => { k.material = on ? litCard : k.userData.base; k.position.z = mix(k.position.z, k.userData.z + (on && !s.dock ? .34 : 0), step); }); }
    const u = calm ? .3 : (now || 0) / 1000 * .03 % 1; route.getPointAt(u, lift.position); const d = route.getTangentAt(u); lift.rotation.y = Math.atan2(-d.z, d.x); lift.visible = !rack && !canvas.dataset.still;
    r.render(scene, cam);
    tag.style.opacity = spot && wide ? 1 : 0; if (spot && spots[spot]) { spots[spot].hit.getWorldPosition(v); v.y += .62; v.project(cam); tag.textContent = spot === 'DOCK' ? 'Dock' : spot; tag.style.transform = `translate(${(v.x + 1) / 2 * W}px, ${(1 - v.y) / 2 * H}px) translate(-50%, -100%)`; }
  }
  frame(0);
  return { fill, rebuild() { buildRacks(); fill(); }, show(a, b) { if (rack !== a) goal = 0; rack = a; spot = b; } };
}
