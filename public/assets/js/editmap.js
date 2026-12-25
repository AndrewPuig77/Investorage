// Drawing the map. All lengths are whole centimetres; the page shows them in feet or metres.
(function () {
  const $ = id => document.getElementById(id), start = JSON.parse($('start').textContent), ground = $('ground'), view = $('view'), MOST = start.most;
  const copy = x => JSON.parse(JSON.stringify(x)), esc = s => String(s).replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  // Feet don't fit in whole centimetres, so 2 cm of overlap is only rounding
  const TOUCH = 2, first = copy(start.buildings);
  let S = { unit: start.unit, buildings: start.buildings }, open = null, picked = -1, tool = 'pick', scale = 1, fitted = 1, saved, model = null, looking = false;
  const past = [], unfolded = new Set(); let lastTag = '';

  const ONE = () => S.unit === 'ft' ? 30.48 : 100, STEP = () => S.unit === 'ft' ? 30.48 : 25, cm = n => Math.round(n * ONE()), show = n => S.unit === 'ft' ? Math.round(n / ONE() * 20) / 20 : n / 100, say = n => show(n) + ' ' + S.unit, snap = n => Math.round(Math.round(n / STEP()) * STEP());
  const here = () => open === null ? null : S.buildings[open], list = () => open === null ? S.buildings : here().areas, now = () => list()[picked];
  const land = () => { const b = here(); if (b) return { w: b.w, d: b.d }; const room = cm(S.unit === 'ft' ? 60 : 20); return { w: Math.max(cm(S.unit === 'ft' ? 200 : 60), ...S.buildings.map(b => b.x + b.w)) + room, d: Math.max(cm(S.unit === 'ft' ? 120 : 40), ...S.buildings.map(b => b.y + b.d)) + room }; };
  const hits = (a, b) => a.x + TOUCH < b.x + b.w && b.x + TOUCH < a.x + a.w && a.y + TOUCH < b.y + b.d && b.y + TOUCH < a.y + a.d;
  // Zones lie on the floor, so racks can stand on them
  const clash = (a, skip) => a.kind === 'zone' ? null : list().find(b => b !== skip && b.kind !== 'zone' && hits(a, b));
  const inside = a => { if (a.x < 0 || a.y < 0) return false; const l = open === null ? { w: MOST.length, d: MOST.length } : land(); return a.x + a.w <= l.w + TOUCH && a.y + a.d <= l.d + TOUCH; };
  const fits = (a, skip) => a.w >= 10 && a.d >= 10 && inside(a) && !clash(a, skip);
  const error = text => { $('error').textContent = text || ''; $('error').hidden = !text; };
  const state = () => JSON.stringify(S), dirty = () => state() !== saved;

  // Undo: keep what it was before each change. Typing in one field is one change.
  function before(tag) { if (tag && tag === lastTag) return; lastTag = tag || ''; past.push(JSON.stringify([S, open, picked])); if (past.length > 60) past.shift(); $('undo').disabled = false; error(); }
  function undo() { if (!past.length) return; [S, open, picked] = JSON.parse(past.pop()); lastTag = ''; $('undo').disabled = !past.length; error(); draw(); panel(); $('said').textContent = 'Undone'; }

  // --- the drawing
  const label = a => open === null ? a.name : a.kind === 'rack' ? a.code : a.name;
  const spoken = a => open === null ? `${a.name}, building, ${say(a.w)} by ${say(a.d)}` : a.kind === 'rack' ? `${a.name}, rack, ${a.bays} bays, ${a.shelves} shelves` : `${a.name}, ${a.kind === 'zone' ? 'zone' : 'open area'}`;
  function place(el, a) { el.style.left = a.x * scale + 'px'; el.style.top = a.y * scale + 'px'; el.style.width = Math.max(4, a.w * scale) + 'px'; el.style.height = Math.max(4, a.d * scale) + 'px'; }
  function paint() {
    const l = land(); ground.style.width = l.w * scale + 'px'; ground.style.height = l.d * scale + 'px';
    const big = (S.unit === 'ft' ? 10 : 5) * ONE() * scale, small = STEP() * scale, lines = (px, c) => `linear-gradient(to right, ${c} 1px, transparent 1px) 0 0 / ${px}px ${px}px, linear-gradient(to bottom, ${c} 1px, transparent 1px) 0 0 / ${px}px ${px}px`;
    ground.style.background = [small >= 9 ? lines(small, '#EFF1F2') : '', big >= 9 ? lines(big, '#D5DADD') : ''].filter(Boolean).reverse().join(', ') || ''; ground.style.backgroundColor = '#fff';
    list().forEach((a, i) => { const el = ground.children[i]; if (el) { place(el, a); el.classList.toggle('tall', a.d > a.w * 1.4 && a.w * scale < 90); el.firstChild.hidden = Math.max(a.w, a.d) * scale < 22 || Math.min(a.w, a.d) * scale < 16; } });
  }
  function draw() {
    if (open !== null && !S.buildings[open]) open = null; if (!list()[picked]) picked = -1;
    ground.classList.toggle('site', open === null);
    ground.replaceChildren(...list().map((a, i) => { const el = document.createElement('button'); el.type = 'button'; el.dataset.i = i; el.innerHTML = `<span>${esc(label(a))}</span><i class="grip"></i>`; dress(el, a, i); return el; }));
    // Zones go underneath
    if (open !== null) list().forEach((a, i) => { ground.children[i].style.zIndex = a.kind === 'zone' ? 0 : 1; });
    $('where').replaceChildren(new Option('The whole site', ''), ...S.buildings.map((b, i) => new Option(b.name, i))); $('where').value = open === null ? '' : open;
    document.querySelectorAll('[data-in]').forEach(b => { b.hidden = open === null; }); document.querySelector('[data-site]').hidden = open !== null;
    paint(); see();
  }
  function dress(el, a, i) { el.className = 'thing ' + (open === null ? 'building' : a.kind + (a.kind === 'rack' ? ' ' + a.facing : '')); el.setAttribute('aria-pressed', i === picked); el.tabIndex = i === picked || (picked < 0 && i === 0) ? 0 : -1; el.setAttribute('aria-label', spoken(a) + '. Arrow keys move it.'); el.firstChild.textContent = label(a); }
  function redress() { list().forEach((a, i) => dress(ground.children[i], a, i)); paint(); see(); }
  function pick(i, focus) { picked = i; lastTag = ''; redress(); panel(); if (focus && i >= 0) ground.children[i].focus({ preventScroll: true }); }
  function reveal(a) { const x = (a.x + a.w / 2) * scale + ground.offsetLeft, y = (a.y + a.d / 2) * scale + ground.offsetTop; if (x < view.scrollLeft || x > view.scrollLeft + view.clientWidth || y < view.scrollTop || y > view.scrollTop + view.clientHeight) view.scrollTo(x - view.clientWidth / 2, y - view.clientHeight / 2); }
  function zoomTo(next, px = view.clientWidth / 2, py = view.clientHeight / 2) { const x = (view.scrollLeft + px - ground.offsetLeft) / scale, y = (view.scrollTop + py - ground.offsetTop) / scale; scale = Math.max(fitted * .5, Math.min(2, next)); paint(); view.scrollTo(x * scale + ground.offsetLeft - px, y * scale + ground.offsetTop - py); }
  function whole() { const l = land(), m = ground.offsetLeft * 2 || 48; fitted = scale = Math.min((view.clientWidth - m) / l.w, (view.clientHeight - m) / l.d); paint(); }
  function goIn(i) { open = i; picked = -1; tool = 'pick'; draw(); if (!looking) whole(); tools(); panel(); }

  // --- adding
  const codes = () => new Set(list().map(a => a.code));
  function freeCode(kind) {
    const used = codes(), from = kind === 'open' ? 'AREA' : kind === 'building' ? 'B' : ''; if (from) for (let n = 1; ; n++) if (!used.has(from + n)) return from + n;
    const L = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ'; for (const a of L) if (!used.has(a)) return a; for (const a of L) for (const b of L) if (!used.has(a + b)) return a + b; for (let n = 1; ; n++) if (!used.has('R' + n)) return 'R' + n;
  }
  const usual = kind => S.unit === 'ft' ? { rack: [32, 3.5], open: [16, 10], zone: [40, 24], building: [100, 60] }[kind].map(cm) : { rack: [10.8, 1.1], open: [5, 3], zone: [12, 8], building: [30, 18] }[kind].map(cm);
  const bayWidth = () => S.unit === 'ft' ? cm(8) : 270;
  function make(kind, r) {
    if (kind === 'building') { const n = S.buildings.length + 1, code = S.buildings.length ? freeCode(kind) : 'MAIN'; return { id: null, name: S.buildings.length ? 'Building ' + n : 'Main warehouse', code, ...r, areas: [] }; }
    const code = kind === 'zone' ? null : freeCode(kind), nth = list().filter(a => a.kind === kind).length + 1;
    return { id: null, name: kind === 'rack' ? 'Rack ' + code : kind === 'open' ? 'Open area ' + nth : 'Zone ' + nth, code, kind, ...r, bays: kind === 'rack' ? Math.min(MOST.bays, Math.max(1, Math.round(Math.max(r.w, r.d) / bayWidth()))) : kind === 'open' ? 1 : 0, shelves: kind === 'rack' ? 3 : kind === 'open' ? 1 : 0, facing: r.d > r.w ? 'E' : 'S', shelfHeight: null };
  }
  function add(kind, r) { if (kind === 'building' && S.buildings.length >= MOST.buildings) return error(`A site can have up to ${MOST.buildings} buildings.`); before(); list().push(make(kind, r)); tool = 'pick'; tools(); picked = list().length - 1; draw(); panel(); ground.children[picked].focus({ preventScroll: true }); reveal(now()); $('said').textContent = now().name + ' added'; }
  function findRoom(kind) {   // the first free place, with some walking space around it
    const [w, d] = usual(kind), l = land(), step = STEP() * 2, gap = kind === 'zone' ? 0 : S.unit === 'ft' ? cm(kind === 'building' ? 20 : 4) : cm(kind === 'building' ? 6 : 1.2);
    for (const space of [gap, 0]) for (let y = space; y + d <= l.d; y += step) for (let x = space; x + w <= l.w; x += step) if (!clash({ x: x - space, y: y - space, w: w + 2 * space, d: d + 2 * space, kind })) return { x: snap(x), y: snap(y), w, d };
    return null;
  }
  function addSomewhere(kind) { const r = findRoom(kind); if (r && fits({ ...r, kind })) add(kind, r); else error('There is no room for another one. Make the building bigger, or something smaller.'); }

  // Moves or resizes if there is room; slides along what is in the way
  function change(a, to, tag) {
    const tries = [to]; if ('x' in to && 'y' in to) tries.push({ x: to.x }, { y: to.y });
    for (const t of tries) { const next = { ...a, ...t }; if (!('w' in t)) { const l = open === null ? { w: MOST.length, d: MOST.length } : land(); next.x = Math.max(0, Math.min(l.w - next.w, next.x)); next.y = Math.max(0, Math.min(l.d - next.d, next.y)); } if (next.x === a.x && next.y === a.y && next.w === a.w && next.d === a.d) continue; if (!fits(next, a) || !holds(a, next)) continue; before(tag); Object.assign(a, next); paint(); see(); return true; }
    return false;
  }
  // A building can't be made smaller than what stands in it
  const holds = (a, next) => open !== null || !a.areas || a.areas.every(x => x.x + x.w <= next.w + TOUCH && x.y + x.d <= next.d + TOUCH);
  function remove() { const a = now(); if (!a) return; before(); list().splice(picked, 1); picked = -1; draw(); panel(); $('said').textContent = a.name + ' removed'; }
  function turnIt() {   // a quarter turn; its front goes round with it
    const a = now(), next = { ...a, w: a.d, d: a.w, facing: { S: 'W', W: 'N', N: 'E', E: 'S' }[a.facing] }; next.x = snap(a.x + a.w / 2 - next.w / 2); next.y = snap(a.y + a.d / 2 - next.d / 2); const l = land(); next.x = Math.max(0, Math.min(l.w - next.w, next.x)); next.y = Math.max(0, Math.min(l.d - next.d, next.y));
    if (!fits(next, a)) return error(`There is no room to turn ${a.name} here. Move it first.`); before(); Object.assign(a, next); redress(); panel('turn');
  }
  function copies(count, gap, way, pairs) {
    const a = now(), [dx, dy] = { right: [1, 0], left: [-1, 0], down: [0, 1], up: [0, -1] }[way], size = dx ? a.w : a.d, toward = { right: 'E', left: 'W', down: 'S', up: 'N' }[way], back = { E: 'W', W: 'E', S: 'N', N: 'S' }; const made = [];
    const alternate = pairs && (a.facing === toward || a.facing === back[toward]), faces = a.facing === toward;
    before(); let from = a;
    for (let i = 1; i <= count; i++) {
      // In pairs, two backs touch, so there is only an aisle on every second step
      const off = i * size + (alternate ? (faces ? Math.ceil(i / 2) : Math.floor(i / 2)) : i) * gap, r = { x: Math.round(a.x + dx * off), y: Math.round(a.y + dy * off), w: a.w, d: a.d, kind: a.kind }; if (!fits(r)) break;
      const b = { ...make(a.kind, r), bays: a.bays, shelves: a.shelves, shelfHeight: a.shelfHeight, facing: alternate && i % 2 ? back[a.facing] : a.facing }; list().push(b); made.push(b);
    }
    if (!made.length) { past.pop(); $('undo').disabled = !past.length; return error('There is no room for a copy that way. Try another direction or a smaller gap.'); }
    draw(); panel(); $('said').textContent = made.length + ' added'; if (made.length < count) error(`Added ${made.length}. The other ${count - made.length} don't fit in ${here().name}.`);
  }

  // --- the panel
  const num = (id, text, value, extra = '') => `<label>${text} <input class="form-control" type="number" inputmode="decimal" step="any" min="0" id="${id}" value="${value}" ${extra}></label>`;
  const sizes = a => `<div class="pair">${num('fw', `Width (${S.unit})`, show(a.w))}${num('fd', `Depth (${S.unit})`, show(a.d))}${num('fx', `From the left (${S.unit})`, show(a.x))}${num('fy', `From the top (${S.unit})`, show(a.y))}</div>`;
  // What most people never touch stays folded, and stays open once opened
  const fold = (key, title, inner) => `<details data-fold="${key}"${unfolded.has(key) ? ' open' : ''}><summary>${title}</summary>${inner}</details>`;
  const nameField = a => `<label>Name <input class="form-control" id="fname" maxlength="60" value="${esc(a.name)}"></label>`;
  const codeField = (a, hint) => (a.kind === 'zone' ? '' : `<label>Short code <input class="form-control" id="fcode" maxlength="10" autocapitalize="characters" value="${esc(a.code)}" aria-describedby="hint"></label><p class="muted" id="hint">${hint}</p>`);
  const hintFor = a => a.kind === 'rack' ? `Spots ${esc(a.code)}-1-1 to ${esc(a.code)}-${a.bays}-${a.shelves}, ${(a.bays * a.shelves).toLocaleString('en-US')} in all. Bay first, then shelf from the floor.` : a.kind === 'open' ? `Its one spot is called ${esc(a.code)}.` : `Goes in front of spot names when you have more than one building, like ${esc(a.code)}-B-2-3.`;
  function panel(focusId) {
    const a = now(), b = here(), P = $('panel'); let h = '';
    if (a && b) {
      const rack = a.kind === 'rack', flat = a.w >= a.d;
      h = `<h2>${esc(a.name)}</h2>${nameField(a)}`;
      if (rack) h += `<div class="pair">${num('fbays', 'Bays wide', a.bays, `max="${MOST.bays}"`)}${num('fshelves', 'Shelves high', a.shelves, `max="${MOST.shelves}"`)}</div>`;
      if (rack) h += `<button type="button" class="btn btn-secondary" id="turn">Turn it</button><p class="muted">The thick line is its front.</p>`;
      if (a.kind !== 'zone') h += fold('more', 'Add more like this', `<div class="pair">${num('cn', 'How many', 1, 'max="500"')}${num('cgap', `Gap (${S.unit})`, rack ? (S.unit === 'ft' ? 10 : 3) : 1)}</div><label>Which way <select class="form-select" id="cway">${[['down', 'Down'], ['up', 'Up'], ['right', 'To the right'], ['left', 'To the left']].map(([v, t]) => `<option value="${v}"${(flat ? 'down' : 'right') === v ? ' selected' : ''}>${t}</option>`).join('')}</select></label>${rack ? '<label class="check"><input type="checkbox" id="cpairs"> Back to back, in pairs</label>' : ''}<button type="button" class="btn" id="copy">Add them</button>`);
      h += fold('exact', 'Exact size and short code', codeField(a, hintFor(a)) + sizes(a) + (rack ? num('fsh', `Shelf height (${S.unit}), if you know it`, a.shelfHeight ? show(a.shelfHeight) : '', `placeholder="${show(start.shelf)}"`) : ''));
      h += `<button type="button" class="link" id="gone">Remove ${esc(a.name)}</button>`;
    } else {
      const c = a || b;
      if (c) h = `<h2>${esc(c.name)}</h2>${nameField(c)}<div class="pair">${num('fw', `Width (${S.unit})`, show(c.w))}${num('fd', `Depth (${S.unit})`, show(c.d))}</div>` + (a ? `<button type="button" class="btn" id="goin">Go inside</button>` : '');
      else h = `<h2>The whole site</h2><p class="muted">${S.buildings.length === 1 ? 'One building' : S.buildings.length + ' buildings'}. Pick one to change it, or go inside to add its racks.</p>`;
      const unit = `<label>Measure in <select class="form-select" id="funit"><option value="ft"${S.unit === 'ft' ? ' selected' : ''}>Feet</option><option value="m"${S.unit === 'm' ? ' selected' : ''}>Metres</option></select></label>`; h += c ? fold('exact', 'Short code and units', codeField(c, hintFor(c)) + unit) : unit;
      if (a && S.buildings.length > 1) h += `<button type="button" class="link" id="gone">Remove ${esc(a.name)}</button>`;
    }
    P.innerHTML = h; if (focusId && $(focusId)) $(focusId).focus();
    $('tip').textContent = tool !== 'pick' ? 'Drag on the floor to draw it, or tap where it should go.' : open === null ? 'Drag a building to where it stands on your plot. Double-click it to go inside.' : 'Drag a box to move it. Drag the floor to look around, and use + and − to zoom.';
  }
  $('panel').addEventListener('toggle', e => { const key = e.target.dataset.fold; if (key) unfolded[e.target.open ? 'add' : 'delete'](key); }, true);
  const target = () => now() || here();
  $('panel').addEventListener('input', e => {
    const a = target(), v = e.target.value; if (!a) return;
    if (e.target.id === 'fname') { before('name' + picked); a.name = v; } else if (e.target.id === 'fcode') { before('code' + picked); const code = v.trim().toUpperCase(); if (a.kind === 'rack' && a.name === 'Rack ' + a.code) { a.name = 'Rack ' + code; $('fname').value = a.name; } a.code = code; $('hint').innerHTML = hintFor(a); } else return;
    $('panel').querySelector('h2').textContent = a.name; redress(); if (!now()) $('where').selectedOptions[0].textContent = a.name;
  });
  $('panel').addEventListener('change', e => {
    const a = target(), id = e.target.id, v = parseFloat(e.target.value), bad = text => { panel(id); error(text); };
    if (id === 'funit') { before(); S.unit = e.target.value; draw(); return panel('funit'); }
    if (!a || !/^f(w|d|x|y|bays|shelves|sh)$/.test(id)) return;
    if (id === 'fsh') { if (e.target.value !== '' && !(v > 0 && cm(v) >= 10 && cm(v) <= 1000)) return bad('That shelf height is too small or too big.'); before(); a.shelfHeight = e.target.value === '' ? null : cm(v); see(); return; }
    if (!(v >= 0)) return bad('Enter a number.');
    if (id === 'fbays' || id === 'fshelves') {
      const key = id.slice(1), most = MOST[key]; if (v < 1 || v > most || v % 1) return bad(`Enter a whole number from 1 to ${most}.`); before();
      if (key === 'bays') { const side = a.facing === 'E' || a.facing === 'W' ? 'd' : 'w', next = { ...a, [side]: Math.round(a[side] / a.bays * v) }; a.bays = v; if (fits(next, a)) a[side] = next[side]; } else a.shelves = v;
      redress(); return panel(id);
    }
    const key = id[1], next = { ...a, [key]: cm(v) }; if (next[key] === a[key]) return;
    if (now()) { if (!inside(next) || next.w < 10 || next.d < 10) return bad(open === null ? 'That size doesn\'t work.' : `That goes outside ${here().name}.`); const other = clash(next, a); if (other) return bad(`That would overlap ${other.name}.`); }
    if (!now() || open === null) { const rooms = a.areas; if (next.w < 100 || next.d < 100 || next.w > MOST.length || next.d > MOST.length) return bad('That size doesn\'t work.'); if (!rooms.every(x => x.x + x.w <= next.w + TOUCH && x.y + x.d <= next.d + TOUCH)) return bad('Something inside would no longer fit. Move it first.'); if (!now() && S.buildings.some(o => o !== a && hits(next, o))) return bad('It would overlap another building. Move it on the site first.'); }
    before(); Object.assign(a, next); if (now()) redress(); else { draw(); whole(); } panel(id);
  });
  $('panel').addEventListener('click', e => { const id = e.target.id; if (id === 'gone') remove(); if (id === 'turn') turnIt(); if (id === 'goin') goIn(picked); if (id === 'copy') { const n = parseInt($('cn').value, 10), gap = parseFloat($('cgap').value); if (!(n >= 1 && n <= 500) || !(gap >= 0)) return error('Enter how many, from 1 to 500, and a gap of 0 or more.'); copies(n, cm(gap), $('cway').value, !!($('cpairs') && $('cpairs').checked)); } });

  // --- tools, pointer and keys
  function tools() { document.querySelectorAll('[data-tool]').forEach(b => b.setAttribute('aria-pressed', b.dataset.tool === tool)); ground.classList.toggle('adding', tool !== 'pick'); }
  $('tools').addEventListener('click', e => { const b = e.target.closest('button'); if (!b) return; if (b.id === 'look') return look(); if (b.dataset.zoom) { const z = +b.dataset.zoom; if (looking) return z ? model.zoom(1 / z) : model.home(); return z ? zoomTo(scale * z) : whole(); }
    // From the keyboard there is nothing to drag, so it goes in the first free place
    if (looking) look(); if (e.detail === 0) return addSomewhere(b.dataset.tool); tool = tool === b.dataset.tool ? 'pick' : b.dataset.tool; tools(); panel(); });
  const point = e => { const r = ground.getBoundingClientRect(); return { x: (e.clientX - r.left) / scale, y: (e.clientY - r.top) / scale }; };
  ground.addEventListener('pointerdown', e => {
    if (e.button) return; const p0 = point(e), el = e.target.closest('.thing'), i = el && tool === 'pick' ? +el.dataset.i : -1, a = i >= 0 ? list()[i] : null, grip = a && e.target.classList.contains('grip'), from = a && { ...a }, sx = view.scrollLeft, sy = view.scrollTop, tag = 'drag' + e.timeStamp; let ghost = null, r = null, moved = false;
    e.preventDefault(); if (a) pick(i, true); ground.setPointerCapture(e.pointerId);
    const move = ev => {
      if (!moved && Math.hypot(ev.clientX - e.clientX, ev.clientY - e.clientY) < 4) return; moved = true; const p = point(ev);
      if (a && grip) { change(a, { w: Math.max(Math.round(STEP()), snap(from.x + from.w + p.x - p0.x) - a.x), d: Math.max(Math.round(STEP()), snap(from.y + from.d + p.y - p0.y) - a.y) }, tag); return; }
      if (a) { change(a, { x: snap(from.x + p.x - p0.x), y: snap(from.y + p.y - p0.y) }, tag); return; }
      if (tool === 'pick') { view.scrollLeft = sx - (ev.clientX - e.clientX); view.scrollTop = sy - (ev.clientY - e.clientY); return; }
      if (!ghost) { ghost = document.createElement('div'); ghost.className = 'ghost'; ghost.innerHTML = '<span></span>'; ground.append(ghost); }
      const l = land(), lim = (n, m) => Math.max(0, Math.min(m, snap(n))), x0 = lim(p0.x, l.w), y0 = lim(p0.y, l.d), x1 = lim(p.x, l.w), y1 = lim(p.y, l.d); r = { x: Math.min(x0, x1), y: Math.min(y0, y1), w: Math.abs(x1 - x0), d: Math.abs(y1 - y0), kind: tool }; place(ghost, r); ghost.firstChild.textContent = `${show(r.w)} × ${say(r.d)}`; ghost.classList.toggle('no', !fits(r));
    };
    const stop = ev => {
      ground.removeEventListener('pointermove', move); ground.removeEventListener('pointerup', stop); ground.removeEventListener('pointercancel', stop); if (ghost) ghost.remove(); if (ev.type !== 'pointerup') return;
      if (a) { if (moved) panel(); return; } if (tool === 'pick') { if (!moved) pick(-1); return; }
      const kind = tool; if (!moved) { const [w, d] = usual(kind), l = open === null ? { w: MOST.length, d: MOST.length } : land(); r = { x: Math.max(0, Math.min(l.w - w, snap(p0.x))), y: Math.max(0, Math.min(l.d - d, snap(p0.y))), w, d, kind }; }
      if (!r || !fits(r)) return error('That doesn\'t fit there. Try an empty part of the floor.'); delete r.kind; add(kind, r);
    };
    ground.addEventListener('pointermove', move); ground.addEventListener('pointerup', stop); ground.addEventListener('pointercancel', stop);
  });
  ground.addEventListener('dblclick', () => { if (open === null && picked >= 0) goIn(picked); });
  ground.addEventListener('focusin', e => { const i = +e.target.dataset.i; if (i >= 0 && i !== picked) pick(i); });
  ground.addEventListener('keydown', e => {
    const a = now(), s = STEP(), by = { ArrowLeft: [-s, 0], ArrowRight: [s, 0], ArrowUp: [0, -s], ArrowDown: [0, s] }[e.key]; if (!a) return;
    if (e.key === 'Delete' || e.key === 'Backspace') { if (open !== null || S.buildings.length > 1) remove(); return e.preventDefault(); } if (e.key === 'Enter' && open === null) { e.preventDefault(); return goIn(picked); } if (!by) return; e.preventDefault();
    change(a, e.shiftKey ? { w: Math.round(a.w + by[0]), d: Math.round(a.d + by[1]) } : { x: Math.round(a.x + by[0]), y: Math.round(a.y + by[1]) }, 'keys' + picked); panel(); reveal(a);
  });
  document.addEventListener('keydown', e => { if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'z' && !/^(INPUT|SELECT)$/.test(document.activeElement.tagName)) { e.preventDefault(); undo(); } if (e.key === 'Escape' && tool !== 'pick') { tool = 'pick'; tools(); panel(); } });
  view.addEventListener('wheel', e => { if (!e.ctrlKey) return; e.preventDefault(); const r = view.getBoundingClientRect(); zoomTo(scale * Math.exp(-e.deltaY * .004), e.clientX - r.left, e.clientY - r.top); }, { passive: false });
  $('where').addEventListener('change', e => goIn(e.target.value === '' ? null : +e.target.value)); $('undo').addEventListener('click', undo);

  // --- the same drawing in 3D
  let seeing = 0;
  function see() { if (!looking) return; clearTimeout(seeing); seeing = setTimeout(() => { const areas = []; S.buildings.forEach((b, n) => { if (open === null || open === n) b.areas.forEach((a, i) => areas.push({ ...a, id: i + 1, b: n, sh: a.shelfHeight })); }); model.load({ building: open, shelf: start.shelf, buildings: S.buildings.map((b, n) => ({ ...b, areas: undefined, id: n })), areas, loads: [] }); }, 40); }
  function look() {
    if (!looking && !model) { $('seen').hidden = false; model = createMap($('scene'), $('names'), { onBuilding: goIn, onArea: id => pick(id - 1), onSpot() {}, onNothing: () => pick(-1) }); if (!model) { $('seen').hidden = true; $('look').hidden = true; return error('This browser can\'t show 3D.'); } }
    looking = !looking; $('look').setAttribute('aria-pressed', looking); $('seen').hidden = !looking; view.hidden = looking; if (looking) see(); else whole();
  }

  // --- saving
  $('save').addEventListener('click', async () => {
    error(); $('save').disabled = true; const had = new Map(first.map(b => [b.id, JSON.stringify(b.areas)])), ids = new Set(), areaIds = new Set();
    const buildings = S.buildings.map(b => { if (b.id !== null) ids.add(b.id); b.areas.forEach(a => a.id !== null && areaIds.add(a.id)); return { ...b, areas: b.id !== null && had.get(b.id) === JSON.stringify(b.areas) ? null : b.areas }; });
    const body = new FormData(); body.append('csrf_token', start.token); body.append('map', JSON.stringify({ unit: S.unit, buildings, deletedBuildings: first.filter(b => !ids.has(b.id)).map(b => b.id), deletedAreas: first.filter(b => ids.has(b.id)).flatMap(b => b.areas).filter(a => !areaIds.has(a.id)).map(a => a.id) }));
    try { const answer = await (await fetch('actions/saveMap.php', { method: 'POST', body })).json(); if (answer.error) throw new Error(answer.error); saved = state(); const b = here(); location.href = 'warehouseMap.php?' + new URLSearchParams(Object.assign(b && b.id ? { building: b.id } : {}, { message: 'Map saved.' })); }
    catch (err) { $('save').disabled = false; error(err instanceof SyntaxError || err instanceof TypeError ? 'The map could not be saved. Check your connection and try again.' : err.message); scrollTo({ top: 0 }); }
  });
  addEventListener('beforeunload', e => { if (dirty()) e.preventDefault(); }); let wideWas = innerWidth; addEventListener('resize', () => { if (innerWidth !== wideWas && !looking) { wideWas = innerWidth; whole(); } });

  // A new map starts with one empty building
  saved = state(); if (!S.buildings.length) { const [w, d] = usual('building'); S.buildings.push(make('building', { x: 0, y: 0, w, d })); }
  const at = S.buildings.findIndex(b => b.id === start.open); goIn(at >= 0 ? at : S.buildings.length === 1 ? 0 : null);
})();
