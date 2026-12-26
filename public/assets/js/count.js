// Counting stock: every number is saved by itself, and scans count one
(function () {
  const $ = id => document.getElementById(id), form = $('countForm'), out = $('scanned');
  const norm = text => text.trim().toLowerCase(), has = (el, code) => JSON.parse(el.dataset.codes).some(c => norm(c) === norm(code) || norm(c) === norm(window.itemCode ? window.itemCode(code) : code));
  let place = null, turn = Promise.resolve(), unsaved = new Set();

  function show(input, reply) {
    const li = input.closest('li'), said = li.querySelector('.said'), gap = reply.counted === null || reply.counted === undefined ? null : reply.counted - reply.expected;
    li.className = gap === null ? '' : gap ? 'off' : 'right';
    said.textContent = gap === null ? '' : gap ? Math.abs(gap).toLocaleString('en-US') + (gap < 0 ? ' fewer' : ' more') + ' than ' + reply.expected.toLocaleString('en-US') : 'Right';
    document.querySelectorAll('[data-sum]').forEach(el => { el.textContent = reply[el.dataset.sum].toLocaleString('en-US'); });
    const bar = document.querySelector('#countSum progress'); bar.max = reply.places; bar.value = reply.counted_places;
    if ($('notAll')) $('notAll').hidden = reply.counted_places === reply.places;
  }
  // One after the other, so the last number typed is the one that stays
  function save(input) {
    unsaved.add(input); clearTimeout(input.timer);
    turn = turn.then(async () => {
      if (input.saved === input.value) { unsaved.delete(input); return; }
      const value = input.value, body = new FormData();
      if (!input.validity.valid) { fail(input, 'Enter a whole number, 0 or more.'); return; }
      body.set('csrf_token', form.elements.csrf_token.value); body.set('count', form.elements.count.value); body.set('json', '1'); body.set(input.name, value);
      let reply; try { const answer = await fetch(form.getAttribute('action'), { method: 'POST', body }); reply = await answer.json(); } catch (e) { reply = { error: 'Not saved. Check your connection.' }; }
      if (reply.error) { fail(input, reply.error); return; }
      input.saved = value; if (input.value === value) unsaved.delete(input); input.removeAttribute('aria-invalid');
      show(input, reply);
    });
    return turn;
  }
  function fail(input, text) { const li = input.closest('li'); li.className = 'off'; li.querySelector('.said').textContent = text; input.setAttribute('aria-invalid', 'true'); }
  if (form) {
    form.querySelectorAll('input[type=number]').forEach(input => { input.saved = input.value; });
    form.addEventListener('submit', e => e.preventDefault());
    form.addEventListener('input', e => { const input = e.target; unsaved.add(input); clearTimeout(input.timer); input.timer = setTimeout(() => save(input), 700); });
    form.addEventListener('change', e => save(e.target));
    form.addEventListener('focusin', e => { if (e.target.matches('input')) { place = e.target.closest('.place'); e.target.select(); } });
    // Enter goes to the next one, like down a paper list
    form.addEventListener('keydown', e => { if (e.key !== 'Enter' || !e.target.matches('input')) return; e.preventDefault(); const all = [...form.querySelectorAll('input[type=number]')], next = all[all.indexOf(e.target) + 1]; save(e.target); if (next) next.focus(); else e.target.blur(); });
  }

  // A shelf label says where you are; an item counts one more there
  function scan(code) {
    if (!code.trim()) return ''; if (!form) return 'Not in this list: ' + code;
    const places = [...form.querySelectorAll('.place')], spot = places.find(p => has(p, code));
    const at = el => { places.forEach(p => p.classList.toggle('here', p === el)); el.scrollIntoView({ block: 'center' }); };
    if (spot) { place = spot; at(spot); return 'You are at ' + spot.querySelector('h2').firstChild.textContent.trim(); }
    const hits = [...form.querySelectorAll('li')].filter(li => has(li, code)); if (!hits.length) return null;
    const li = hits.find(x => x.closest('.place') === place) || (hits.length === 1 ? hits[0] : null); if (!li) return 'It is in ' + hits.length + ' places. Scan the shelf first.';
    const input = li.querySelector('input'); input.value = (parseInt(input.value, 10) || 0) + 1; place = li.closest('.place'); at(place); save(input); return li.querySelector('b').textContent + ': ' + input.value;
  }
  const box = $('countScan');
  box.addEventListener('scanned', e => { e.preventDefault(); const text = scan(e.detail.code); e.detail.say(text === null ? 'Not in this list: ' + e.detail.code : text); });
  box.form.addEventListener('submit', e => { const text = scan(box.value); if (text === null || !box.value.trim()) return; e.preventDefault(); out.textContent = text; box.value = ''; box.focus({ preventScroll: true }); });

  document.addEventListener('submit', async e => {
    const f = e.target; if (f.dataset.confirm && !confirm(f.dataset.confirm)) { e.preventDefault(); return; }
    if (!f.dataset.ask) return;
    e.preventDefault(); await turn; if (unsaved.size) { const bad = [...unsaved][0]; if (!bad.getAttribute('aria-invalid')) await save(bad); if (unsaved.size) { bad.focus(); return; } }
    const n = +document.querySelector('[data-sum=different]').textContent.replace(/\D/g, '');
    if (confirm(n ? 'Change your stock to what was counted? ' + n + (n === 1 ? ' place is' : ' places are') + ' different.' : 'Finish this count? Nothing is different.')) f.submit();
  });
  addEventListener('beforeunload', e => { if (unsaved.size) e.preventDefault(); });
})();
