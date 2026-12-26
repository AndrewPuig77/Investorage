// Find an item by a photo of it (find.php). The photo stays on the device; only what it looks like is sent, as numbers (vision.js).
(function () {
  const box = document.querySelector('.photo-find'), input = box.querySelector('input[type=file]'), said = box.querySelector('[role=status]'), shown = box.querySelector('.photo-shown'), found = document.getElementById('photoFound');
  const token = document.querySelector('.photo-find input[name=csrf_token]').value, el = (tag, props, ...inside) => { const e = Object.assign(document.createElement(tag), props); e.append(...inside); return e; };
  const say = (text, bad) => { said.textContent = text; said.classList.toggle('bad', !!bad); };
  async function ask(what) {
    const body = new FormData(); body.set('csrf_token', token); for (const key in what) body.set(key, what[key]);
    const r = await fetch('actions/findByPhoto.php', { method: 'POST', body }).catch(() => null), answer = r && r.ok ? await r.json().catch(() => null) : null;
    if (!answer) throw new Error('The search didn\'t work. Check your connection.'); if (!answer.success) throw new Error(answer.error); return answer;
  }
  // Photos that were saved before, or on a device that couldn't look at them
  async function catchUp() {
    for (let last = 0; ;) {
      const { photos, left } = await ask({ missing: last }); if (!photos.length) return;
      for (const id of photos) {
        say(left > 1 ? `Looking at ${left} photos that are new here…` : 'Looking at a photo that is new here…'); last = id;
        try { const r = await fetch('photo.php?id=' + id); if (r.ok) await ask({ photo: id, marks: await window.photoMarks(await window.smallPhoto(await r.blob(), 500)) }); } catch (e) { /* the search goes on without it */ }
      }
      if (left <= photos.length) return;
    }
  }
  function show(items) {
    found.replaceChildren(el('h2', { textContent: items.length ? 'Looks like' : 'Nothing looks like that' }));
    if (!items.length) { found.append(el('p', { textContent: 'Only items with a photo can be found. Try from closer, with only the item in the picture.' })); return; }
    found.append(el('ul', { className: 'sheet' }, ...items.map(item => el('li', {}, Object.assign(new Image(72, 72), { src: 'photo.php?id=' + item.photo, alt: '' }),
      el('div', {}, el('a', { href: 'item.php?' + new URLSearchParams({ sku: item.sku }), textContent: item.name, translate: false }), el('span', { className: 'muted', textContent: item.sku, translate: false }), el('span', { className: 'muted', textContent: `${item.stock.toLocaleString('en-US')} in stock` })),
      ...(item.close ? [el('span', { className: 'pill pill-ok', textContent: 'Very alike' })] : [])))));
  }
  input.addEventListener('change', async () => {
    const file = input.files[0]; if (!file || box.classList.contains('busy')) return;
    box.classList.add('busy'); input.disabled = true; found.replaceChildren(); say('Looking at the photo…');
    try {
      const canvas = await window.smallPhoto(file, 500); shown.src = canvas.toDataURL('image/jpeg', .8); shown.hidden = false;
      let marks; try { marks = await window.photoMarks(canvas); } catch (e) { throw new Error('This device can\'t look at photos right now. Check your connection, or search by name.'); }
      if (box.dataset.fill) await catchUp();
      say('Looking for it…'); show((await ask({ marks })).items); say(''); found.querySelector('h2').tabIndex = -1; found.querySelector('h2').focus();
    } catch (e) { say(e.message, true); }
    box.classList.remove('busy'); input.disabled = false; input.value = '';
  });
})();
