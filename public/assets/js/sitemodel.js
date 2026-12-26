// The real map in 3D: the whole site with its buildings, or one building with its racks.
// Built for big maps: every rack part of one kind is a single instanced mesh, clicks are worked out
// with boxes instead of meshes, and nothing is drawn while nothing moves.
//
// createMap(canvas, labels, { onBuilding(id), onArea(id), onSpot(areaID, bay, shelf), onNothing() })
// returns null when the browser has no 3D. load(data) takes centimetres:
//   { building: id or null, buildings: [{ id, name, code, w, d, x, y, lit }], shelf: usual shelf height,
//     areas: [{ id, b: buildingID, name, code, kind, x, y, w, d, bays, shelves, facing, sh }], loads: [[areaID, bay, shelf, units, low]] }
// show({ area, spot: [bay, shelf] or null, lit: [[areaID, bay, shelf]], route }) says what is picked and what is lit up.
// route is a walk through the building: { me: [x, y], next: [[x, y]...], rest: [[[x, y]...]...], stops: [[x, y, name]...],
//   walked: the way just walked, or nothing, goal: [areaID, bay, shelf] }
function createMap(canvas, labels, on) {
  const T = THREE, slow = matchMedia('(prefers-reduced-motion: reduce)').matches; let r;
  try { r = new T.WebGLRenderer({ canvas, antialias: true, alpha: true }); } catch (e) { return null; }
  r.setPixelRatio(Math.min(devicePixelRatio, 1.75)); r.setClearAlpha(0); r.localClippingEnabled = true;
  r.shadowMap.enabled = true; r.shadowMap.autoUpdate = false;
  const scene = new T.Scene(), cam = new T.OrthographicCamera(-1, 1, 1, -1, .1, 1000), ink = labels.getContext('2d');
  scene.add(new T.HemisphereLight('#FFFFFF', '#AEB6BD', 2));
  const light = new T.DirectionalLight('#FFF8EE', 1.7); light.castShadow = true; light.shadow.normalBias = .05; light.shadow.radius = 4; scene.add(light, light.target);

  // Everything nearer than the first plane is cut away, so the racks in front of the open one don't hide it.
  // In a full building everything behind the second is cut away too, or the open rack would drown in the rest.
  const plane = () => ({ normal: new T.Vector3(0, 0, -1), constant: 1e6, distanceToPoint(p) { return this.normal.dot(p) + this.constant; }, clone() { return this; } }), cut = plane(), behind = plane();
  const cuttable = { roughness: .85, clippingPlanes: [cut, behind], clipShadows: true };
  const M = (color, more) => new T.MeshStandardMaterial(Object.assign({ color, roughness: .85 }, more));
  const card = (base, tape) => { const c = document.createElement('canvas'); c.width = c.height = 64; const g = c.getContext('2d'); g.fillStyle = base; g.fillRect(0, 0, 64, 64); g.fillStyle = tape; g.fillRect(26, 0, 12, 64); const t = new T.CanvasTexture(c); t.colorSpace = T.SRGBColorSpace; return new T.MeshStandardMaterial(Object.assign({ map: t }, cuttable)); };
  const mats = {
    post: M('#4A5159', cuttable), beam: M('#F1F2F3', cuttable), deck: M('#D9DDE0', cuttable), block: M('#D2A874'), floor: M('#E9EBED'), wall: M('#F4F5F6', { clippingPlanes: [cut] }), paint: M('#F4F5F6'), line: M('#FF7A2F'),
    box: [card('#E2A65A', '#F6DDB4'), card('#D8934A', '#F0CF9F'), card('#EDBC78', '#FBE8C8')], low: card('#E8503A', '#FBC8B8'), lit: card('#FF7A2F', '#FFFFFF'),
    heat: ['#C9CED3', '#FBE3A2', '#F2B84B', '#D4553A', '#8E1F1F'].map(c => M(c, cuttable)), room: ['#C9CED3', '#CFE6D6', '#9CD0AE', '#5FB37E', '#2E8F55'].map(c => M(c)), free: M('#3FA769', Object.assign({ transparent: true, opacity: .5, depthWrite: false }, cuttable)),
    later: M('#8D959C'), through: new T.MeshBasicMaterial({ color: '#FF7A2F', transparent: true, opacity: .3, depthTest: false, depthWrite: false }),
    glow: new T.MeshBasicMaterial({ color: '#FF7A2F', transparent: true, opacity: .4, depthWrite: false }),
    zones: ['#DCE7F3', '#E3EFE0', '#F6E9D2', '#EADFF0', '#D9ECEC'].map(c => M(c)),
  };
  const cube = new T.BoxGeometry(1, 1, 1), TURN = { S: 0, E: Math.PI / 2, N: Math.PI, W: -Math.PI / 2 };
  const m4 = new T.Matrix4(), q = new T.Quaternion(), pos = new T.Vector3(), size = new T.Vector3(), up = new T.Vector3(0, 1, 0), v = new T.Vector3();

  let data = null, world = new T.Group(), extra = new T.Group(), racks = new Map(), things = [], loads = new Map(), many = false;
  let open = null, spot = null, lit = [], top = false, W = 1, H = 1;
  let view = { x: 0, y: 0, z: 0, hh: 10, az: Math.PI / 4, el: .62 }, goal = Object.assign({}, view), dirty = true, fresh = true, reach = 10, cutGoal = 1e6;
  scene.add(world, extra);

  // A walk: a line on the floor to the next stop, a thinner one for the rest, and someone walking it
  let route = null, stride = null;
  const walker = new T.Group(); {
    const vest = new T.Mesh(new T.CylinderGeometry(.2, .26, .72, 20), M('#FF7A2F')), legs = new T.Mesh(new T.CylinderGeometry(.19, .17, .8, 20), M('#17191C')), head = new T.Mesh(new T.SphereGeometry(.17, 20, 14), M('#D9A97F')), hat = new T.Mesh(new T.SphereGeometry(.19, 20, 10, 0, Math.PI * 2, 0, Math.PI / 2), M('#F4F5F6'));
    legs.position.y = .4; vest.position.y = 1.14; head.position.y = 1.66; hat.position.y = 1.69; walker.add(legs, vest, head, hat); walker.children.forEach(m => { m.castShadow = true; }); walker.visible = false; scene.add(walker);
  }
  const inMetres = list => list.map(p => [p[0] / 100, p[1] / 100]), pixel = hh => 2 * hh / H;
  function strips(list, wide, y) { const out = []; for (let i = 1; i < list.length; i++) { const [a, b] = [list[i - 1], list[i]], w = Math.abs(a[0] - b[0]), d = Math.abs(a[1] - b[1]); if (w + d < .01) continue; const straight = w < .01 || d < .01; out.push([(a[0] + b[0]) / 2, y, (a[1] + b[1]) / 2, straight ? w + wide : Math.hypot(w, d), .03, straight ? d + wide : wide, straight ? 0 : -Math.atan2(b[1] - a[1], b[0] - a[0])]); } return out; }
  function drawRoute() {
    const thin = Math.max(.1, 3 * pixel(goal.hh)), wide = Math.max(.2, 7 * pixel(goal.hh)); walker.scale.setScalar(Math.max(1, 46 * pixel(goal.hh) / 1.88));
    for (const leg of route.rest) many4(mats.later, strips(inMetres(leg), thin, .04), extra, false);
    const now = strips(inMetres(route.next), wide, .06); many4(mats.line, now, extra, false); many4(mats.through, now, extra, false);
    if (!stride) walker.position.set(route.me[0] / 100, 0, route.me[1] / 100);
  }

  // Lists of boxes, drawn in one go
  function many4(material, list, parent = world, shadow = true) {
    if (!list.length) return;
    const mesh = new T.InstancedMesh(cube, material, list.length); mesh.frustumCulled = false; mesh.castShadow = shadow; mesh.receiveShadow = true;
    list.forEach((b, i) => { q.setFromAxisAngle(up, b[6] || 0); m4.compose(pos.set(b[0], b[1], b[2]), q, size.set(b[3], b[4], b[5])); mesh.setMatrixAt(i, m4); });
    mesh.instanceMatrix.needsUpdate = true; parent.add(mesh);
  }
  const clear = g => { while (g.children.length) { const o = g.children[0]; g.remove(o); if (o.dispose) o.dispose(); } };

  // Where a rack stands, in metres: its middle, length, depth, shelf height and which way it faces
  function measure(a, ox, oz) {
    const side = a.facing === 'E' || a.facing === 'W', sh = (a.sh || data.shelf) / 100;
    return { a, x: ox + (a.x + a.w / 2) / 100, z: oz + (a.y + a.d / 2) / 100, w: a.w / 100, d: a.d / 100, len: (side ? a.d : a.w) / 100, deep: (side ? a.w : a.d) / 100, turn: TURN[a.facing] || 0, sh, tall: a.kind === 'rack' ? a.shelves * sh : .05 };
  }
  // A point beside the rack's own middle, turned with it. +x runs along the bays, +z is the front.
  const at = (R, lx, y, lz) => [R.x + lx * Math.cos(R.turn) + lz * Math.sin(R.turn), y, R.z - lx * Math.sin(R.turn) + lz * Math.cos(R.turn)];
  const part = (R, lx, y, lz, w, h, d) => [...at(R, lx, y, lz), w, h, d, R.turn];

  function boxesFor(R, bay, shelf, units, few) {   // more stock, more boxes
    const n = few ? 1 : units <= 5 ? 1 : units < 20 ? 2 : units < 50 ? 3 : units < 100 ? 5 : 6, list = [];
    if (R.a.kind === 'open') {
      const bw = Math.min(.9, R.len / 5), k = few ? 1 : n;
      for (let i = 0; i < k; i++) list.push(part(R, (i % 3 - 1) * bw * 1.12, .06 + .35 * bw + Math.floor(i / 3) * .72 * bw, 0, bw, .7 * bw, bw));
      return list;
    }
    const bw = R.len / R.a.bays, x = -R.len / 2 + (bay - .5) * bw, y = (shelf - 1) * R.sh + .16, room = R.sh - .28;
    if (few) { const f = .35 + Math.min(1, units / 90) * .6; return [part(R, x, y + room * f / 2, 0, bw * .8, room * f, R.deep * .74)]; }
    const w = bw * .27, h = Math.min(room / 2.05, .5);
    for (let i = 0; i < n; i++) list.push(part(R, x + (i % 3 - (Math.min(n, 3) - 1) / 2) * (w + .05) + (i > 2 && n === 5 ? (w + .05) / 2 : 0), y + h / 2 + Math.floor(i / 3) * (h + .01), 0, w, h, R.deep * .74));
    return list;
  }

  function load(next) {
    const same = data && data.building === next.building && Object.assign({}, goal); data = next; clear(world); clear(extra); racks = new Map(); things = []; loads = new Map(); open = spot = null; lit = []; route = stride = null; walker.visible = false; cut.constant = behind.constant = cutGoal = 1e6;
    let x0 = 0, z0 = 0, x1, z1, y1 = 3;
    if (data.building === null) {
      const slabs = [], walls = [], blocks = [[], [], [], [], []], heat = new Map(data.heat || []), B = data.buildings;
      x0 = Math.min(...B.map(b => b.x)) / 100; z0 = Math.min(...B.map(b => b.y)) / 100; x1 = Math.max(...B.map(b => b.x + b.w)) / 100; z1 = Math.max(...B.map(b => b.y + b.d)) / 100;
      const where = new Map(B.map(b => [b.id, b])), tall = new Map();
      for (const a of data.areas) { const b = where.get(a.b); if (!b || a.kind === 'zone') continue; const R = measure(a, b.x / 100, b.y / 100); if (a.kind === 'rack') { const few = data.areas.length > 600 ? 1 : Math.min(8, a.shelves), one = R.tall / few; for (let s = 0; s < few; s++) blocks[heat.get(a.id) || 0].push([R.x, .1 + (s + .5) * one, R.z, R.w, one * (few > 1 ? .62 : 1), R.d]); tall.set(b.id, Math.max(tall.get(b.id) || 0, R.tall)); } }
      for (const b of B) {
        const w = b.w / 100, d = b.d / 100, cx = b.x / 100 + w / 2, cz = b.y / 100 + d / 2, h = Math.max(2, Math.min(8, Math.max(w, d) * .06)), t = Math.max(.25, Math.min(w, d) * .008);
        slabs.push([cx, 0, cz, w, .2, d]); walls.push([cx, h / 2, b.y / 100, w, h, t], [cx, h / 4, b.y / 100 + d, w, h / 2, t], [b.x / 100, h / 2, cz, t, h, d], [b.x / 100 + w, h / 4, cz, t, h / 2, d]);
        const high = Math.max(h, tall.get(b.id) || 0); y1 = Math.max(y1, high);
        things.push({ building: b, x: cx, z: cz, w, d, tall: high });
      }
      many4(mats.floor, slabs); many4(mats.wall, walls); blocks.forEach((list, i) => many4(data.show ? mats[data.show === 'busy' ? 'heat' : 'room'][i] : mats.block, list));
    } else {
      const b = data.buildings.find(x => x.id === data.building), w = b.w / 100, d = b.d / 100, posts = [], beams = [], decks = [], paint = [], lines = [], zones = [], boxes = [[], [], []], lows = [], tinted = [[], [], [], [], []], heat = new Map((data.heat || []).map(h => [h.slice(0, 3).join('/'), h[3]])); x1 = w; z1 = d;
      const wall = Math.min(2.4, Math.max(1.2, Math.min(w, d) * .12));
      many4(mats.floor, [[w / 2, -.15, d / 2, w + .5, .3, d + .5]]); many4(mats.wall, [[w / 2, wall / 2, -.12, w + .5, wall, .25], [-.12, wall / 2, d / 2, .25, wall, d + .5]]);
      let zone = 0, postCount = 0; const mine = data.areas.filter(a => a.b === b.id);
      for (const a of mine) if (a.kind === 'rack') postCount += a.bays + 1;
      for (const a of mine) {
        const R = measure(a, 0, 0); racks.set(a.id, R);
        if (a.kind === 'zone') { (zones[zone % 5] = zones[zone % 5] || []).push([R.x, .012, R.z, R.w, .02, R.d]); zone++; continue; }
        if (a.kind === 'open') { paint.push([R.x, .02, R.z, R.w, .03, R.d]); for (const s of [-1, 1]) lines.push([R.x, .035, R.z + s * (R.d / 2 - .05), R.w, .03, .1], [R.x + s * (R.w / 2 - .05), .035, R.z, .1, .03, R.d]); continue; }
        y1 = Math.max(y1, R.tall); const bw = R.len / a.bays, high = a.shelves * R.sh + .15, every = postCount > 12000 ? a.bays : 1, thin = Math.min(.1, R.deep * .12);
        for (let i = 0; i <= a.bays; i += every) for (const s of [-1, 1]) posts.push(part(R, -R.len / 2 + i * bw, high / 2, s * (R.deep / 2 - thin / 2), thin, high, thin));
        for (let s = 0; s < a.shelves; s++) { decks.push(part(R, 0, .13 + s * R.sh, 0, R.len, .05, R.deep * .92)); for (const f of [-1, 1]) beams.push(part(R, 0, .1 + s * R.sh, f * (R.deep / 2 - .02), R.len, .12, .07)); }
      }
      many = data.loads.length > 1500;
      data.loads.forEach(([id, bay, shelf, units, low], n) => { const R = racks.get(id); if (!R) return; loads.set(id + '/' + bay + '/' + shelf, units); (data.show ? tinted[heat.get(id + '/' + bay + '/' + shelf) || 0] : low ? lows : boxes[n % 3]).push(...boxesFor(R, bay, shelf, units, many)); });
      many4(mats.paint, paint, world, false); many4(mats.line, lines, world, false); zones.forEach((list, i) => many4(mats.zones[i], list, world, false));
      many4(mats.post, posts); many4(mats.beam, beams); many4(mats.deck, decks); boxes.forEach((list, i) => many4(mats.box[i], list)); many4(mats.low, lows); tinted.forEach((list, i) => many4(mats.heat[i], list));
      if (data.show === 'empty') {   // the spots with room, as clear green blocks
        const free = []; for (const R of racks.values()) if (R.a.kind === 'rack') for (let bay = 1; bay <= R.a.bays; bay++) for (let s = 1; s <= R.a.shelves; s++) if (!loads.has(R.a.id + '/' + bay + '/' + s)) free.push(part(R, -R.len / 2 + (bay - .5) * R.len / R.a.bays, (s - .5) * R.sh + .06, 0, R.len / R.a.bays * .86, R.sh * .72, R.deep * .84));
        many4(mats.free, free, world, false);
      }
    }
    fresh = true; reach = Math.hypot(x1 - x0, z1 - z0, y1);
    const c = new T.Vector3((x0 + x1) / 2, 0, (z0 + z1) / 2), s = reach * .55; data.box = [x0, 0, z0, x1, y1, z1];
    light.target.position.copy(c); light.position.set(c.x + s * .6, s * 1.1, c.z + s * .5); light.shadow.mapSize.set(2048, 2048);
    Object.assign(light.shadow.camera, { left: -s, right: s, top: s, bottom: -s, near: .1, far: s * 3 }); light.shadow.camera.updateProjectionMatrix(); light.shadow.normalBias = Math.max(.04, reach / 1500);
    if (light.shadow.map) { light.shadow.map.dispose(); light.shadow.map = null; } r.shadowMap.needsUpdate = true;
    home(); if (same) Object.assign(goal, same); Object.assign(view, goal); wake();
  }

  // The part of the canvas the panels leave free, in pixels
  const free = () => { const f = on.free ? on.free() : [0, 0]; return { left: f[0], right: f[1], w: Math.max(120, W - f[0] - f[1]) }; };
  // Fits a box, given as its corners, into the free part
  function fit(box, az, el, margin) {
    const f = free(), rx = Math.cos(az), rz = -Math.sin(az), se = Math.sin(el), ce = Math.cos(el); let a0 = 1e9, a1 = -1e9, b0 = 1e9, b1 = -1e9;
    const mid = [(box[0] + box[3]) / 2, (box[1] + box[4]) / 2, (box[2] + box[5]) / 2];
    for (let i = 0; i < 8; i++) { const x = box[i & 1 ? 3 : 0] - mid[0], y = box[i & 2 ? 4 : 1] - mid[1], z = box[i & 4 ? 5 : 2] - mid[2], a = x * rx + z * rz, b = y * ce - (x * Math.sin(az) + z * Math.cos(az)) * se; a0 = Math.min(a0, a); a1 = Math.max(a1, a); b0 = Math.min(b0, b); b1 = Math.max(b1, b); }
    return { x: mid[0], y: mid[1], z: mid[2], az, el, hh: Math.max((b1 - b0) / 2, (a1 - a0) / 2 * H / f.w) * margin };
  }
  const tilt = () => top ? [0, 1.5607] : [Math.PI / 4, .62];
  function home() { Object.assign(goal, fit(data.box, ...tilt(), 1.12)); wake(); }
  function near(R) { const h = R.a.kind === 'rack' ? R.tall : 1.4; return [R.x - R.w / 2, 0, R.z - R.d / 2, R.x + R.w / 2, h, R.z + R.d / 2]; }
  function toRack(R) {
    // Shortest way round to its front
    let az = top ? 0 : R.a.kind === 'rack' ? R.turn + (Math.cos(R.turn) < -.5 ? .42 : -.42) + .84 * (R.turn === 0 ? 1 : 0) : Math.PI / 4;
    az = goal.az + Math.atan2(Math.sin(az - goal.az), Math.cos(az - goal.az));
    const to = fit(near(R), az, top ? 1.5607 : .42, 1.3); to.hh = Math.max(to.hh, 2.6); Object.assign(goal, to);
  }

  // The next stretch of a walk and the shelf at its end, seen from the shelf's front
  function toRoute() {
    const R = racks.get(route.goal && route.goal[0]), all = inMetres([route.me, ...route.next]), box = [1e9, 0, 1e9, -1e9, 1.9, -1e9]; if (R) { const n = near(R); all.push(at(R, -R.len / 2 + (route.goal[1] - .5) * R.len / R.a.bays, 0, 0).filter((_, i) => i !== 1)); box[4] = Math.max(1.9, Math.min(n[4], route.goal[2] * R.sh + .5)); }
    for (const [x, z] of all) { box[0] = Math.min(box[0], x - 1); box[2] = Math.min(box[2], z - 1); box[3] = Math.max(box[3], x + 1); box[5] = Math.max(box[5], z + 1); }
    let az = top ? 0 : R && R.a.kind === 'rack' ? R.turn + .5 : Math.PI / 4; az = goal.az + Math.atan2(Math.sin(az - goal.az), Math.cos(az - goal.az)); const to = fit(box, az, top ? 1.5607 : .82, 1.45); to.hh = Math.max(to.hh, 4.5); Object.assign(goal, to);
  }

  function show(state) {
    route = state.route || null; stride = null; walker.visible = !!route; if (route) { toRoute(); const path = route.walked && !slow ? inMetres(route.walked) : []; let far = 0; for (let i = 1; i < path.length; i++) far += Math.hypot(path[i][0] - path[i - 1][0], path[i][1] - path[i - 1][1]); if (far > .5) stride = { path, far, gone: 0, speed: far / Math.min(2, .6 + far / 14) }; }
    const before = open; open = state.area && racks.has(state.area) ? state.area : null; spot = open && state.spot || null; lit = state.lit || [];
    clear(extra); const list = [], glow = [], R = open && racks.get(open);
    const light1 = (id, bay, shelf, picked) => { const K = racks.get(id); if (!K || K.a.kind === 'zone') return; const units = loads.get(id + '/' + bay + '/' + shelf) || 0;
      if (units) for (const b of boxesFor(K, bay, shelf, units, many)) { b[3] *= 1.03; b[4] *= 1.03; b[5] *= 1.03; if (picked && K.a.kind === 'rack') { b[0] += Math.sin(K.turn) * K.deep * .3; b[2] += Math.cos(K.turn) * K.deep * .3; } list.push(b); }
      if (picked || !units) glow.push(K.a.kind === 'open' ? [K.x, .05, K.z, K.w, .05, K.d] : part(K, -K.len / 2 + (bay - .5) * K.len / K.a.bays, (shelf - .5) * K.sh + .06, 0, K.len / K.a.bays - .1, K.sh - .12, K.deep)); };
    const key = spot && open + '/' + spot[0] + '/' + spot[1];
    lit.forEach(([id, bay, shelf, picked]) => { if (id + '/' + bay + '/' + shelf !== key) light1(id, bay, shelf, picked); }); if (spot) light1(open, spot[0], spot[1], true);
    // An orange frame on the floor round the open one
    if (R) { const t = .14, o = .25, w = R.w + 2 * o, d = R.d + 2 * o; many4(mats.line, [[R.x, .03, R.z - d / 2, w, .05, t], [R.x, .03, R.z + d / 2, w, .05, t], [R.x - w / 2, .03, R.z, t, .05, d], [R.x + w / 2, .03, R.z, t, .05, d]], extra, false); }
    many4(mats.lit, list, extra, false); many4(mats.glow, glow, extra, false);
    if (route) drawRoute(); else if (R && open !== before) toRack(R); else if (!R && before) home();
    behind.constant = 1e6; const full = [...racks.values()].filter(K => K.a.kind === 'rack').length > 12;
    if (R && R.a.kind === 'rack' && !top) { if (full) { behind.normal.set(Math.sin(R.turn), 0, Math.cos(R.turn)); behind.constant = R.deep * .6 - R.x * Math.sin(R.turn) - R.z * Math.cos(R.turn); } cut.normal.set(-Math.sin(R.turn), 0, -Math.cos(R.turn)); cutGoal = R.x * Math.sin(R.turn) + R.z * Math.cos(R.turn) + R.deep * .85; if (before !== open || cut.constant > 1e5) cut.constant = slow ? cutGoal : cutGoal + Math.min(20, reach * .3); } else { cutGoal = 1e6; cut.constant = 1e6; }
    fresh = true; r.shadowMap.needsUpdate = true; wake();
  }

  // What is under the pointer: the nearest box the line of sight goes through
  const from = new T.Vector3(), dir = new T.Vector3();
  function under(e) {
    const b = canvas.getBoundingClientRect(), nx = (e.clientX - b.left) / b.width * 2 - 1, ny = 1 - (e.clientY - b.top) / b.height * 2;
    from.set(nx, ny, -1).unproject(cam); dir.set(nx, ny, 1).unproject(cam).sub(from).normalize();
    let best = null, bestT = 1e9; const O = [from.x, from.y, from.z], D = [dir.x, dir.y, dir.z];
    const list = data.building === null ? things : [...racks.values()].filter(R => (cut.distanceToPoint(v.set(R.x, 0, R.z)) > 0 && behind.distanceToPoint(v) > 0) || R.a.kind !== 'rack' || R.a.id === open);
    for (const R of list) {
      const lo = [R.x - R.w / 2, 0, R.z - R.d / 2], hi = [R.x + R.w / 2, R.tall, R.z + R.d / 2]; let t0 = -1e9, t1 = 1e9;
      for (let i = 0; i < 3; i++) { const inv = 1 / (D[i] || 1e-9); let a = (lo[i] - O[i]) * inv, c = (hi[i] - O[i]) * inv; if (a > c) [a, c] = [c, a]; t0 = Math.max(t0, a); t1 = Math.min(t1, c); }
      if (t0 > t1) continue; const depth = t0 + (R.a && R.a.kind === 'zone' ? 1000 : 0); if (depth < bestT) { bestT = depth; best = { R, x: O[0] + D[0] * t0, y: O[1] + D[1] * t0, z: O[2] + D[2] * t0 }; }
    }
    return best;
  }
  function click(e) {
    const hit = under(e); if (!hit) return on.onNothing(); if (hit.R.building) return on.onBuilding(hit.R.building.id);
    const R = hit.R, a = R.a; if (a.kind !== 'rack' || a.id !== open) return on.onArea(a.id);
    const lx = (hit.x - R.x) * Math.cos(R.turn) - (hit.z - R.z) * Math.sin(R.turn), clampTo = (n, most) => Math.max(1, Math.min(most, n));
    on.onSpot(a.id, clampTo(Math.floor((lx + R.len / 2) / R.len * a.bays) + 1, a.bays), clampTo(Math.floor(hit.y / R.sh) + 1, a.shelves));
  }

  // Drag to move, wheel or pinch to zoom, right drag or two fingers to turn
  const fingers = new Map(); let press = null;
  const limit = () => { goal.hh = Math.max(1.2, Math.min(reach * 1.2, goal.hh)); const b = data.box; goal.x = Math.max(b[0], Math.min(b[3], goal.x)); goal.z = Math.max(b[2], Math.min(b[5], goal.z)); };
  function pan(dx, dy) { const k = 2 * goal.hh / H, sx = -dx * k, sy = -dy * k / Math.max(.3, Math.sin(goal.el)); goal.x += sx * Math.cos(goal.az) + sy * Math.sin(goal.az); goal.z += -sx * Math.sin(goal.az) + sy * Math.cos(goal.az); limit(); wake(); }
  function zoom(by, px, py) { const f = free(), had = goal.hh; goal.hh *= by; limit(); if (px !== undefined) { const k = 1 - had / goal.hh; pan((px - (f.left + f.w / 2)) * k, (py - H / 2) * k); } wake(); }
  function turn(by) { if (!top) { goal.az += by; wake(); } }
  canvas.addEventListener('contextmenu', e => e.preventDefault());
  canvas.addEventListener('pointerdown', e => { canvas.setPointerCapture(e.pointerId); fingers.set(e.pointerId, [e.clientX, e.clientY]); press = { x: e.clientX, y: e.clientY, moved: fingers.size > 1 || e.button !== 0, turning: e.button === 2 || e.shiftKey }; });
  canvas.addEventListener('pointermove', e => {
    const was = fingers.get(e.pointerId); if (!was) { if (e.pointerType === 'mouse' && data) canvas.style.cursor = under(e) ? 'pointer' : 'grab'; return; }
    const dx = e.clientX - was[0], dy = e.clientY - was[1]; if (!press.moved && Math.hypot(e.clientX - press.x, e.clientY - press.y) < 5) return; press.moved = true; canvas.style.cursor = 'grabbing';
    if (fingers.size === 2) { const o = [...fingers].find(([id]) => id !== e.pointerId)[1], a = [was[0] - o[0], was[1] - o[1]], b = [e.clientX - o[0], e.clientY - o[1]], rect = canvas.getBoundingClientRect(); zoom(Math.hypot(...a) / Math.max(1, Math.hypot(...b)), (e.clientX + o[0]) / 2 - rect.left, (e.clientY + o[1]) / 2 - rect.top); let t = Math.atan2(b[1], b[0]) - Math.atan2(a[1], a[0]); t = Math.atan2(Math.sin(t), Math.cos(t)); turn(t); pan(dx / 2, dy / 2); }
    else if (press.turning) turn(-dx * .006); else pan(dx, dy);
    fingers.set(e.pointerId, [e.clientX, e.clientY]); if (!slow) Object.assign(view, goal);
  });
  const lift = e => { const had = fingers.delete(e.pointerId); canvas.style.cursor = 'grab'; if (had && e.type === 'pointerup' && press && !press.moved && data) click(e); };
  canvas.addEventListener('pointerup', lift); canvas.addEventListener('pointercancel', lift);
  canvas.addEventListener('wheel', e => { e.preventDefault(); const b = canvas.getBoundingClientRect(); zoom(Math.exp(Math.max(-60, Math.min(60, e.deltaY)) * .004), e.clientX - b.left, e.clientY - b.top); }, { passive: false });

  // Names on top: as many as fit without covering each other
  function names() {
    const k = labels.width / W; ink.setTransform(k, 0, 0, k, 0, 0); ink.clearRect(0, 0, W, H); ink.textBaseline = 'middle'; ink.textAlign = 'center';
    const taken = [], litIds = new Set(lit.map(l => l[0])), put = (text, x, y, z, kind) => {
      v.set(x, y, z).project(cam); const px = (v.x + 1) / 2 * W, py = (1 - v.y) / 2 * H; if (px < -60 || px > W + 60 || py < 0 || py > H) return;
      const big = kind !== 'plain', fs = big ? 16 : 15; ink.font = (kind === 'zone' ? '500 ' : '600 ') + fs + 'px "Instrument Sans", system-ui, sans-serif'; const w = ink.measureText(text).width + 16, h = fs + 11, box = [px - w / 2, py - h / 2, px + w / 2, py + h / 2];
      if (taken.some(o => box[0] < o[2] && box[2] > o[0] && box[1] < o[3] && box[3] > o[1])) return; taken.push(box);
      if (kind !== 'zone') { ink.fillStyle = kind === 'lit' ? '#FF7A2F' : '#17191C'; ink.beginPath(); ink.roundRect(box[0], box[1], w, h, 7); ink.fill(); }
      ink.fillStyle = kind === 'zone' ? '#454B52' : kind === 'lit' ? '#17191C' : '#fff'; ink.fillText(text, px, py + 1);
    };
    if (data.building === null) { [...things].sort((a, b) => (b.building.lit || 0) - (a.building.lit || 0)).forEach(o => put(o.building.name, o.x, o.tall + view.hh * .06, o.z, o.building.lit ? 'lit' : 'name')); return; }
    if (route) route.stops.forEach(([x, z, text], i) => put(text, x / 100, .2 + view.hh * .05, z / 100, i ? 'name' : 'lit'));
    const all = [...racks.values()], word = R => R.a.kind === 'rack' ? R.a.code : R.a.name;
    if (spot && open) { const R = racks.get(open), rack = R.a.kind === 'rack', p = rack ? at(R, -R.len / 2 + (spot[0] - .5) * R.len / R.a.bays, spot[1] * R.sh + .1, R.deep * .7) : [R.x, 1.2, R.z]; put(rack ? R.a.code + '-' + spot[0] + '-' + spot[1] : R.a.name, p[0], p[1] + view.hh * .05, p[2], 'name'); }
    if (open && !top && racks.get(open).a.kind === 'rack') return;
    if (!route) for (const R of all.filter(R => litIds.has(R.a.id))) put(word(R), R.x, R.tall + view.hh * .05, R.z, 'lit');
    for (const R of all) if (R.a.kind !== 'zone' && (route || !litIds.has(R.a.id))) put(word(R), R.x, R.tall + (top ? 0 : view.hh * .05), R.z, 'plain');
    for (const R of all) if (R.a.kind === 'zone') { ink.textAlign = 'center'; put(R.a.name, R.x, .05, R.z + R.d / 2 - Math.min(R.d / 2, view.hh * .06), 'zone'); }
  }

  function resize() { W = canvas.clientWidth || 1; H = canvas.clientHeight || 1; r.setSize(W, H, false); const k = Math.min(devicePixelRatio, 2); labels.width = W * k; labels.height = H * k; if (data) { if (route) { toRoute(); } else if (open) toRack(racks.get(open)); else home(); Object.assign(view, goal); } wake(); }
  new ResizeObserver(resize).observe(canvas); let running = false;
  function wake() { dirty = true; if (!running) { running = true; requestAnimationFrame(frame); } }
  let last = 0;
  function frame(now) {
    if (!data) { running = false; return; } const dt = Math.min(.1, (now - last) / 1000 || .016); last = now; const step = slow ? 1 : 1 - Math.exp(-dt * 6.5); let moving = false;
    for (const k in goal) { const gap = goal[k] - view[k], small = k === 'az' || k === 'el' ? .0008 : view.hh * .0006; if (Math.abs(gap) > small) { view[k] += gap * step; moving = true; } else view[k] = goal[k]; }
    if (cut.constant !== cutGoal && cutGoal < 1e5) { cut.constant = Math.abs(cut.constant - cutGoal) < .02 ? cutGoal : cut.constant + (cutGoal - cut.constant) * step; r.shadowMap.needsUpdate = cut.constant === cutGoal || !many; moving = true; }
    if (stride) {   // walking to where the next stretch starts
      stride.gone += stride.speed * dt; let left = Math.min(stride.gone, stride.far), i = 1; const P = stride.path;
      while (i < P.length - 1 && left > Math.hypot(P[i][0] - P[i - 1][0], P[i][1] - P[i - 1][1])) { left -= Math.hypot(P[i][0] - P[i - 1][0], P[i][1] - P[i - 1][1]); i++; }
      const k = left / (Math.hypot(P[i][0] - P[i - 1][0], P[i][1] - P[i - 1][1]) || 1); walker.position.set(P[i - 1][0] + (P[i][0] - P[i - 1][0]) * k, Math.abs(Math.sin(stride.gone * 4)) * .06, P[i - 1][1] + (P[i][1] - P[i - 1][1]) * k);
      if (stride.gone >= stride.far) { stride = null; walker.position.set(route.me[0] / 100, 0, route.me[1] / 100); } r.shadowMap.needsUpdate = !many || !stride; moving = true;
    }
    if (moving || dirty) {
      dirty = false; const f = free(), dist = reach + view.hh * 2 + 10, hw = view.hh * W / H, off = (f.left - f.right) / W * hw, ce = Math.cos(view.el);
      cam.position.set(view.x + Math.sin(view.az) * ce * dist, view.y + Math.sin(view.el) * dist, view.z + Math.cos(view.az) * ce * dist); cam.lookAt(view.x, view.y, view.z);
      cam.left = -hw - off; cam.right = hw - off; cam.top = view.hh; cam.bottom = -view.hh; cam.near = .1; cam.far = dist * 2 + reach; cam.updateProjectionMatrix(); cam.updateMatrixWorld();
      r.render(scene, cam); names(); fresh = false;
    }
    if (moving || dirty) requestAnimationFrame(frame); else running = false;
  }
  document.fonts && document.fonts.ready.then(wake); resize();
  return { load, show, home: () => home(), next: () => { if (route) { toRoute(); wake(); } }, turn, zoom: by => zoom(by), from3d(flat) { top = flat; if (route) { toRoute(); wake(); } else if (open) { const o = open; toRack(racks.get(o)); show({ area: o, spot, lit }); } else home(); }, resize, get busy() { return running; }, info: () => r.info.render, where(id) { const R = racks.get(id) || things.find(t => t.building && t.building.id === id); v.set(R.x, R.tall / 2, R.z).project(cam); return [(v.x + 1) / 2 * W, (1 - v.y) / 2 * H]; } };
}
