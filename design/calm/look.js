// Applies the chosen look and colours before anything is drawn
(function () {
  const args = new URLSearchParams(location.search), root = document.documentElement.dataset;
  const pick = (key, ok, normal) => { let v = args.get(key); try { v = v || localStorage.getItem(key); if (ok.test(v)) localStorage.setItem(key, v); } catch (e) {} return ok.test(v) ? v : normal; };
  root.look = pick('look', /^[123]$/, '1'); const c = pick('color', /^[A-F]$/, 'C'); if (c !== 'F') root.color = c;
})();
