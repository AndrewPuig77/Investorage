// The Add an order page: find items, set how many and what they cost, then save it all at once
(function () {
  const $ = id => document.getElementById(id), form = $('order'), find = $('find'), found = $('found'), list = $('lines');
  const money = n => '$' + n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  const el = (tag, props, ...inside) => { const e = Object.assign(document.createElement(tag), props); e.append(...inside); return e; };
  const same = (a, b) => a.trim().toLowerCase() === b.trim().toLowerCase();
  let lines = [], asked = 0, timer, saving = false, count = 0;

  // One line of the order
  function input(line, key, label, props) {
    const box = el('input', Object.assign({ className: 'form-control', value: line[key], autocomplete: 'off' }, props));
    box.dataset.key = key;
    box.setAttribute('aria-label', label);
    box.addEventListener('input', () => { line[key] = box.value; box.removeAttribute('aria-invalid'); $('problem').hidden = true; sum(); });
    return box;
  }
  function row(line) {
    const who = line.name || 'the new item', id = ++count;
    const qty = input(line, 'qty', 'How many of ' + who, { type: 'number', inputMode: 'numeric', min: 1, step: 1 });
    const cost = input(line, 'cost', 'Cost of one ' + who, { type: 'number', inputMode: 'decimal', min: 0, step: 0.01, placeholder: '0.00' });
    const step = by => { qty.value = line.qty = Math.max(1, (parseInt(qty.value, 10) || 0) + by); qty.removeAttribute('aria-invalid'); sum(); };
    const button = (text, label, go) => { const b = el('button', { type: 'button', textContent: text }); b.setAttribute('aria-label', label); b.addEventListener('click', go); return b; };
    const what = line.isNew
      ? el('div', { className: 'new-item' }, el('span', { className: 'pill pill-info', textContent: 'New item' }),
          ...[['name', 'Name', 255], ['sku', 'SKU', 50], ['category', 'Category (optional)', 100]].map(([key, label, max]) => {
            const box = input(line, key, label, { type: 'text', maxLength: max }); box.id = key + id;
            box.removeAttribute('aria-label'); return el('div', {}, el('label', { htmlFor: box.id, textContent: label }), box); }))
      : el('div', { className: 'what' }, el('b', { textContent: line.name, translate: false }), el('small', { textContent: line.sku + ', ' + line.stock.toLocaleString('en-US') + ' in stock' }));
    const remove = button('Remove', 'Remove ' + who, () => {
      lines = lines.filter(l => l !== line); line.row.remove(); say(who + ' removed'); sum(); find.focus();
    });
    remove.className = 'btn-row';
    line.sum = el('b', { className: 'line-sum' });
    line.row = el('li', {}, what,
      el('div', {}, el('span', { className: 'cap', textContent: 'How many' }), el('div', { className: 'stepper' }, button('−', 'One fewer ' + who, () => step(-1)), qty, button('+', 'One more ' + who, () => step(1)))),
      el('div', { className: 'cost' }, el('span', { className: 'cap', textContent: 'Cost each' }), el('div', { className: 'with-sign' }, el('span', { textContent: '$' }), cost)),
      line.sum, remove);
    line.row.addEventListener('keydown', e => { if (e.key === 'Enter' && e.target.matches('input')) { e.preventDefault(); find.focus(); } });
    return line.row;
  }
  const box = (line, key) => line.row.querySelector('[data-key="' + key + '"]');
  const say = text => { $('said').textContent = ''; setTimeout(() => { $('said').textContent = text; }, 50); };
  function sum() {
    let total = 0;
    lines.forEach(line => { const each = (parseInt(line.qty, 10) || 0) * (Math.round((parseFloat(line.cost) || 0) * 100) / 100); total += each; line.sum.textContent = money(each); });
    $('total').textContent = money(total);
    list.hidden = !lines.length;
  }

  // Picking the same item again, or scanning it twice, counts one more
  function again(line) { line.qty = (parseInt(line.qty, 10) || 0) + 1; box(line, 'qty').value = line.qty; sum(); say(line.name + ': ' + line.qty); }
  function add(item) {
    const have = item.sku && lines.find(line => same(line.sku, item.sku));
    if (!item.scanned) clear();
    if (have) { again(have); find.focus(); return; }
    const line = { sku: item.sku, name: item.name, category: item.category || '', stock: item.stock, isNew: !!item.isNew, codes: item.code ? [item.code] : [], qty: item.qty ?? 1, cost: item.cost === null || item.cost === undefined ? '' : item.cost };
    lines.push(line); list.append(row(line)); sum(); say(line.name + ' added');
    if (item.quiet) return;
    if (item.isNew) box(line, line.name ? 'sku' : 'name').focus(); else { const qty = box(line, 'qty'); if (!item.scanned) { qty.focus(); qty.select(); } }
  }
  function clear() { asked++; clearTimeout(timer); find.value = ''; found.hidden = true; }

  async function ask(q, exact) {
    try {
      const reply = await fetch('actions/findItems.php?' + new URLSearchParams({ q, exact: exact ? 1 : 0 }));
      if (reply.status === 401) throw 'You were signed out. Sign in again in another tab, then come back here.';
      return await reply.json();
    } catch (e) { problem(typeof e === 'string' ? e : 'Could not search. Check your connection and try again.'); return null; }
  }
  async function look() {
    const typed = find.value.trim(), mine = ++asked, items = await ask(typed);
    if (mine === asked && items) show(typed, items);   // unless something else was typed or picked meanwhile
  }
  function show(typed, items) {
    const choice = (item, name, detail) => { const b = el('button', { type: 'button' }, el('b', { textContent: name, translate: !item.sku }), el('small', { textContent: detail })); b.addEventListener('click', () => add(item)); return el('li', {}, b); };
    const rows = items.map(i => choice(i, i.name, i.sku + ', ' + i.stock.toLocaleString('en-US') + ' in stock' + (i.low ? ', running low' : '')));
    if (typed) rows.push(choice({ sku: '', name: typed, isNew: true }, 'Add “' + typed + '” as a new item', 'For something you haven\'t had before'));
    found.replaceChildren(...rows);
    found.hidden = !rows.length || !(find === document.activeElement || found.contains(document.activeElement));
  }
  find.addEventListener('input', () => { clearTimeout(timer); asked++; $('problem').hidden = true; timer = setTimeout(look, 180); });
  find.addEventListener('focus', () => { if (found.hidden) look(); });
  // Enter, which a barcode scanner also sends: straight on for an exact SKU or the only match.
  // The box empties at once and codes wait their turn, so quick scans don't run together.
  let turn = Promise.resolve();
  async function enter(typed) {
    const waiting = lines.find(line => same(line.sku, typed) || (line.codes || []).includes(typed)); if (waiting) { again(waiting); return; }
    const items = await ask(typed, true), back = () => { if (find.value) return false; find.value = typed; return true; };
    if (!items) { back(); return; }
    const exact = items.find(i => same(i.sku, typed) || i.code === typed);
    if (exact || items.length === 1) { add(Object.assign({ scanned: true }, exact || items[0])); return; }
    if (back()) { asked++; show(typed, items); if (!found.hidden) found.querySelector('button').focus(); } else problem('Couldn\'t find ' + typed + '.');
  }
  find.addEventListener('keydown', e => {
    if (e.key === 'ArrowDown' && !found.hidden) { e.preventDefault(); found.querySelector('button').focus(); }
    if (e.key === 'Escape') found.hidden = true;
    if (e.key !== 'Enter') return;
    e.preventDefault(); const typed = find.value.trim(); if (!typed) return;
    clear(); turn = turn.then(() => enter(typed));
  });
  find.addEventListener('scanned', e => { e.preventDefault(); const { code, say: tell } = e.detail; turn = turn.then(async () => { await enter(code); const line = lines.find(l => same(l.sku, code) || (l.codes || []).includes(code)); tell(line ? line.name + ': ' + line.qty : 'Not in your inventory: ' + code + '. Choose Done to add it.'); }); });
  found.addEventListener('keydown', e => {
    const all = [...found.querySelectorAll('button')], at = all.indexOf(document.activeElement);
    if (e.key === 'ArrowDown') { e.preventDefault(); all[Math.min(at + 1, all.length - 1)].focus(); }
    if (e.key === 'ArrowUp') { e.preventDefault(); at ? all[at - 1].focus() : find.focus(); }
    if (e.key === 'Escape') { find.focus(); found.hidden = true; }
  });
  document.addEventListener('focusin', e => { if (!e.target.closest('.finder')) found.hidden = true; });
  document.addEventListener('click', e => { if (!e.target.closest('.finder')) found.hidden = true; });

  function problem(text, target) {
    $('problem').textContent = text; $('problem').hidden = false;
    if (target) { target.setAttribute('aria-invalid', 'true'); target.focus(); target.scrollIntoView({ block: 'center' }); }
  }
  let sure = false;
  form.addEventListener('submit', async e => {
    e.preventDefault(); if (saving) return;
    $('problem').hidden = true;
    if (!lines.length) { problem('Add at least one item first.', null); find.focus(); return; }
    const body = new FormData(form); if (sure) body.set('sure', 1);
    body.set('lines', JSON.stringify(lines.map(({ sku, name, category, isNew, qty, cost }) => ({ sku, name, category, isNew, qty, cost }))));
    if (!$('expected').validity.valid && $('expected').validity.badInput) { problem('Finish the arrival date, or clear it.', $('expected')); return; }
    saving = $('save').disabled = true;
    let reply;
    try { reply = await (await fetch(form.getAttribute('action'), { method: 'POST', body })).json(); }
    catch (err) { reply = { error: 'The order could not be saved. Check your connection and try again. Your list is still here.' }; }
    if (reply.ask) { saving = $('save').disabled = false; if (window.confirm(reply.ask + '\n\nOrder it anyway?')) { sure = true; form.requestSubmit(); } return; }
    if (reply.go) { lines = []; location.href = reply.go; return; }
    saving = $('save').disabled = false;
    const line = lines[reply.line];
    problem(reply.error, line ? box(line, reply.field) || box(line, 'qty') : reply.field ? $(reply.field) : null);
  });
  ['supplier', 'expected', 'orderNumber'].forEach(id => $(id).addEventListener('input', () => { $(id).removeAttribute('aria-invalid'); $('problem').hidden = true; }));
  JSON.parse($('start').textContent).forEach(item => add(Object.assign({ scanned: true, quiet: true }, item)));   // the same as another order

  // A supplier's file, chosen or dropped anywhere on the page. Its lines are added to what is here.
  const pick = $('file'), name = pick.nextElementSibling, label = name.textContent, notes = $('fileNotes');
  const tell = (texts, bad) => { notes.className = 'alert' + (bad ? ' alert-danger' : ''); notes.replaceChildren(...texts.map(textContent => el('p', { textContent }))); notes.hidden = !texts.length; };
  let reading = false;
  async function fromFile(file) {
    if (!file || reading) return;
    reading = true; name.textContent = 'Reading it…'; tell([]);
    try {
      const body = new FormData(); body.set('csrf_token', form.elements.csrf_token.value); body.set('file', await sheetFile(file));
      const reply = await (await fetch('actions/readOrderFile.php', { method: 'POST', body })).json();
      if (reply.error) throw { say: reply.error };
      const had = lines.length, fresh = reply.lines.filter(item => !lines.some(line => same(line.sku, item.sku)));
      fresh.forEach(item => add(Object.assign({ scanned: true, quiet: true }, item)));
      if (reply.supplier && !$('supplier').value) $('supplier').value = reply.supplier;
      const twice = reply.lines.length - fresh.length, items = n => n.toLocaleString('en-US') + (n === 1 ? ' item' : ' items');
      tell(['Read ' + items(fresh.length) + ' from ' + file.name + '. Check them, then save the order.', ...(twice ? [items(twice) + (twice === 1 ? ' was' : ' were') + ' already on this order and stayed as ' + (twice === 1 ? 'it is.' : 'they are.')] : []), ...reply.notes]);
      const empty = lines.slice(had).find(line => line.qty === '' || line.cost === '');
      if (empty) box(empty, empty.qty === '' ? 'qty' : 'cost').focus({ preventScroll: true });
    } catch (e) { tell([e.say || 'That file could not be read. Check your connection and try again.'], true); }
    reading = false; name.textContent = label; pick.value = '';
  }
  pick.addEventListener('change', () => fromFile(pick.files[0]));
  const files = e => [...(e.dataTransfer?.types || [])].includes('Files');
  addEventListener('dragover', e => { if (files(e)) { e.preventDefault(); document.body.classList.add('dropping'); } });
  addEventListener('dragleave', e => { if (!e.relatedTarget) document.body.classList.remove('dropping'); });
  addEventListener('drop', e => { document.body.classList.remove('dropping'); if (files(e)) { e.preventDefault(); fromFile(e.dataTransfer.files[0]); } });

  addEventListener('beforeunload', e => { if (lines.length && !saving) e.preventDefault(); });
  addEventListener('pageshow', e => { if (e.persisted) location.reload(); });
})();
