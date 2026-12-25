// The demo warehouse's items, the sample list, the preview bar and scroll helpers
const ITEMS = [
  ['Desk Lamp LED', 'SKU007', 60, 'B-2-3'], ['Keyboard Mechanical', 'SKU009', 40, 'A-4-2'],
  ['Laptop Dell XPS 15', 'SKU001', 25, 'A-1-1'], ['Monitor 27" 4K', 'SKU006', 8, 'A-2-1', 'Getting low'],
  ['Office Chair Ergonomic', 'SKU002', 50, 'B-1-1'], ['Standing Desk 60"', 'SKU004', 15, 'B-2-1'],
  ['USB-C Hub 7-in-1', 'SKU005', 75, 'A-3-2'], ['Webcam 1080p', 'SKU008', 3, 'A-3-3', 'Low'],
].map(([name, sku, stock, spot, state]) => ({ name, sku, stock, spot, state }));

const PREVIEWS = [
  ['1-aisle.html', 'Walk the aisle'], ['2-unboxing.html', 'Unboxing'], ['3-model.html', 'The model'],
  ['4-conveyor.html', 'Follow the box'], ['5-workbench.html', 'Straight to work'], ['6-drawn-map.html', 'The drawn map'],
];

const clamp01 = v => Math.min(1, Math.max(0, v));
const span = (p, a, b) => clamp01((p - a) / (b - a));           // where p is between a and b, 0 to 1
const ease = t => t * t * (3 - 2 * t);
const mix = (a, b, t) => a + (b - a) * t;
const calm = matchMedia('(prefers-reduced-motion: reduce)').matches;

function storyProgress(el) {
  const r = el.getBoundingClientRect();
  return clamp01(-r.top / (r.height - innerHeight));
}

document.querySelectorAll('.app').forEach(app => {
  app.innerHTML = '<div class="app-top"><h3>Inventory</h3><label>Find an item or a spot<input type="search" autocomplete="off"></label></div>'
    + '<table><thead><tr><th scope="col">Item</th><th scope="col">Spot</th><th scope="col" class="num">In stock</th></tr></thead><tbody></tbody></table>';
  const body = app.querySelector('tbody');
  const input = app.querySelector('input');
  const draw = () => {
    const q = input.value.trim().toLowerCase();
    const rows = ITEMS.filter(i => (i.name + i.sku + i.spot).toLowerCase().includes(q));
    body.innerHTML = rows.map(i => `<tr><td><b>${i.name}</b><small>${i.sku}</small></td><td><span class="spot">${i.spot}</span></td>`
      + `<td class="num"><b>${i.stock}</b>${i.state ? `<span class="low">${i.state}</span>` : ''}</td></tr>`).join('')
      || '<tr><td class="none" colspan="3">Nothing here by that name.</td></tr>';
  };
  input.addEventListener('input', draw);
  draw();
});

const at = PREVIEWS.findIndex(p => location.pathname.endsWith(p[0]));
if (at >= 0) {
  const bar = document.createElement('nav');
  bar.className = 'bar';
  bar.setAttribute('aria-label', 'Previews');
  const next = PREVIEWS[(at + 1) % PREVIEWS.length];
  bar.innerHTML = `<span>${at + 1} of ${PREVIEWS.length}: ${PREVIEWS[at][1]}</span><a href="index.html">All</a><a href="${next[0]}">Next</a>`;
  document.body.append(bar);
}

// Renderer with soft shadows and studio lighting. Returns null when the browser has no 3D.
function makeStage(canvas, opts = {}) {
  let r;
  try { r = new THREE.WebGLRenderer({ canvas, antialias: true, alpha: true }); }
  catch (e) { document.body.classList.add('no3d'); return null; }
  r.setPixelRatio(Math.min(devicePixelRatio, 1.75));
  r.toneMapping = THREE.ACESFilmicToneMapping;
  r.toneMappingExposure = opts.exposure || 1;
  r.shadowMap.enabled = true;
  r.shadowMap.type = THREE.PCFSoftShadowMap;
  const scene = new THREE.Scene();
  scene.environment = new THREE.PMREMGenerator(r).fromScene(new THREE.RoomEnvironment(), .04).texture;
  scene.environmentIntensity = opts.env ?? .6;
  return { r, scene };
}

// A cardboard face: board colour, tape down the middle, a white label
function cardboard(base = '#C79A66', tape = '#E3C79B', label = true) {
  const c = document.createElement('canvas'); c.width = c.height = 256;
  const g = c.getContext('2d');
  g.fillStyle = base; g.fillRect(0, 0, 256, 256);
  g.fillStyle = tape; g.fillRect(108, 0, 40, 256);
  if (label) { g.fillStyle = '#F7F4EC'; g.fillRect(156, 150, 80, 62); g.fillStyle = '#333'; for (let i = 0; i < 12; i++) g.fillRect(164 + i * 5.4, 162, i % 3 ? 2 : 3.4, 26); g.fillRect(164, 196, 50, 5); }
  const t = new THREE.CanvasTexture(c); t.colorSpace = THREE.SRGBColorSpace; t.anisotropy = 4;
  return t;
}
