// The inventory list: filters, ticking items, and the Adjust, Edit, Add and Restock panels
document.addEventListener('DOMContentLoaded', function () {
  const $ = id => document.getElementById(id);
  const page = document.querySelector('.inv');

  // Filters apply as soon as they change; the search waits for a pause in typing
  const filters = $('filterForm'), search = $('searchInput');
  let timer;
  filters.querySelectorAll('select').forEach(s => s.addEventListener('change', () => filters.submit()));
  search.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(() => filters.submit(), 500); });
  if (document.activeElement === search) search.setSelectionRange(search.value.length, search.value.length);

  // Ticking items
  const all = $('selectAll'), checks = [...document.querySelectorAll('.row-check')], bulk = $('bulk');
  const ticked = () => checks.filter(c => c.checked);
  function showTicked() {
    const n = ticked().length;
    checks.forEach(c => c.closest('tr').classList.toggle('selected', c.checked));
    bulk.hidden = !n;
    // Everything ticked is still only this page, so say so
    $('selectedCount').textContent = n + (n === checks.length && +bulk.dataset.pages > 1 ? ' on this page selected' : ' selected');
    if (all) { all.checked = n > 0 && n === checks.length; all.indeterminate = n > 0 && n < checks.length; }
  }
  const tick = on => { checks.forEach(c => { c.checked = on; }); showTicked(); };
  checks.forEach(c => c.addEventListener('change', showTicked));
  if (all) all.addEventListener('change', () => tick(all.checked));
  $('clearSelection').addEventListener('click', () => { tick(false); if (all) all.focus(); });
  showTicked();   // the browser can bring ticks back after going back a page

  $('bulkForm').addEventListener('submit', e => {
    const ask = e.submitter && e.submitter.dataset.confirm;
    if (ask && !window.confirm(ask)) e.preventDefault();
  });

  // The - and + buttons
  document.querySelectorAll('[data-step]').forEach(button => button.addEventListener('click', () => {
    const input = $(button.dataset.target);
    input.value = Math.max(+input.min || 0, (parseInt(input.value, 10) || 0) + +button.dataset.step);
    input.dispatchEvent(new Event('input', { bubbles: true }));
  }));

  // What a row's buttons work on
  const itemOf = el => JSON.parse(el.closest('tr').dataset.item);

  // Edit
  const editEl = $('editPanel'), edit = bootstrap.Offcanvas.getOrCreateInstance(editEl);
  function openEdit(item) {
    $('editTitle').textContent = item.name;
    $('editSku').textContent = item.sku;
    $('editSkuInput').value = item.sku;
    $('editPrice').value = item.price;
    $('editCost').value = item.cost;
    $('editStock').value = $('editSeen').value = item.stock;
    $('editLow').value = item.low;
    $('editBarcode').value = item.barcode;
    $('editSupplier').value = item.supplier;
    $('editBatches').href = 'batches.php?item=' + item.id;
    $('editLabel').href = 'labels.php?' + new URLSearchParams([['sku[]', item.sku]]);
    // Keep an unusual stored status rather than silently changing it
    const status = $('editStatus');
    if (item.status && ![...status.options].some(o => o.value === item.status)) status.add(new Option(item.status));
    status.value = item.status || 'In-Stock';
    // Enough to sell from while a delivery is on its way, and half as much again to be safe
    const warn = Math.ceil(item.perDay * (item.wait ?? 7) * 1.5);
    $('editSpeed').hidden = !item.perDay;
    $('editSpeedText').textContent = `Sells ${item.speed}. ` + (item.wait === null ? '' : `A delivery takes ${item.wait} ${item.wait === 1 ? 'day' : 'days'}. `);
    $('editWarn').hidden = warn === item.low;
    $('editWarn').textContent = `Warn at ${warn}`;
    $('editWarn').onclick = () => { $('editLow').value = warn; $('editLow').focus(); };
    $('editRemove').value = item.sku;
    $('editRemove').dataset.confirm = `Remove ${item.name}? You can undo it right after.`;
    edit.show();
  }
  document.querySelectorAll('.edit-btn').forEach(b => b.addEventListener('click', () => openEdit(itemOf(b))));
  editEl.addEventListener('shown.bs.offcanvas', () => $('editStock').focus());

  // Adjust: shows the new count before it is saved
  const adjustEl = $('adjustModal'), adjust = bootstrap.Modal.getOrCreateInstance(adjustEl), form = $('adjustForm');
  const amount = $('adjustAmount'), spot = $('adjustSpot'), reason = $('adjustReason'), batch = $('adjustBatch'), result = $('adjustResult');
  let adjusting = { stock: 0, spots: [], batches: [] };
  function showBatches() {
    const out = form.elements.direction.value === 'out', was = batch.value;
    batch.replaceChildren(new Option(out ? 'The one to use first' : 'Not in a batch', ''), ...adjusting.batches.map(b => new Option(`${b.name} (${b.qty} there${b.expired ? ', expired' : ''})`, b.id)));
    batch.value = was; if (batch.selectedIndex < 0) batch.selectedIndex = 0;
  }
  function showResult() {
    const out = form.elements.direction.value === 'out', n = parseInt(amount.value, 10) || 0, stock = adjusting.stock;
    const kept = adjusting.spots.find(s => String(s.id) === spot.value);
    const from = adjusting.batches.find(b => String(b.id) === batch.value);
    const most = Math.min(kept ? kept.qty : stock, from ? from.qty : stock), tooMany = out && n > most;
    result.classList.toggle('bad', tooMany);
    result.replaceChildren(...(tooMany ? [`Only ${most} there.`] : [`Stock goes from ${stock} to `, Object.assign(document.createElement('b'), { textContent: out ? stock - n : stock + n })]));
    $('adjustSave').disabled = tooMany || n < 1;
  }
  document.querySelectorAll('.adjust-btn').forEach(b => b.addEventListener('click', () => {
    adjusting = itemOf(b);
    form.reset();
    $('adjustSku').value = adjusting.sku;
    $('adjustTitle').textContent = adjusting.name;
    const loose = adjusting.stock - adjusting.spots.reduce((sum, s) => sum + s.qty, 0);
    spot.replaceChildren(...adjusting.spots.map(s => new Option(`${s.code} (${s.qty} there)`, s.id)), new Option(`Not put away (${loose})`, ''));
    spot.selectedIndex = 0;
    $('adjustSpotRow').hidden = !adjusting.spots.length;
    $('adjustBatchRow').hidden = !adjusting.batches.length;
    showBatches();
    showResult();
    adjust.show();
  }));
  form.addEventListener('input', showResult);
  form.addEventListener('change', e => {
    // "Returned" goes with putting stock in, "Used or sold" with taking it out
    if (e.target.name === 'direction') { reason.value = e.target.value === 'in' ? 'Returned' : 'Used or sold'; showBatches(); }
    showResult();
  });
  adjustEl.addEventListener('shown.bs.modal', () => amount.select());

  // Restock order from the ticked items
  const restock = bootstrap.Modal.getOrCreateInstance($('restockModal')), rows = $('restockRows');
  const money = n => '$' + n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  const esc = s => String(s).replace(/[&<>"']/g, c => '&#' + c.charCodeAt(0) + ';');
  function showTotal() {
    let total = 0;
    rows.querySelectorAll('tr').forEach(row => {
      const line = (parseInt(row.querySelector('.r-qty').value, 10) || 0) * (parseFloat(row.querySelector('.r-price').value) || 0);
      row.querySelector('.r-line').textContent = money(line);
      total += line;
    });
    $('restockTotal').textContent = money(total);
  }
  // Without a name, each item is ordered from its usual supplier
  const from = $('restockFrom');
  function showSplit() {
    const names = [...new Set(ticked().map(i => itemOf(i).supplier))], some = names.filter(Boolean);
    $('restockSplit').textContent = from.value.trim() || !some.length ? '' : names.length === 1 ? `Goes to ${some[0]}, the usual supplier.`
      : `This makes ${names.length} orders: ${some.slice(0, 4).join(', ')}${some.length > 4 ? ` and ${some.length - 4} more` : ''}${some.length < names.length ? ', and one without a supplier' : ''}.`;
  }
  from.addEventListener('input', showSplit);
  // Enough to last until the delivery and then as long as was chosen, on top of the warning level.
  // Without sales to go by it is three times the warning level.
  const last = $('restockLast');
  const wait = i => i.wait ?? 7, free = i => i.stock - i.promised + i.coming;
  const amountFor = i => Math.min(1000000, Math.max(1, (i.perDay ? Math.ceil(i.perDay * (wait(i) + +last.value)) + i.low : i.low * 3) - free(i)));
  function fillAmounts() {
    rows.querySelectorAll('tr').forEach((row, n) => { const q = row.querySelector('.r-qty'); if (!q.dataset.typed) q.value = amountFor(itemOf(ticked()[n])); });
    showTotal();
  }
  last.addEventListener('change', fillAmounts);
  rows.addEventListener('input', e => { if (e.target.classList.contains('r-qty')) e.target.dataset.typed = 1; });
  function openRestock() {
    if (!ticked().length) return;
    rows.innerHTML = ticked().map(itemOf).map((i, n) => `<tr>
      <td class="item"><input type="hidden" name="sku[${n}]" value="${esc(i.sku)}"><b translate="no">${esc(i.name)}</b><small>${i.stock} in stock${i.coming ? `, ${i.coming} on the way` : ''}, warns at ${i.low}${i.supplier ? `, from ${esc(i.supplier)}` : ''}</small><small>${i.perDay ? `Sells ${esc(i.speed)}${i.wait === null ? '' : `, takes ${i.wait} ${i.wait === 1 ? 'day' : 'days'} to arrive`}` : 'No sales in the last 3 months to go by'}</small></td>
      <td class="qty" data-label="Order"><input type="number" class="form-control r-qty" name="qty[${n}]" min="1" step="1" value="${amountFor(i)}" required aria-label="How many ${esc(i.name)} to order"></td>
      <td class="price" data-label="Cost each"><input type="number" class="form-control r-price" name="price[${n}]" min="0" step="0.01" value="${esc(i.cost || i.price)}" required aria-label="Cost of one ${esc(i.name)}">${i.cost ? '' : '<small class="muted">selling price, no cost saved</small>'}</td>
      <td class="num r-line" data-label="Total"></td></tr>`).join('');
    from.value = '';
    showSplit();
    showTotal();
    restock.show();
  }
  rows.addEventListener('input', showTotal);
  $('restockSelected').addEventListener('click', openRestock);
  // The same change to all the ticked ones
  const change = bootstrap.Modal.getOrCreateInstance($('changeModal'));
  $('changeSelected').addEventListener('click', () => {
    const n = ticked().length;
    $('changeForm').reset(); $('changeForm').querySelectorAll('[name="selected[]"]').forEach(i => i.remove());
    ticked().forEach(c => $('changeForm').append(Object.assign(document.createElement('input'), { type: 'hidden', name: 'selected[]', value: c.value })));
    $('changeTitle').textContent = n === 1 ? 'Change 1 item' : `Change ${n} items`;
    change.show();
  });
  $('changeForm').addEventListener('submit', e => {
    const all = $('changeAll');
    if (all && all.checked && !window.confirm(all.closest('label').textContent.trim() + '. Change them?')) e.preventDefault();
  });
  $('labelsSelected').addEventListener('click', () => { location.href = 'labels.php?' + new URLSearchParams(ticked().map(c => ['sku[]', c.value])); });
  if ($('reorderShown')) $('reorderShown').addEventListener('click', () => { tick(true); openRestock(); });

  // Add
  const addEl = $('addPanel'), add = bootstrap.Offcanvas.getOrCreateInstance(addEl);
  document.querySelectorAll('.add-item-trigger').forEach(a => a.addEventListener('click', e => { e.preventDefault(); add.show(); }));
  addEl.addEventListener('shown.bs.offcanvas', () => $('addName').focus());

  // Links from other pages open a panel straight away; a refresh shouldn't open it again
  if (page.dataset.add) add.show();
  const wanted = page.dataset.edit && [...document.querySelectorAll('tr[data-item]')].map(itemOf).find(i => i.sku === page.dataset.edit);
  if (wanted) openEdit(wanted);
  const url = new URL(location.href);
  url.searchParams.delete('add');
  url.searchParams.delete('edit');
  url.searchParams.delete('show');
  history.replaceState(null, '', url.pathname + url.search);
});

// Saving twice with a double tap would count twice, so only the first one goes
(function () {
  let sent = false;
  document.addEventListener('submit', e => {
    if (e.defaultPrevented || e.target.method !== 'post') return;
    if (sent) e.preventDefault();
    sent = true;
  });
  window.addEventListener('pageshow', () => { sent = false; });   // the page can come back with the Back button
})();
