// Puts what scripts add to a page into Spanish, the same way includes/language.php does it for the page itself.
// Only loaded in Spanish, after es.js with the list.
(function () {
  const LONG = { n: '([\\d.,]*\\d)', x: '(.+?)', t: '(.+?)', d: '([A-Z][a-z]{2} \\d{1,2}(?:, \\d{4})?)' }, SHORT = '((?:(?![.?!] [\\p{Lu}\\d]|; ).)+?)', GAPS = { ...LONG, x: SHORT, t: SHORT }, ATTRIBUTES = ['placeholder', 'aria-label', 'title', 'alt', 'label', 'data-label'];
  const MONTHS = { Jan: 'enero', Feb: 'febrero', Mar: 'marzo', Apr: 'abril', May: 'mayo', Jun: 'junio', Jul: 'julio', Aug: 'agosto', Sep: 'septiembre', Oct: 'octubre', Nov: 'noviembre', Dec: 'diciembre' };
  const exact = new Map(), like = new Map(), known = new Map();
  const place = /\{[nxtd]\}/g;
  for (const [english, spanish] of Object.entries(window.spanish)) {
    if (!/\{[nxtd]\}/.test(english)) { exact.set(english, spanish); continue; }
    const word = (/^[^\s{]+(?=\s)/.exec(english) || [''])[0];
    if (!like.has(word)) like.set(word, []);
    like.get(word).push({ english, spanish, length: new TextEncoder().encode(english.replace(place, '')).length, end: english.slice(english.lastIndexOf('}') + 1) });
  }
  like.forEach(some => some.sort((a, b) => b.length - a.length || (a.english < b.english ? -1 : 1)));

  const small = t => /^[A-Z]/.test(t) ? t[0].toLowerCase() + t.slice(1) : t;
  const large = t => /^[a-z]/.test(t) ? t[0].toUpperCase() + t.slice(1) : t;

  // Tries the texts with {places}. What fills one normally stops at the end of a sentence, unless they are LONG:
  // then only texts that end in at least so many letters of their own count.
  function findLike(text, deep, gaps, least = 0) {
    const word = text.includes(' ') ? text.slice(0, text.indexOf(' ')) : '';
    for (const first of word ? [word, ''] : ['']) {
      for (const one of like.get(first) || []) {
        if (one.end.length < least || !text.endsWith(one.end)) continue;
        const key = gaps === LONG ? 'long' : 'pattern';
        one.kinds ||= one.english.match(place).map(p => p[1]);
        one[key] ||= new RegExp('^' + one.english.split(/\{([nxtd])\}/).map((p, i) => i % 2 ? gaps[p] : p.replace(/[.*+?^${}()|[\]\\/]/g, '\\$&')).join('') + '$', 'su');
        const m = one[key].exec(text);
        if (!m) continue;
        let at = 0;
        return one.spanish.replace(/\{([nxtd]|\d)\}/g, (all, p) => {
          const which = /\d/.test(p) ? +p : ++at;
          return one.kinds[which - 1] === 't' ? inSpanish(m[which], deep + 1) ?? m[which] : m[which] ?? '';
        });
      }
    }
    return null;
  }
  // A text that is in the list as a whole
  function whole(text, deep) {
    if (exact.has(text)) return exact.get(text);
    const same = findLike(text, deep, GAPS) ?? (/[.?!] [\p{Lu}\d]/u.test(text) ? findLike(text, deep, LONG, 12) : null);
    if (same !== null) return same;
    const isSmall = small(text) === text, other = isSmall ? large(text) : small(text);
    if (!exact.has(other)) return null;
    const spanish = exact.get(other), letter = [...spanish][0] || '';
    return (isSmall ? letter.toLowerCase() : letter.toUpperCase()) + spanish.slice(letter.length);
  }
  // A few texts in one: as many parts as possible at a time, or null when the list has none of them
  function parts(all, between, deep) {
    const count = all.length, done = [];
    let found = false, same = null;
    for (let i = 0, end; i < count && count > 1; i = end) {
      for (end = count > 8 ? i + 1 : count; end > i + 1; end--) if ((same = whole(all.slice(i, end).join(between), deep)) !== null) break;
      if (end === i + 1) same = inSpanish(all[i], deep + 1);
      if (same !== null) found = true;
      done.push(same ?? all[i]);
    }
    return found ? done.join(between) : null;
  }
  function find(text, deep) {
    if (deep > 6 || new TextEncoder().encode(text).length > 2000 || !/[A-Za-z]{2}/.test(text)) return null;
    if (text.endsWith(' | Investorage')) { const page = inSpanish(text.slice(0, -14), deep + 1); return page === null ? null : page + ' | Investorage'; }
    let same = whole(text, deep), m;
    if (same !== null) return same;
    if ((m = /^([.,:;] )(.+)$/su.exec(text))) return (same = inSpanish(m[2], deep + 1)) === null ? null : m[1] + same;
    if ((m = /^([^.?!]+?: )(.+)$/su.exec(text)) && (same = whole(m[2], deep)) !== null) return m[1] + same;
    const sentences = text.split(/(?<=[.?!]) /);
    if ((same = parts(sentences, ' ', deep)) !== null) return same;
    if ((m = /^(.*[^\s.:,…])([.:,…]+)$/su.exec(text)) && (same = inSpanish(m[1], deep + 1)) !== null) return same + m[2];
    for (const between of ['; ', ', ', ': ']) if ((same = parts(text.split(between), between, deep)) !== null) return same;
    return sentences.length > 1 ? findLike(text, deep, LONG) : null;
  }
  function inSpanish(text, deep = 0) {
    if (!known.has(text)) known.set(text, find(text, deep));
    return known.get(text);
  }
  const dates = text => text.replace(/\b(Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)(uary|ruary|ch|il|e|y|ust|tember|ober|ember)? (\d{1,2})\b(?:, (\d{4})\b)?/g, (all, month, rest, day, year) =>
    rest ? day + ' de ' + MONTHS[month] + (year ? ' de ' + year : '') : day + ' ' + MONTHS[month].slice(0, 3) + (year ? ' ' + year : ''));
  function translate(text) {
    if (!/[A-Za-z]{2}/.test(text)) return text;
    const plain = text.trim().replace(/\s+/g, ' '), spanish = dates(inSpanish(plain) ?? plain);
    return spanish === plain ? text : /^\s*/.exec(text)[0] + spanish + /\s*$/.exec(text)[0];
  }
  window.translate = translate;

  const done = new WeakMap();   // what a text was changed to, so it isn't changed twice
  const skip = el => !el || el.closest('[translate=no], script, style, svg, textarea');
  function text(node) {
    if (done.get(node) === node.data || !/[A-Za-z]{2}/.test(node.data) || skip(node.parentElement)) return;
    const spanish = translate(node.data), option = node.parentElement;
    if (spanish !== node.data) {
      if (option.localName === 'option' && !option.hasAttribute('value')) option.value = option.text;
      node.data = spanish;
    }
    done.set(node, node.data);
  }
  function attribute(el, name) {
    const now = el.getAttribute(name), seen = done.get(el) || {};
    if (!now || seen[name] === now || el.closest('script, svg')) return;
    const spanish = translate(now);
    done.set(el, Object.assign(seen, { [name]: spanish }));
    if (spanish !== now) el.setAttribute(name, spanish);
  }
  // Something a script added. What came from the server with data-done is finished.
  function all(node) {
    if (node.nodeType === 3) return text(node);
    if (node.nodeType !== 1) return;
    const walk = document.createTreeWalker(node, 5);
    for (let n = node; n; n = walk.nextNode()) {
      if (n.nodeType === 3) { if (!n.parentElement.hasAttribute('data-done')) text(n); } else if (!n.hasAttribute('data-done')) for (const name of ATTRIBUTES) if (n.hasAttribute(name)) attribute(n, name);
    }
  }
  const watch = new MutationObserver(changes => {
    for (const c of changes) {
      if (c.type === 'childList') c.addedNodes.forEach(all);
      else if (c.type === 'attributes') attribute(c.target, c.attributeName);
      else text(c.target);
    }
    watch.takeRecords();   // those are its own
  });
  all(document.documentElement);   // for scripts that ran before this one
  watch.observe(document.documentElement, { subtree: true, childList: true, characterData: true, attributes: true, attributeFilter: ATTRIBUTES });
  for (const ask of ['confirm', 'alert']) { const real = window[ask].bind(window); window[ask] = message => real(String(message).split('\n').map(translate).join('\n')); }
})();
