// Search from anywhere: the Search link in the menu, "/" or Ctrl+K opens a box that looks through everything while you type.
// Also the other shortcuts, listed with "?". Single keys can be switched off there; that is remembered on this device.
(function () {
  const opener = document.querySelector('.find-any'); if (!opener) return;
  const el = (tag, props, ...inside) => { const e = Object.assign(document.createElement(tag), props); e.append(...inside); return e; };
  const page = name => { const a = document.querySelector('.app-side nav a[href="' + name + '"]'); return a && a.href; };
  const GO = { d: ['activeHome.php', 'Dashboard'], j: ['work.php', 'Jobs'], i: ['searchInventory.php', 'Inventory'], m: ['warehouseMap.php', 'Map'], o: ['orderManagement.php', 'Orders'], r: ['inventoryReport.php', 'Reports'] };
  const keysOn = () => { try { return localStorage.getItem('keys') !== 'off'; } catch (e) { return true; } };
  let box, input, list, said, timer, asked = 0, stop = null, help, wentG = 0;

  function build() {
    input = el('input', { type: 'text', enterKeyHint: 'search', className: 'form-control', placeholder: 'Item, shelf, order, supplier or page', autocomplete: 'off', spellcheck: false, maxLength: 100, id: 'finderInput' });
    const attrs = { role: 'combobox', 'aria-expanded': 'false', 'aria-controls': 'finderList', 'aria-autocomplete': 'list', 'aria-label': 'Find anything' }; for (const k in attrs) input.setAttribute(k, attrs[k]);
    list = el('div', { id: 'finderList' }); list.setAttribute('role', 'listbox'); list.setAttribute('aria-label', 'What was found'); said = el('p', { className: 'muted finder-said' }); said.setAttribute('role', 'status');
    const close = el('button', { type: 'button', className: 'btn btn-secondary', textContent: 'Close' }); close.addEventListener('click', () => box.close());
    const photo = el('a', { className: 'finder-photo', href: opener.href.split('?')[0] + '?photo=1', textContent: 'Find by photo' });
    box = el('dialog', { className: 'finder-box' }, el('div', { className: 'finder-top' }, input, close), said, list, photo); box.setAttribute('aria-label', 'Find anything'); document.body.append(box);
    box.addEventListener('click', e => { if (e.target === box) box.close(); });
    input.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(look, 170); });
    input.addEventListener('keydown', e => {
      const all = [...list.querySelectorAll('[role=option]')], at = all.findIndex(o => o.getAttribute('aria-selected') === 'true');
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); if (all.length) pick(all[(at + (e.key === 'ArrowDown' ? 1 : -1) + all.length) % all.length]); }
      if (e.key === 'Enter') { e.preventDefault(); if (at >= 0) location.href = all[at].href; else if (input.value.trim()) location.href = 'find.php?' + new URLSearchParams({ q: input.value.trim() }); }
    });
  }
  function pick(option) {
    list.querySelectorAll('[aria-selected=true]').forEach(o => o.setAttribute('aria-selected', 'false'));
    if (option) { option.setAttribute('aria-selected', 'true'); option.scrollIntoView({ block: 'nearest' }); input.setAttribute('aria-activedescendant', option.id); } else input.removeAttribute('aria-activedescendant');
  }
  async function look() {
    const q = input.value.trim(), mine = ++asked; if (stop) stop.abort(); stop = new AbortController();
    if (!q) { show([], ''); return; }
    let groups; try { const r = await fetch('find.php?' + new URLSearchParams({ q, quick: 1 }), { signal: stop.signal }); if (r.status === 401) { location.href = 'logIn.php'; return; } groups = await r.json(); } catch (e) { if (mine === asked && e.name !== 'AbortError') said.textContent = 'The search didn\'t work. Check your connection.'; return; }
    if (mine === asked) show(groups, q);
  }
  function show(groups, q) {
    let n = 0;
    list.replaceChildren(...groups.map((group, g) => { const title = el('p', { className: 'finder-title', textContent: group.title, id: 'finderGroup' + g }), box = el('div', {}, title, ...group.rows.filter(row => row.href).map(row => { const a = el('a', { href: row.href, id: 'finder' + n++, tabIndex: -1 }, el('b', { textContent: row.name, translate: !['Items', 'On the map', 'Suppliers and customers', 'Batches'].includes(group.title) })); if (row.text) a.append(el('span', { textContent: row.text, translate: group.title !== 'On the map' || row.text === 'Shelf' })); a.setAttribute('role', 'option'); a.setAttribute('aria-selected', 'false'); return a; })); box.setAttribute('role', 'group'); box.setAttribute('aria-labelledby', title.id); return box; }).filter(box => box.children.length > 1));
    input.setAttribute('aria-expanded', String(n > 0)); said.textContent = !q ? '' : n ? n + (n === 1 ? ' result. ' : ' results. ') + 'Enter shows everything.' : 'Nothing matches “' + q + '”.'; pick(null);
  }
  function open() { if (!box) build(); if (box.open) return; if (help && help.open) help.close(); box.showModal(); input.value = ''; show([], ''); input.focus(); }

  function shortcuts() {
    if (!help) {
      const row = (keys, what) => el('div', {}, el('dt', {}, ...keys.flatMap((k, i) => i ? [' then ', el('kbd', { textContent: k })] : [el('kbd', { textContent: k })])), el('dd', { textContent: what }));
      const on = el('input', { type: 'checkbox', checked: keysOn() }); on.addEventListener('change', () => { try { localStorage.setItem('keys', on.checked ? 'on' : 'off'); } catch (e) { /* only for now */ } });
      const close = el('button', { type: 'button', className: 'btn', textContent: 'Close' }); close.addEventListener('click', () => help.close());
      help = el('dialog', { className: 'keys-box' }, el('h2', { textContent: 'Keyboard shortcuts', id: 'keysTitle' }), el('dl', {}, row(['/'], 'Find anything'), row(['Ctrl+K'], 'Find anything, always on'), ...Object.entries(GO).filter(([, [name]]) => page(name)).map(([k, [, label]]) => row(['G', k.toUpperCase()], label)), row(['?'], 'This list')), el('label', { className: 'agree' }, on, el('span', { textContent: 'Use single keys as shortcuts' })), close);
      help.setAttribute('aria-labelledby', 'keysTitle'); document.body.append(help);
    }
    help.showModal();
  }
  window.showShortcuts = shortcuts;
  opener.addEventListener('click', e => { if (e.ctrlKey || e.metaKey || e.shiftKey) return; e.preventDefault(); open(); });
  document.addEventListener('click', e => { if (e.target.closest('[data-keys]')) { e.preventDefault(); shortcuts(); } });
  document.addEventListener('keydown', e => {
    if ((e.ctrlKey || e.metaKey) && !e.altKey && !e.shiftKey && e.key.toLowerCase() === 'k') { e.preventDefault(); if (!document.querySelector('dialog[open], .modal.show') || (box && box.open)) open(); return; }
    if (e.ctrlKey || e.metaKey || e.altKey || e.defaultPrevented || e.isComposing || !keysOn() || document.querySelector('dialog[open], .modal.show')) return;
    const t = e.target; if (t.isContentEditable || /^(INPUT|SELECT|TEXTAREA)$/.test(t.tagName)) return;
    if (e.key === '/') { e.preventDefault(); open(); return; }
    if (e.key === '?') { e.preventDefault(); shortcuts(); return; }
    const key = e.key.toLowerCase();
    if (wentG && Date.now() - wentG < 1200 && GO[key] && page(GO[key][0])) { e.preventDefault(); wentG = 0; location.href = page(GO[key][0]); return; }
    wentG = key === 'g' ? Date.now() : 0;
  });
})();
