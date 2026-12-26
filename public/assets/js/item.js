// The item page: one big button opens its form, the others close
(function () {
  const page = document.querySelector('.item-page'), buttons = [...page.querySelectorAll('[data-open]')];
  const $ = id => document.getElementById(id);
  page.classList.add('ready');   // without this script every form just shows
  function open(which, move) {
    buttons.forEach(b => {
      const on = b.dataset.open === which && b.getAttribute('aria-expanded') !== 'true';
      b.setAttribute('aria-expanded', on); $('do-' + b.dataset.open).classList.toggle('open', on);
      if (on && move) { const f = $('do-' + which).querySelector('input:not([type=hidden])'); f.focus(); if (f.select) f.select(); $('do-' + which).scrollIntoView({ block: 'nearest' }); }
    });
  }
  buttons.forEach(b => b.addEventListener('click', () => open(b.dataset.open, true)));
  if (page.dataset.do && $('do-' + page.dataset.do)) open(page.dataset.do, false);

  page.querySelectorAll('[data-step]').forEach(b => b.addEventListener('click', () => {
    const input = b.parentElement.querySelector('input');
    input.value = Math.min(input.max || Infinity, Math.max(+input.min, (parseInt(input.value, 10) || 0) + +b.dataset.step));
  }));
  page.querySelectorAll('[data-fill]').forEach(b => b.addEventListener('click', () => { $(b.dataset.fill).value = b.dataset.value; $('moveAmount').focus(); }));

  // Moving starts with everything that is there
  const from = $('moveFrom'), amount = $('moveAmount');
  if (from) {
    // Not the shelf it is on already
    const all = () => {
      page.querySelectorAll('[data-fill]').forEach(b => { b.hidden = from.selectedOptions[0].textContent.startsWith(b.dataset.value + ' ('); });
      amount.max = amount.value = from.selectedOptions[0].dataset.qty; };
    from.addEventListener('change', all); page.querySelector('[data-all]').addEventListener('click', all); all();
  }
  // A double tap saves once
  let sent = false;
  document.addEventListener('submit', e => { if (e.target.method !== 'post') return; if (sent) e.preventDefault(); sent = true; });
  window.addEventListener('pageshow', () => { sent = false; });
})();
