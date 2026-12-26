// Sample data shared by every page. Changes last until the browser tab is closed.
const START = {
  // x and z: the rack's left end and its middle on the floor, in metres from the back left corner
  racks: { A: { bays: 4, shelves: 3, x: 1, z: 10.5 }, B: { bays: 3, shelves: 3, x: 1, z: 6.7 }, C: { bays: 3, shelves: 5, x: 1, z: 2.6 } },
  sent: [{ to: 'Branch Office - New York', what: '5 laptops and 10 mice', when: '3 days ago', value: 6999.85 }],
  items: [
    ['SKU007', 'Desk Lamp LED', 'Furniture', 44.99, 60, 10, { 'B-2-3': 60 }], ['SKU009', 'Keyboard Mechanical', 'Electronics', 129.99, 40, 10, { 'A-4-2': 40 }],
    ['SKU001', 'Laptop Dell XPS 15', 'Electronics', 1299.99, 25, 5, { 'A-1-1': 25 }], ['SKU006', 'Monitor 27" 4K', 'Electronics', 399.99, 8, 5, { 'A-2-1': 8 }],
    ['SKU002', 'Office Chair Ergonomic', 'Furniture', 349.99, 50, 10, { 'B-1-1': 30, DOCK: 20 }], ['SKU010', 'Office Supplies Kit', 'Supplies', 29.99, 200, 50, { 'C-2-1': 120, 'C-2-2': 50 }],
    ['SKU004', 'Standing Desk 60"', 'Furniture', 599.99, 15, 3, { 'B-2-1': 15 }], ['SKU005', 'USB-C Hub 7-in-1', 'Electronics', 79.99, 75, 15, { 'A-3-2': 75 }],
    ['SKU008', 'Webcam 1080p', 'Electronics', 89.99, 3, 5, { 'A-3-3': 3 }], ['SKU003', 'Wireless Mouse Logitech', 'Electronics', 49.99, 100, 20, { 'A-1-2': 60, 'C-1-4': 40 }],
  ].map(([sku, name, cat, price, stock, warn, spots]) => ({ sku, name, cat, price, stock, warn, spots })),
  delivery: [['SKU011', 'Printer Laser Color', 'Electronics', 449.99, 10, 2], ['SKU012', 'Paper Ream A4', 'Supplies', 9.99, 200, 50], ['SKU013', 'Toner Cartridge Set', 'Supplies', 189.99, 20, 5]]
    .map(([sku, name, cat, cost, due, warn]) => ({ sku, name, cat, cost, due, warn })),
  received: false,
  log: [['Received', '20 Wireless Mouse Logitech, 15 Desk Lamp LED', 2], ['Sent out', '5 laptops and 10 mice to Branch Office, New York', 3]],
};
let db; try { db = JSON.parse(sessionStorage.getItem('calm2')) || null; } catch (e) {} db = db || structuredClone(START);
const RACKS = db.racks, BAY = 1.95, FLOOR = { w: 16.4, d: 13.2 };
const save = () => { try { sessionStorage.setItem('calm2', JSON.stringify(db)); } catch (e) {} };
const calm = matchMedia('(prefers-reduced-motion: reduce)').matches;
const esc = s => String(s).replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
const money = n => '$' + n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const placed = i => Object.values(i.spots).reduce((a, b) => a + b, 0);
const waiting = i => i.stock - placed(i);
const level = i => i.stock <= i.warn ? 'low' : i.stock <= i.warn + 10 ? 'near' : '';
const LEVEL = { low: 'Low', near: 'Getting low' };
const inSpot = code => db.items.filter(i => i.spots[code]);
const say = code => { if (code === 'DOCK') return 'Loading dock'; const [r, b, s] = code.split('-'); return `Rack ${r}, bay ${b}, shelf ${s}${+s === RACKS[r].shelves ? ' (top)' : ''}`; };
const find = q => { q = q.trim().toLowerCase(); return q ? db.items.filter(i => (i.name + ' ' + i.sku + ' ' + Object.keys(i.spots).join(' ')).toLowerCase().includes(q)) : []; };
// The message at the bottom. It is on the page from the start, so screen readers announce it when it fills.
const note = document.createElement('div'); note.className = 'toast'; note.innerHTML = '<span role="status"></span><button type="button" hidden>Undo</button>'; document.body.append(note);
const [noteText, noteUndo] = note.children; let noteTimer;
const hide = wait => { clearTimeout(noteTimer); noteTimer = setTimeout(() => { note.classList.remove('on'); noteUndo.hidden = true; }, wait); };
function toast(text, canUndo) { noteText.textContent = ''; noteUndo.hidden = !canUndo; note.classList.add('on'); setTimeout(() => { noteText.textContent = text; }, 60); hide(canUndo ? 12000 : 4000); }
for (const e of ['pointerenter', 'focusin']) note.addEventListener(e, () => clearTimeout(noteTimer)); for (const e of ['pointerleave', 'focusout']) note.addEventListener(e, () => hide(6000));

