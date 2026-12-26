// Scanning with the camera. Any <input data-scan="what to scan"> gets a Scan button. A code that is read is
// offered to the page as a 'scanned' event on the input; if the page doesn't take it, it is typed in and sent.
// data-scan-many keeps the camera open for the next one. The pictures never leave the device.
// Labels on boxes can hold the item, the batch and the expiry date in one code (GS1). Null when it isn't one.
window.gs1 = function (code) {
  const text = code.replace(/^\][A-Za-z]\d/, '').replace(/^\x1d/, ''), parts = {};
  if (text[0] === '(') for (const [, key, value] of text.matchAll(/\((\d{2,4})\)([^(]+)/g)) parts[key] = value;
  else {
    if (!/^01\d{14}./.test(text)) return null;
    const fixed = { '01': 14, '02': 14, 11: 6, 12: 6, 13: 6, 15: 6, 16: 6, 17: 6, 20: 2 };
    for (let rest = text; rest;) {
      const key = rest.slice(0, 2); rest = rest.slice(2);
      let length = fixed[key]; if (!length) { length = rest.indexOf('\x1d'); if (length < 0) length = rest.length; }
      parts[key] = rest.slice(0, length); rest = rest.slice(length).replace(/^\x1d/, '');
    }
  }
  if (!/^\d{14}$/.test(parts['01'] || '')) return null;
  const d = /^(\d\d)(\d\d)(\d\d)$/.exec(parts[17] || parts[15] || ''), two = n => String(n).padStart(2, '0');
  const day = d && +d[2] >= 1 && +d[2] <= 12 ? (d[3] === '00' ? new Date(Date.UTC(2000 + +d[1], +d[2], 0)).getUTCDate() : +d[3]) : 0;   // day 00 is the end of the month
  return { gtin: parts['01'].replace(/^0/, ''), lot: (parts[10] || '').trim(), expires: day ? `20${d[1]}-${d[2]}-${two(day)}` : '' };
};
window.itemCode = code => (window.gs1(code) || { gtin: code }).gtin;
(function () {
  window.addScanButtons = () => {};
  if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) return;
  const base = document.currentScript ? document.currentScript.src : [...document.scripts].find(s => /js\/scan\.js/.test(s.src)).src;
  const el = (tag, props, ...inside) => { const e = Object.assign(document.createElement(tag), props); e.append(...inside); return e; };
  let dialog, video, note, stream, input, running = 0, reader, last = '', lastAt = 0, sound;

  function build() {
    video = el('video', { playsInline: true, muted: true }); note = el('p', { className: 'scan-note' }); note.setAttribute('role', 'status');
    const close = el('button', { type: 'button', className: 'btn', textContent: 'Done' }); close.addEventListener('click', () => dialog.close());
    dialog = el('dialog', { className: 'scanner' }, el('div', { className: 'scan-view' }, video), note, close); dialog.setAttribute('aria-label', 'Scan with the camera');
    dialog.addEventListener('close', stop);
    document.body.append(dialog);
  }
  // Our own reader, so every phone works the same way
  function load() {
    return reader = reader || new Promise((done, fail) => {
      const script = el('script', { src: new URL('../../lib/zxing/zxing_reader.js', base).href });
      script.onload = () => {
        ZXingWASM.prepareZXingModule({ overrides: { locateFile: file => new URL('../../lib/zxing/' + file, base).href }, fireImmediately: true }).then(() => done(ZXingWASM), fail);
      };
      script.onerror = fail; document.head.append(script);
    }).catch(e => { reader = null; throw e; });
  }
  async function open(target) {
    if (!dialog) build();
    input = target; last = ''; const run = ++running;
    note.textContent = 'Starting the camera…'; dialog.showModal();
    try { sound = sound || new AudioContext(); sound.resume(); } catch (e) { /* no beep then */ }
    let ready;
    try {
      const starting = load(); starting.catch(() => {});
      const camera = await navigator.mediaDevices.getUserMedia({ audio: false, video: { facingMode: 'environment', width: { ideal: 1280 }, height: { ideal: 720 } } });
      if (run !== running || !dialog.open) { camera.getTracks().forEach(t => t.stop()); return; }
      stream = camera; video.srcObject = stream; await video.play();
      ready = await starting;
    } catch (e) {
      if (run !== running) return;
      note.textContent = e && e.name === 'NotAllowedError' ? 'The camera is blocked. Allow it for this site in your browser, then try again.'
        : e && (e.name === 'NotFoundError' || e.name === 'OverconstrainedError') ? 'No camera found on this device.'
        : e && e.name === 'NotReadableError' ? 'Another app is using the camera.' : 'The scanner could not start. Check your connection and try again.';
      stop(false); return;
    }
    const hint = 'Point the camera at ' + input.dataset.scan + '.';
    note.textContent = hint;
    const canvas = el('canvas'), draw = canvas.getContext('2d', { willReadFrequently: true });
    while (run === running && dialog.open) {
      const w = video.videoWidth, h = video.videoHeight;
      if (w && h) {
        const small = Math.min(1, 1280 / Math.max(w, h)); canvas.width = w * small; canvas.height = h * small;
        draw.drawImage(video, 0, 0, canvas.width, canvas.height);
        const found = await ready.readBarcodes(draw.getImageData(0, 0, canvas.width, canvas.height), { tryHarder: true, maxNumberOfSymbols: 1 }).catch(() => []);
        if (run !== running) return;
        const code = found[0] && found[0].isValid ? found[0].text.trim() : '';
        // The same label stays in view for a while; it counts again once it has been away
        if (code && code === last) lastAt = Date.now();
        else if (code) { last = code; lastAt = Date.now(); hit(code); }
        else if (last && Date.now() - lastAt > 1200) last = '';
      }
      await new Promise(next => setTimeout(next, 90));
    }
  }
  function hit(code) {
    if (navigator.vibrate) navigator.vibrate(60);
    try { const o = sound.createOscillator(), g = sound.createGain(); o.frequency.value = 1050; g.gain.value = .08; o.connect(g).connect(sound.destination); o.start(); o.stop(sound.currentTime + .09); } catch (e) { /* silent */ }
    note.textContent = code;
    const many = 'scanMany' in input.dataset;
    if (!many) dialog.close();
    const taken = !input.dispatchEvent(new CustomEvent('scanned', { detail: { code, say: text => { note.textContent = text; } }, bubbles: true, cancelable: true }));
    if (taken) return;
    input.value = code; input.dispatchEvent(new Event('input', { bubbles: true }));
    if ('scanFill' in input.dataset) input.focus(); else if (input.form) { dialog.close(); input.form.requestSubmit(); }
  }
  function stop(end) { if (end !== false) running++; if (stream) stream.getTracks().forEach(t => t.stop()); stream = null; if (video) video.srcObject = null; }
  document.addEventListener('visibilitychange', () => { if (document.hidden && dialog && dialog.open) dialog.close(); });

  // Also called by pages that put in new fields later
  window.addScanButtons = () => document.querySelectorAll('input[data-scan]:not([data-scan-ready])').forEach(field => {
    field.dataset.scanReady = '';
    const button = el('button', { type: 'button', className: 'scan-btn' }), label = field.closest('label');
    button.innerHTML = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 8V4h4M16 4h4v4M20 16v4h-4M8 20H4v-4M8 8.5v7M11 8.5v7M13.5 8.5v7M16 8.5v7"/></svg>Scan<span class="visually-hidden"></span>';
    button.lastChild.textContent = ' ' + field.dataset.scan + ' with the camera';
    button.addEventListener('click', () => open(field));
    if (label) { label.after(button); return; }
    const wrap = el('span', { className: 'scan-wrap' }); field.replaceWith(wrap); wrap.append(field, button);
  });
  window.addScanButtons();
})();
