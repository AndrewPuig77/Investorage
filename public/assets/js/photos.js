// Adding photos: makes the picture small on the device, then saves it straight away. photoStrip() in includes/photos.php
// prints the strip. window.smallPhoto(file, side) is also used by the search by photo.
(function () {
  window.smallPhoto = async function (file, side) {
    let picture;
    try { picture = await createImageBitmap(file, { imageOrientation: 'from-image' }); }
    catch (e) {   // some browsers read more kinds of pictures this way
      picture = new Image(); const url = URL.createObjectURL(file); picture.src = url;
      try { await picture.decode(); } catch (err) { throw new Error('That picture can\'t be read. Try a photo from the camera, or a JPG.'); } finally { URL.revokeObjectURL(url); }
    }
    const w = picture.width, h = picture.height, k = Math.min(1, side / Math.max(w, h));
    const canvas = document.createElement('canvas'); canvas.width = Math.max(20, Math.round(w * k)); canvas.height = Math.max(20, Math.round(h * k));
    const draw = canvas.getContext('2d'); draw.fillStyle = '#fff'; draw.fillRect(0, 0, canvas.width, canvas.height); draw.drawImage(picture, 0, 0, canvas.width, canvas.height);
    return canvas;
  };
  const token = () => document.querySelector('input[name=csrf_token]').value;
  document.addEventListener('change', async e => {
    const input = e.target, strip = input.closest('.photos'); if (!strip || input.type !== 'file' || !input.files[0]) return;
    const label = strip.querySelector('.add-photo'), said = strip.querySelector('.photo-said');
    if (label.classList.contains('busy')) return;
    label.classList.add('busy'); input.disabled = true; said.textContent = 'Saving the photo…'; said.classList.remove('bad');
    try {
      const canvas = await window.smallPhoto(input.files[0], 1100);
      const blob = await new Promise(done => canvas.toBlob(done, 'image/jpeg', .78)); if (!blob) throw new Error('That picture can\'t be read.');
      const body = new FormData(); body.set('csrf_token', token()); body.set('quiet', 1); body.set('kind', strip.dataset.kind); body.set('ref', strip.dataset.ref); body.set('image', blob, 'photo.jpg');
      const r = await fetch('actions/savePhoto.php', { method: 'POST', body }).catch(() => null);
      const answer = r && r.ok ? await r.json().catch(() => null) : null;
      if (!answer) throw new Error('That wasn\'t saved. Check your connection and try again.');
      if (!answer.success) throw new Error(answer.error);
      const n = strip.querySelectorAll('.photo').length + 1, one = document.createElement('span'); one.className = 'photo';
      const link = Object.assign(document.createElement('a'), { href: 'photo.php?id=' + answer.id, target: '_blank' }), img = Object.assign(new Image(96, 96), { src: canvas.toDataURL('image/jpeg', .7), alt: `Photo ${n} of ${strip.dataset.of}` }); link.append(img);
      const form = document.createElement('form'); form.action = 'actions/savePhoto.php'; form.method = 'post';
      for (const [name, value] of [['csrf_token', token()], ['photo', answer.id]]) form.append(Object.assign(document.createElement('input'), { type: 'hidden', name, value }));
      const x = Object.assign(document.createElement('button'), { textContent: '×' }); x.setAttribute('aria-label', `Remove photo ${n} of ${strip.dataset.of}`); form.append(x);
      one.append(link, form); label.before(one); said.textContent = 'Photo saved.'; label.hidden = n >= +strip.dataset.most;
      if (strip.dataset.kind === 'item') look(canvas, answer.id);
    } catch (err) { said.textContent = err.message; said.classList.add('bad'); }
    label.classList.remove('busy'); input.disabled = false; input.value = '';
  });
  // So the item can be found by a photo. Nobody waits for it; find.php looks at the ones this misses.
  async function look(canvas, id) {
    if (!window.photoMarks || (navigator.connection && navigator.connection.saveData)) return;
    try { const body = new FormData(); body.set('csrf_token', token()); body.set('photo', id); body.set('marks', await window.photoMarks(canvas)); await fetch('actions/findByPhoto.php', { method: 'POST', body }); } catch (e) { /* later */ }
  }
  // Removing one stays on the page too
  document.addEventListener('submit', async e => {
    const form = e.target, one = form.closest('.photo'); if (!one) return;
    e.preventDefault(); e.stopImmediatePropagation(); const strip = one.closest('.photos'), said = strip.querySelector('.photo-said');
    if (!confirm('Remove this photo?')) return;
    const body = new FormData(form); body.set('quiet', 1);
    const r = await fetch('actions/savePhoto.php', { method: 'POST', body }).catch(() => null), answer = r && r.ok ? await r.json().catch(() => null) : null;
    if (!answer) { said.textContent = 'That didn\'t work. Check your connection and try again.'; said.classList.add('bad'); return; }
    one.remove(); strip.querySelector('.add-photo').hidden = false; said.textContent = 'Photo removed.'; said.classList.remove('bad'); strip.querySelector('.add-photo input').focus();
  }, true);
})();