const units = n => n === 1 ? '1 unit' : `${n} units`;

// Every stock change goes through here, so every one can be undone. go: the page to open afterwards.
function change(text, act, go) { const { last, log, ...was } = db; const copy = JSON.stringify(was); act(); db.last = { text, was: copy, show: !!go }; save(); if (go) location.href = go; else toast(text, true); }
function undo() { if (!db.last) return; const { text, was } = db.last, log = db.log; log.unshift(['Undone', text.replace(/\.$/, '')]); db = { ...JSON.parse(was), log, undone: true }; save(); location.reload(); }   // the history keeps both the change and the undo
noteUndo.onclick = undo;
if (db.last && db.last.show) { db.last.show = false; save(); setTimeout(() => toast(db.last.text, true), 300); } else if (db.undone) { delete db.undone; save(); setTimeout(() => toast('Undone. Your stock is back to how it was.'), 300); }
// Takes stock out the way the app does: from what is not put away first, then the smallest spots
function setStock(item, next) { item.stock = next; let over = placed(item) - next; for (const [c, n] of Object.entries(item.spots).sort((a, b) => a[1] - b[1])) { if (over <= 0) break; const cut = Math.min(over, n); item.spots[c] -= cut; over -= cut; if (!item.spots[c]) delete item.spots[c]; } }
const tone = name => getComputedStyle(document.documentElement).getPropertyValue('--' + name).trim();
const at = document.body.dataset.page;
if (at) {
  const links = [['dashboard', '<span class="wide">Dashboard</span><span class="slim">Home</span>', 'M3 11l9-7 9 7v9H3zM9 20v-6h6v6'], ['inventory', 'Inventory', 'M3 8l9-4 9 4v9l-9 4-9-4zM3 8l9 4 9-4M12 12v9'], ['map', 'Map', 'M4 3v18M20 3v18M4 9h16M4 16h16M8 9V5h4v4M12 16v-4h4v4'], ['orders', 'Orders', 'M2 6h12v11H2zM14 10h4l4 4v3h-8M7 20a2 2 0 100-4 2 2 0 000 4M18 20a2 2 0 100-4 2 2 0 000 4'], ['reports', 'Reports', 'M4 20V10M10 20V4M16 20v-7M21 20H3']];
  const side = document.createElement('header'); side.className = 'side';
  side.innerHTML = `<a class="brand" href="index.html">Investorage</a><nav aria-label="Main">${links.map(([k, t, d]) => `<a href="${k}.html"${k === at ? ' aria-current="page"' : ''}><svg class="i" viewBox="0 0 24 24" aria-hidden="true"><path d="${d}"/></svg>${t}</a>`).join('')}</nav><div class="who"><a href="help.html">Help</a><br>Demo User<br><a href="index.html">Sign out</a></div>`;
  document.body.prepend(side); document.querySelector('main').id = 'main'; document.querySelector('main').tabIndex = -1; side.insertAdjacentHTML('beforebegin', '<a class="skip" href="#main">Skip to the page</a>');
}

// Preview only: the look switcher. look.js in the head has already applied the saved one.
const looks = document.createElement('div'); looks.className = 'looks'; looks.setAttribute('role', 'group'); looks.setAttribute('aria-label', 'Choose a look');
const now = document.documentElement.dataset, key = (k, v, more = '') => `<button type="button" data-k="${k}" data-v="${v}" aria-pressed="${(now[k] || 'F') == v}" ${more}>${v}</button>`;
looks.innerHTML = '<span>Look</span>' + [1, 2, 3].map(n => key('look', n)).join('') + '<i></i><span>Colour</span>' + Object.entries({ A: '#C4EE4C', B: '#FF9DB2', C: '#FFD62E', D: '#8CD6FF', E: '#A78BFF', F: '#FFFFFF' }).map(([v, c]) => key('color', v, `class="sw" style="--b:${c}" aria-label="Colour ${v}"`)).join('');
looks.addEventListener('click', e => { const b = e.target.closest('button'); if (!b) return; const u = new URL(location.href); u.searchParams.delete('look'); u.searchParams.delete('color'); try { localStorage.setItem(b.dataset.k, b.dataset.v); } catch (x) {} u.searchParams.set(b.dataset.k, b.dataset.v); location.replace(u); }); if (document.documentElement.dataset.choose) document.body.append(looks);
function miniRack(r) { const R = RACKS[r]; let c = ''; for (let s = R.shelves; s; s--) for (let b = 1; b <= R.bays; b++) { const its = inSpot(`${r}-${b}-${s}`), n = its.reduce((a, i) => a + i.spots[`${r}-${b}-${s}`], 0); c += `<i class="${its.some(i => level(i) === 'low') ? 'low' : ''}" style="--full:${n ? Math.min(100, 40 + n * .7) : 0}%"></i>`; } return `<span class="minirack" style="grid-template-columns:repeat(${R.bays},1fr)" aria-hidden="true">${c}</span>`; }
