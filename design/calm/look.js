// Applies the chosen look before anything is drawn
(function () { let n = new URLSearchParams(location.search).get('look'); try { n = n || localStorage.getItem('look'); if (/^[123]$/.test(n)) localStorage.setItem('look', n); } catch (e) {} document.documentElement.dataset.look = /^[123]$/.test(n) ? n : 1; })();
