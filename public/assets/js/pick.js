// Collecting an order: draws the walk, checks scans, and goes to the next stop without a new page
(function () {
  const $ = id => document.getElementById(id), read = doc => JSON.parse(doc.getElementById('pickData').textContent);
  let data = read(document), model = null, drawn = null, last = null, busy = false, flat = false;

  function draw() {
    $('pickMap').hidden = !data; document.body.classList.toggle('no-walk', !data);
    if (!data || !window.createMap) return;
    if (!model) { model = createMap($('scene'), $('names'), { onBuilding() {}, onArea() {}, onSpot() {}, onNothing() {} }); window.mapModel = model; }
    if (!model) { $('pickMap').hidden = true; document.body.classList.add('no-walk'); return; }
    if (data.areas) { model.load(data); drawn = data.building; }
    // Walk on from the last stop, if that is where this one starts
    const end = last && last.length ? last[last.length - 1] : null, on = end && Math.abs(end[0] - data.route.me[0]) + Math.abs(end[1] - data.route.me[1]) < 5;
    model.show({ area: null, spot: null, lit: data.lit, route: Object.assign({ walked: on ? last : null }, data.route) });
    last = data.route.next;
  }
  draw();

  // Codes on the shelf or the item: right or wrong, nothing is saved
  const norm = text => text.trim().toLowerCase();
  function check(code) {
    const form = document.querySelector('.pick-next'), out = $('checked'); if (!form || !code.trim()) return '';
    const item = JSON.parse(form.dataset.codes).some(c => norm(c) === norm(window.itemCode ? window.itemCode(code) : code) || norm(c) === norm(code)), spot = JSON.parse(form.dataset.spot).some(c => c && norm(c) === norm(code));
    const text = item ? 'Right item: ' + form.dataset.name : spot ? 'Right spot' : 'Not this one: ' + code;
    out.textContent = text; out.className = item || spot ? 'right' : 'wrong'; if (!item && !spot && navigator.vibrate) navigator.vibrate([90, 60, 90]); return text;
  }
  document.addEventListener('scanned', e => { if (e.target.id !== 'check') return; e.preventDefault(); e.target.value = ''; check(e.detail.code); });
  document.addEventListener('keydown', e => { if (e.key === 'Enter' && e.target.id === 'check') { e.preventDefault(); check(e.target.value); e.target.value = ''; } });

  document.addEventListener('submit', async e => {
    const form = e.target;
    if (form.dataset.confirm && !confirm(form.dataset.confirm)) { e.preventDefault(); return; }
    if (!form.closest('#pickPanel') || !/pickItem/.test(form.action)) return;
    e.preventDefault(); if (busy) return; busy = true;
    const body = new FormData(form); if (e.submitter && e.submitter.name) body.set(e.submitter.name, e.submitter.value);
    try {
      const done = await fetch(form.action, { method: 'POST', body });
      if (!done.ok || !/pickList\.php/.test(done.url)) { location.href = done.ok ? done.url : location.href; return; }
      let doc = new DOMParser().parseFromString(await done.text(), 'text/html');
      const error = new URL(done.url).searchParams.get('error');
      $('pickPanel').replaceWith(document.adoptNode(doc.getElementById('pickPanel'))); document.querySelector('.pick-paper').replaceWith(document.adoptNode(doc.querySelector('.pick-paper')));
      window.addScanButtons(); data = read(document);
      if (data && data.building === drawn) delete data.areas;   // it is already on the screen
      draw();
      const title = $('nextStop') || document.querySelector('.pick-send button') || document.querySelector('#pickPanel h1'); $('said').textContent = error || title.textContent;
      if (title.tagName !== 'BUTTON') title.tabIndex = -1; title.focus({ preventScroll: true });
      if (error) { const p = document.createElement('p'); p.className = 'alert alert-danger'; p.textContent = error; $('pickPanel').querySelector('progress').after(p); }
      if ($('pickPanel').getBoundingClientRect().top < 0) scrollTo({ top: 0 });
    } catch (err) {
      const p = document.createElement('p'); p.className = 'alert alert-danger'; p.setAttribute('role', 'alert'); p.textContent = 'That wasn\'t saved. Check your connection and try again.'; const old = $('pickPanel').querySelector('.alert-danger'); if (old) old.remove(); $('pickPanel').querySelector('progress').after(p);
    } finally { busy = false; }
  });

  $('tools').addEventListener('click', e => { const b = e.target.closest('button'); if (!b || !model) return; if (b.dataset.do === 'next') model.next(); if (b.dataset.do === 'all') model.home(); if (b.dataset.do === 'flat') { flat = !flat; b.setAttribute('aria-pressed', flat); model.from3d(flat); } });
})();
