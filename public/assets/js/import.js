// Importing a spreadsheet of stock: choosing the file (assets/js/sheetfile.js opens it) and checking it
(function () {
  const $ = id => document.getElementById(id);
  const form = $('choose');
  if (form) {
    const input = $('stockFile'), drop = $('drop'), error = $('fileError'), title = drop.querySelector('strong');
    const fail = text => { error.textContent = text; error.hidden = false; title.textContent = 'Choose your spreadsheet, or drop it here'; input.value = ''; };
    async function send() {
      const file = input.files[0];
      if (!file) return;
      error.hidden = true;
      title.textContent = 'Reading ' + file.name + '…';
      try {
        const ready = await sheetFile(file);
        if (ready !== file) { const files = new DataTransfer(); files.items.add(ready); input.files = files.files; }
      } catch (e) {
        return fail(e.say || 'That file could not be read. Try again.');
      }
      form.requestSubmit();
    }
    input.addEventListener('change', send);
    ['dragover', 'dragenter'].forEach(t => drop.addEventListener(t, e => { e.preventDefault(); drop.classList.add('over'); }));
    ['dragleave', 'drop'].forEach(t => drop.addEventListener(t, e => { e.preventDefault(); drop.classList.remove('over'); }));
    drop.addEventListener('drop', e => { if (e.dataTransfer.files.length) { input.files = e.dataTransfer.files; send(); } });
  }

  // Choosing a column or another way looks at the whole file again
  const check = $('check');
  if (check) {
    const again = () => { const b = document.createElement('input'); b.type = 'hidden'; b.name = 'do'; b.value = 'check'; check.append(b); sessionStorage.setItem('importAt', scrollY); check.submit(); };
    check.querySelectorAll('.peek select').forEach(s => s.addEventListener('change', () => {
      if (s.value) check.querySelectorAll('.peek select').forEach(o => { if (o !== s && o.value === s.value) o.value = ''; });   // each one once
      again();
    }));
    check.querySelectorAll('[name="existing"]').forEach(r => r.addEventListener('change', again));
    const at = sessionStorage.getItem('importAt');
    if (at !== null) { sessionStorage.removeItem('importAt'); scrollTo(0, +at); }
    check.addEventListener('submit', e => { if (e.submitter && e.submitter.id === 'go') setTimeout(() => { e.submitter.disabled = true; e.submitter.textContent = 'Importing…'; }); });
  }
  document.addEventListener('submit', e => { if (e.target.dataset.confirm && !window.confirm(e.target.dataset.confirm)) e.preventDefault(); });
  const url = new URL(location.href);
  if (url.searchParams.has('done')) { url.searchParams.delete('done'); history.replaceState(null, '', url.pathname + url.search); }
})();
