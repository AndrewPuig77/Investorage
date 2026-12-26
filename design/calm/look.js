// The chosen design is look 1 with its plain colours. ?choose=1 brings the switcher back for this tab.
(function () {
  const args = new URLSearchParams(location.search), root = document.documentElement.dataset; root.look = '1';
  try { if (args.get('choose')) sessionStorage.setItem('choose', '1'); if (!sessionStorage.getItem('choose')) return; } catch (e) { return; }
  const pick = (key, ok, normal) => { const v = args.get(key) || localStorage.getItem(key); if (ok.test(v)) localStorage.setItem(key, v); return ok.test(v) ? v : normal; };
  root.choose = '1'; root.look = pick('look', /^[123]$/, '1'); const c = pick('color', /^[A-F]$/, 'F'); if (c !== 'F') root.color = c;
})();
