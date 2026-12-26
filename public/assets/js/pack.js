// Checking a box: each scan counts one, says when it's the wrong thing or one too many, and is saved
(function () {
  const box = document.getElementById('box'); if (!box) return;
  const $ = id => document.getElementById(id), rows = [...box.children], said = $('packSaid'), send = $('sendBox');
  const token = document.querySelector('input[name=csrf_token]').value, norm = t => String(t).trim().toLowerCase();
  let queue = Promise.resolve(), leaving = false, saving = false;

  function say(text, good) {
    said.textContent = text; said.className = 'said-big ' + (good ? 'right' : 'wrong');
    if (!good && navigator.vibrate) navigator.vibrate([90, 60, 90]);
    return text;
  }
  const full = row => +row.dataset.in >= +row.dataset.need, done = () => rows.every(full);
  function show(row) {
    row.classList.toggle('full', full(row)); row.querySelector('.in').textContent = (+row.dataset.in).toLocaleString('en-US');
    const b = row.querySelector('button'); b.value = full(row) ? 0 : row.dataset.need; b.firstChild.textContent = full(row) ? 'Take out' : 'All in';
    send.dataset.confirm = done() ? '' : 'Not everything has been checked. Send it anyway?';
  }
  // One request at a time, each with the latest number, so a quick second scan can't be overtaken by the first
  const waiting = new Set();
  function save(row) {
    waiting.add(row);
    if (waiting.size > 1 || saving) return;
    saving = true;
    queue = (async () => {
      while (waiting.size) {
        const next = waiting.values().next().value, body = new FormData(); waiting.delete(next);
        body.set('csrf_token', token); body.set('pick', box.dataset.pick); body.set('item', next.dataset.item); body.set('in', next.dataset.in); body.set('quiet', 1);
        try {
          const r = await fetch('actions/packItem.php', { method: 'POST', body, keepalive: true }); if (!r.ok) throw 0;
          const answer = await r.json(); if (!answer.success) say(answer.error, false);
        } catch (e) { if (!leaving) say('That wasn\'t saved. Check your connection.', false); }
      }
      saving = false;
    })();
  }
  function scan(code) {
    if (!norm(code)) return '';
    const codes = [code, window.itemCode(code)].map(norm);
    const row = rows.find(r => JSON.parse(r.dataset.codes).some(c => codes.includes(norm(c))));
    if (!row) return say('Not in this order: ' + code, false);
    if (full(row)) return say(`That's one too many: ${row.dataset.name}`, false);
    row.dataset.in = +row.dataset.in + 1; show(row); save(row);
    return say(done() ? 'It\'s all in the box.' : full(row) ? `${row.dataset.name}: all ${row.dataset.need} in` : `${row.dataset.name}: ${row.dataset.in} of ${row.dataset.need}`, true);
  }
  $('packCode').addEventListener('scanned', e => { e.preventDefault(); const text = scan(e.detail.code); if (e.detail.say) e.detail.say(text); });
  $('packScan').addEventListener('submit', e => { e.preventDefault(); scan($('packCode').value); $('packCode').value = ''; $('packCode').focus(); });
  box.addEventListener('submit', e => {
    e.preventDefault(); const row = e.target.closest('li'); row.dataset.in = full(row) ? 0 : row.dataset.need; show(row); save(row);
    say(done() ? 'It\'s all in the box.' : full(row) ? `${row.dataset.name}: all in` : `${row.dataset.name}: taken out`, true);
  });
  let sent = false;
  send.addEventListener('submit', async e => {
    e.preventDefault(); if (sent || (send.dataset.confirm && !confirm(send.dataset.confirm))) return;
    sent = true; await queue; leaving = true; send.submit();
  });
  window.addEventListener('pageshow', () => { sent = false; });
  $('packCode').focus();
})();
