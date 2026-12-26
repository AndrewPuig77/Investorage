// The map page: draws the 3D, swaps the panels in place when something is picked, and moves stock.
(function () {
  const $ = id => document.getElementById(id), map = $('map'); if (!map) return;
  const wide = () => innerWidth > 991, read = doc => JSON.parse(doc.getElementById('mapData').textContent);
  let data = read(document), flat = false, asked = 0;
  // The names of the places to go to come from the page, so a click on the map is the same as its link
  const here = () => new URLSearchParams(location.search), link = changes => { const p = new URLSearchParams(); for (const k of ['q', 'item', 'show']) if (here().get(k)) p.set(k, here().get(k)); for (const k in changes) p.set(k, changes[k]); return 'warehouseMap.php?' + p; };

  const with_ = params => { if (here().get('show')) params.show = here().get('show'); return 'warehouseMap.php?' + new URLSearchParams(params); };   // without the search

  const model = createMap($('scene'), $('names'), {
    free: () => wide() ? [$('side').offsetWidth, $('panel').hidden ? 0 : $('panel').offsetWidth + 20] : [0, 0],
    onBuilding: id => go(link({ building: id })),
    onArea: id => go(link({ area: id })),
    onSpot: (id, bay, shelf) => { const cell = document.querySelector('[data-at="' + bay + '/' + shelf + '"]'); if (cell) go(cell.href); else go(link({ area: id, bay: bay })); },
    onNothing: () => { const x = document.querySelector('[data-close]'); if (x) go(x.href); },
  });
  if (!model) { document.body.classList.add('no3d'); $('scene').hidden = $('names').hidden = true; } else { $('plan').hidden = true; $('tools').hidden = false; model.load(data); model.show(data.pick); window.mapModel = model; }

  function after() {   // whenever the panels change
    const cell = document.querySelector('.cell[aria-current], .cell.lit'), box = document.querySelector('.rack-scroll');
    if (box) { box.scrollTop = box.scrollHeight; if (cell) { box.scrollLeft = cell.offsetLeft - box.offsetLeft - (box.clientWidth - cell.offsetWidth) / 2; box.scrollTop = cell.offsetTop - box.offsetTop - (box.clientHeight - cell.offsetHeight) / 2; } }
    const sku = $('putSku'); if (sku) { const sync = () => { const max = sku.selectedOptions[0].dataset.max; $('putAmount').max = max; $('putAmount').value = max; }; sku.addEventListener('change', sync); sync(); }
  }
  after();

  async function go(url, back) {
    if (!model) { location.href = url; return; }
    const mine = ++asked, u = new URL(url, location.href), focus = document.activeElement, at = focus && focus.dataset ? focus.dataset.at : null, moved = !back && focus && focus.closest('#side, #panel');
    let doc; try { const ask = new URL(u); ask.searchParams.set('have', (data.building === null ? 'site' : data.building) + (data.show || '')); const answer = await fetch(ask); if (!answer.ok || answer.redirected) throw 0; doc = new DOMParser().parseFromString(await answer.text(), 'text/html'); if (!doc.getElementById('mapData')) throw 0; } catch (e) { location.href = u; return; }
    if (mine !== asked) return;   // something else was picked meanwhile
    const next = read(doc), inside = $('panel').hidden; for (const id of ['side', 'panel']) $(id).replaceWith(document.adoptNode(doc.getElementById(id))); addScanButtons();
    document.title = doc.title; if (!back) history.pushState(null, '', u);
    if (next.areas) { data = next; model.load(next); } model.show(next.pick); after();
    const title = document.querySelector('#spot h3') || document.querySelector('#panel h2') || document.querySelector('#side h1'); $('said').textContent = title.textContent;
    if (at) { const cell = document.querySelector('[data-at="' + at + '"]'); if (cell) cell.focus({ preventScroll: true }); } else if (moved) { title.tabIndex = -1; title.focus({ preventScroll: true }); }
    if (!wide() && !back && !$('panel').hidden && inside) $('view').scrollIntoView({ block: 'start', behavior: 'smooth' });
  }
  addEventListener('popstate', () => go(location.href, true));
  map.addEventListener('click', e => { const a = e.target.closest('a[data-go]'); if (a && model && !e.ctrlKey && !e.metaKey && !e.shiftKey) { e.preventDefault(); go(a.href); } const b = e.target.closest('.move-btn'); if (b) move(b.dataset); });
  map.addEventListener('change', e => { if (e.target.id === 'jump' && e.target.value) go(with_({ area: e.target.value })); });
  map.addEventListener('submit', e => { if (!model || !e.target.matches('.map-search')) return; e.preventDefault(); const q = $('q').value.trim(); go(with_(q ? { q } : data.building === null ? {} : { building: data.building })); });
  document.addEventListener('keydown', e => { if (e.key === 'Escape' && !$('moveDialog').open) { const x = document.querySelector('[data-close]'); if (x && !/^(INPUT|SELECT)$/.test(document.activeElement.tagName)) go(x.href); } });
  if (model) $('tools').addEventListener('click', e => { const b = e.target.closest('button'); if (!b) return; ({ in: () => model.zoom(.7), out: () => model.zoom(1.43), right: () => model.turn(Math.PI / 4), all: () => model.home(), flat: () => { flat = !flat; b.setAttribute('aria-pressed', flat); model.from3d(flat); $('tools').querySelector('[data-do=right]').disabled = flat; } })[b.dataset.do](); });

  // Moving stock. The list fills in as you type; a scanner just types the whole name.
  const dialog = $('moveDialog'), to = $('moveTo'); let sku = '', later, listed = new Map();
  async function suggest(first) {
    const typed = to.value.trim(); let found = []; try { found = await (await fetch('actions/findSpot.php?' + new URLSearchParams({ q: typed, sku }))).json(); } catch (e) { return; }
    if (typed !== to.value.trim()) return; found = found.filter(s => s.name !== $('moveNote').dataset.from); listed = new Map(found.map(s => [s.name.toUpperCase(), s.what]));
    $('spotList').replaceChildren(...found.map(s => { const o = new Option(s.what, s.name); o.label = s.what; return o; })); if (first && found[0]) { to.value = found[0].name; to.select(); } hint();
  }
  const hint = () => { $('moveHint').textContent = listed.get(to.value.trim().toUpperCase()) || ''; };
  function move(d) {
    sku = $('moveSku').value = d.sku; $('moveFrom').value = d.from; $('moveTitle').textContent = (d.from ? 'Move ' : 'Put away ') + d.name;
    $('moveNote').textContent = d.from ? d.max + ' in ' + d.fromName : d.max + ' waiting'; $('moveNote').dataset.from = d.fromName; $('moveAmount').max = $('moveAmount').value = d.max; $('moveOff').hidden = !d.from; $('moveGo').textContent = d.from ? 'Move' : 'Put away';
    to.value = ''; $('moveHint').textContent = ''; dialog.showModal(); to.focus(); suggest(true);
  }
  to.addEventListener('input', () => { hint(); clearTimeout(later); later = setTimeout(suggest, 150); });
  $('moveCancel').addEventListener('click', () => dialog.close());
  // Enter in the dialog moves the stock; it must never press "Take off the map"
  dialog.addEventListener('keydown', e => { if (e.key === 'Enter' && e.target.tagName === 'INPUT') { e.preventDefault(); const f = dialog.querySelector('form'); f.requestSubmit($('moveGo')); } });
})();
