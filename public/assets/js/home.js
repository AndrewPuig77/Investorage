// The front page: a small sample warehouse to search, a live map, and two things to try. Nothing here is saved.
(function () {
  const $ = id => document.getElementById(id), esc = s => s.replace(/[&<>"]/g, c => `&#${c.charCodeAt(0)};`);
  const racks = { A: { bays: 4, shelves: 3, x: 1, z: 10.5 }, B: { bays: 3, shelves: 3, x: 1, z: 6.7 }, C: { bays: 3, shelves: 5, x: 1, z: 2.6 } };
  // The same items as the demo warehouse (actions/createDemoAccount.php)
  const items = [
    ['Desk Lamp LED', 60, 10, { 'B-2-3': 60 }], ['Keyboard Mechanical', 40, 10, { 'A-4-2': 40 }], ['Laptop Dell XPS 15', 25, 5, { 'A-1-1': 25 }], ['Monitor 27" 4K', 8, 5, { 'A-2-1': 8 }], ['Office Chair Ergonomic', 50, 10, { 'B-1-1': 30, DOCK: 20 }],
    ['Office Supplies Kit', 200, 50, { 'C-2-1': 120, 'C-2-2': 50 }], ['Standing Desk 60"', 15, 3, { 'B-2-1': 15 }], ['USB-C Hub 7-in-1', 75, 15, { 'A-3-2': 75 }], ['Webcam 1080p', 3, 5, { 'A-3-3': 3 }], ['Wireless Mouse Logitech', 100, 20, { 'A-1-2': 60, 'C-1-4': 40 }],
  ].map(([name, stock, warn, spots]) => ({ name, stock, warn, spots }));
  const pill = i => i.stock <= i.warn ? '<span class="pill pill-low">Low</span>' : i.stock <= i.warn + 10 ? '<span class="pill pill-watch">Getting low</span>' : '';
  const say = code => { if (code === 'DOCK') return 'Loading dock'; const [r, b, s] = code.split('-'); return `Rack ${r}, bay ${b}, shelf ${s}${+s === racks[r].shelves ? ' (top)' : ''}`; };

  // Search the sample
  const q = $('q');
  const draw = () => {
    const word = q.value.trim().toLowerCase(), hits = items.filter(i => (i.name + ' ' + Object.keys(i.spots).join(' ')).toLowerCase().includes(word));
    $('rows').innerHTML = hits.slice(0, 5).map(i => `<tr><td><b>${esc(i.name)}</b></td><td><span class="spot">${Object.keys(i.spots)[0]}</span></td><td class="num">${pill(i)}</td><td class="num"><b>${i.stock}</b></td></tr>`).join('') || '<tr><td colspan="4">Nothing in the sample by that name.</td></tr>';
  };
  q.addEventListener('input', draw); draw();

  // The live map
  const asks = $('asks'); let open = null;
  const model = window.THREE ? buildModel($('live'), $('tag'), racks, items, (rack, spot) => ask(items.find(i => spot && i.spots[spot]) || null, spot)) : null;
  function ask(item, code) {
    open = item; code = item ? code || Object.entries(item.spots).sort((a, b) => b[1] - a[1])[0][0] : null;
    asks.querySelectorAll('button').forEach(b => b.setAttribute('aria-pressed', String(!!item && b.dataset.name === item.name)));
    $('where').innerHTML = item ? `${esc(item.name)}: ${item.spots[code]} here<br>${say(code)}` : model ? 'Pick one, or click a box on the map.' : 'Pick one.';
    if (model) model.show(code ? code.split('-')[0] : null, code);
  }
  asks.innerHTML = [['Desk Lamp LED', 'Desk lamp'], ['Webcam 1080p', 'Webcam'], ['Keyboard Mechanical', 'Keyboard'], ['Office Chair Ergonomic', 'Office chair']].map(([n, t]) => `<button type="button" class="ask" data-name="${n}">${t}</button>`).join('');
  asks.addEventListener('click', e => { const b = e.target.closest('button'); if (b) { const i = items.find(x => x.name === b.dataset.name); ask(open === i ? null : i); } }); ask(null);

  // Count a delivery: the forklift lifts when you add it
  const c = $('c'), play = (id, v) => $(id).play && $(id).play(v);
  const count = () => {
    const n = c.value === '' ? NaN : Math.floor(+c.value), d = n - 10, s = $('cState'); $('cAdd').disabled = !(n >= 0);
    s.className = 'pill ' + (d < 0 || !(n >= 0) ? 'pill-low' : d ? 'pill-watch' : 'pill-ok'); s.textContent = !(n >= 0) ? 'Enter a count' : d < 0 ? `${-d} missing` : d ? `${d} extra` : 'All here';
    $('cSay').textContent = 'Only what came is added to your stock.'; return n;
  };
  document.querySelectorAll('[data-c]').forEach(b => b.addEventListener('click', () => { c.value = Math.max(0, (+c.value || 0) + +b.dataset.c); play('fork', 0); count(); }));
  c.addEventListener('input', () => { play('fork', 0); count(); });
  $('cAdd').addEventListener('click', () => { const n = count(); play('fork', 1); $('cSay').textContent = n === 10 ? '10 added. The order is complete.' : n < 10 ? `${n} added, and ${10 - n} written down as missing.` : `${n} added, and ${n - 10} written down as extra.`; });

  // Take one out until the warning shows
  let w = 7, timer;
  const stock = () => { $('w').textContent = w; $('wState').innerHTML = w <= 5 ? '<span class="pill pill-low">Low, time to reorder</span>' : '<span class="pill pill-watch">Getting low</span>'; $('wTake').textContent = w ? 'Take one out' : 'Fill it up again'; };
  $('wTake').addEventListener('click', () => { w = w ? w - 1 : 7; stock(); play('shelf', 1); clearTimeout(timer); timer = setTimeout(() => play('shelf', 0), 700); }); stock();
})();
