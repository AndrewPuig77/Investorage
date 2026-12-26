// Opens an Excel file here in the browser and makes its first filled sheet a CSV file. window.sheetFile(file) gives
// the file to send; other files stay as they are. Throws { say } with what is wrong.
(function () {
  const MOST = 60000;   // rows; the server says what is too many

  // An .xlsx file is a zip with XML in it. Reads the names from the list at the end of the zip.
  async function unzip(buffer) {
    const view = new DataView(buffer), bytes = new Uint8Array(buffer), files = {};
    let end = buffer.byteLength - 22;
    while (end >= 0 && view.getUint32(end, true) !== 0x06054b50) end--;
    if (end < 0) throw new Error('not a zip');
    let at = view.getUint32(end + 16, true);
    for (let n = view.getUint16(end + 10, true); n > 0 && view.getUint32(at, true) === 0x02014b50; n--) {
      const name = view.getUint16(at + 28, true), start = view.getUint32(at + 42, true);
      files[new TextDecoder().decode(bytes.subarray(at + 46, at + 46 + name))] = { how: view.getUint16(at + 10, true), size: view.getUint32(at + 20, true), start };
      at += 46 + name + view.getUint16(at + 30, true) + view.getUint16(at + 32, true);
    }
    return async path => {
      const f = files[path];
      if (!f) return null;
      const from = f.start + 30 + view.getUint16(f.start + 26, true) + view.getUint16(f.start + 28, true), data = bytes.subarray(from, from + f.size);
      const text = f.how ? await new Response(new Blob([data]).stream().pipeThrough(new DecompressionStream('deflate-raw'))).text() : new TextDecoder().decode(data);
      return new DOMParser().parseFromString(text, 'application/xml');
    };
  }
  const all = (node, tag) => node ? [...node.getElementsByTagNameNS('*', tag)] : [];
  const column = ref => [...ref.replace(/\d+$/, '')].reduce((n, c) => n * 26 + c.charCodeAt(0) - 64, 0) - 1;
  const cellText = node => all(node, 't').filter(t => t.parentNode.localName !== 'rPh').map(t => t.textContent).join('');

  async function readExcel(buffer) {
    const open = await unzip(buffer), book = await open('xl/workbook.xml');
    const links = Object.fromEntries(all(await open('xl/_rels/workbook.xml.rels'), 'Relationship').map(r => [r.getAttribute('Id'), r.getAttribute('Target').replace(/^\/?(xl\/)?/, 'xl/')]));
    const shared = all(await open('xl/sharedStrings.xml'), 'si').map(cellText);
    // Excel keeps a date as a number of days; only its format says that it is one
    const styles = await open('xl/styles.xml'), formats = {};
    all(styles, 'numFmt').forEach(f => { formats[f.getAttribute('numFmtId')] = f.getAttribute('formatCode'); });
    const isDate = all(all(styles, 'cellXfs')[0], 'xf').map(x => { const id = +x.getAttribute('numFmtId'); return (id >= 14 && id <= 17) || id === 22 || /[dy]/i.test((formats[id] || '').replace(/"[^"]*"|\[[^\]]*\]|\\./g, '')); });
    const from = all(book, 'workbookPr')[0]?.getAttribute('date1904') === '1' ? 24107 : 25569;
    for (const sheet of all(book, 'sheet').filter(s => !/hidden/i.test(s.getAttribute('state') || ''))) {
      const data = await open(links[sheet.getAttribute('r:id') || sheet.getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships', 'id')]);
      const rows = [];
      for (const row of all(data, 'row').slice(0, MOST)) {
        const cells = [];
        for (const c of all(row, 'c')) {
          const v = all(c, 'v')[0]?.textContent ?? '', type = c.getAttribute('t'), ref = c.getAttribute('r'), at = ref ? column(ref) : cells.length;
          if (at > 200) continue;
          let text = type === 's' ? shared[+v] ?? '' : type === 'inlineStr' ? cellText(c) : type === 'e' ? '' : v;
          if (!type || type === 'n') {
            if (v !== '' && isDate[+c.getAttribute('s')] && +v > 59) text = new Date(Math.round((+v - from) * 86400) * 1000).toISOString().slice(0, 10);
            else if (v !== '') text = /e/i.test(v) || v.length > 15 ? String(+(+v).toPrecision(15)) : v;   // 24.990000000000002
            if (/e\+/i.test(text)) text = BigInt(Math.round(+v)).toString();
          }
          cells[at] = text;
        }
        // The row number stays right when Excel leaves out empty rows
        const number = +row.getAttribute('r') || rows.length + 1;
        while (rows.length < number - 1 && rows.length < MOST) rows.push([]);
        rows.push(cells);
      }
      if (rows.some(r => r.some(Boolean))) return rows;
    }
    throw new Error('empty');
  }
  const csv = rows => rows.map(r => Array.from(r, c => '"' + String(c ?? '').replace(/"/g, '""') + '"').join(',') || '""').join('\r\n');

  window.sheetFile = async file => {
    const start = new Uint8Array(await file.slice(0, 4).arrayBuffer());
    if (/\.xls$/i.test(file.name) && start[0] === 0xD0) throw { say: 'That is an old Excel file (.xls). In Excel, choose File, Save As, and pick .xlsx or CSV.' };
    if (/\.(ods|numbers|pdf)$/i.test(file.name)) throw { say: 'We can read Excel (.xlsx) and CSV files. Save or export yours as one of those.' };
    if (start[0] !== 0x50 || start[1] !== 0x4B) return file;
    try {
      return new File(['\ufeff' + csv(await readExcel(await file.arrayBuffer()))], file.name, { type: 'text/csv' });
    } catch (e) {
      throw { say: e.message === 'empty' ? 'That file is empty.' : 'That Excel file could not be opened. If it has a password, take it off, or save it as CSV and choose that.' };
    }
  };
})();
