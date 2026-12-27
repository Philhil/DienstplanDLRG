// Exportiert die Teilnehmer einer WhatsApp-Gruppe als CSV (WhatsApp Web, Browser-Konsole).
// Liest nur die lokale Datenbank des Browsers: sendet nichts und ändert nichts in WhatsApp.
(async () => {
  const jid = v => typeof v === 'string' ? v : (v?._serialized ?? (v?.id ? jid(v.id) : ''));
  const phone = v => jid(v).endsWith('@c.us') ? '+' + jid(v).split('@')[0].split(':')[0] : '';

  if (!(await indexedDB.databases()).some(d => d.name === 'model-storage'))
    return console.error('Keine WhatsApp-Daten gefunden. Ist das der Tab mit WhatsApp Web, und bist du angemeldet?');
  const db = await new Promise((ok, err) => {
    const r = indexedDB.open('model-storage');
    r.onsuccess = () => ok(r.result);
    r.onerror = () => err(r.error);
  });
  const all = store => new Promise((ok, err) => {
    if (!db.objectStoreNames.contains(store)) return err(new Error(`"${store}" fehlt, WhatsApp hat die Datenbank geändert.`));
    const r = db.transaction(store, 'readonly').objectStore(store).getAll();
    r.onsuccess = () => ok(r.result);
    r.onerror = () => err(r.error);
  });

  try {
    const [groups, lists, contacts] = await Promise.all(['group-metadata', 'participant', 'contact'].map(all));
    const contactById = new Map(contacts.map(c => [jid(c.id), c]));
    const choices = groups.filter(g => g.subject).sort((a, b) => a.subject.localeCompare(b.subject));
    const search = prompt('Name der Gruppe (oder ein Teil davon):')?.trim().toLowerCase();
    if (!search) return console.log('Abgebrochen.');
    let hits = choices.filter(g => g.subject.toLowerCase().includes(search));
    if (hits.length > 1) {
      const nr = prompt('Mehrere Treffer, bitte Nummer eingeben:\n' + hits.map((g, i) => `${i + 1}: ${g.subject}`).join('\n'));
      hits = hits.slice(nr - 1, nr);
    }
    if (hits.length !== 1) return console.error('Keine passende Gruppe gewählt. Vorhanden:', choices.map(g => g.subject));

    const group = hits[0];
    const list = lists.find(l => jid(l.groupId ?? l.id) === jid(group.id));
    if (!list?.participants?.length) return console.error('Keine Teilnehmer gespeichert. Bitte die Gruppeninfo öffnen und das Skript erneut starten.');

    const rows = list.participants.map(p => {
      const contact = contactById.get(jid(p));
      return { nummer: phone(p) || phone(contact?.phoneNumber), name: contact?.name || contact?.pushname || '' };
    }).sort((a, b) => a.name.localeCompare(b.name));
    const missing = rows.filter(r => !r.nummer).length;

    const cell = v => '"' + (/^[=\-@\t\r]/.test(v) ? "'" + v : v).replace(/"/g, '""') + '"';
    const csv = '\ufeff' + ['nummer;name', ...rows.map(r => cell(r.nummer) + ';' + cell(r.name))].join('\r\n');
    const a = document.createElement('a');
    a.href = URL.createObjectURL(new Blob([csv], { type: 'text/csv;charset=utf-8' }));
    a.download = 'whatsapp_' + group.subject.replace(/[^\p{L}\p{N}]+/gu, '_') + '_' + new Date().toISOString().slice(0, 10) + '.csv';
    a.click();

    console.table(rows);
    console.log(`"${group.subject}": ${rows.length} Teilnehmer, davon ${missing} ohne Nummer. Bitte die Anzahl mit der Gruppeninfo vergleichen.`);
  } catch (e) {
    console.error('Export fehlgeschlagen:', e.message);
  } finally {
    db.close();
  }
})();
