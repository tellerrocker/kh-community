// Ende-zu-Ende gegen ein Testforum: BASE=http://localhost:8099/ USER=… PASS=… TOPIC=7 node test/browser.mjs [Bilderordner] [Gruppe 1-3]
// Die Gruppen sind unabhängig und können gleichzeitig laufen.
import { createRequire } from 'node:module';
import assert from 'node:assert/strict';
const { chromium } = createRequire('/')('playwright');
const { BASE = 'http://localhost:8099/', FORUM_USER = 'admin', FORUM_PASS, TOPIC = '7' } = process.env;
const out = process.argv[2];
const only = +process.argv[3] || 0;
let group = 1;
const b = await chromium.launch();
const ctx = await b.newContext({ viewport: { width: 1440, height: 1000 }, permissions: ['clipboard-read', 'clipboard-write'] });
const p = await ctx.newPage();
const errors = [];
p.on('pageerror', (e) => errors.push(e.message));
p.on('response', (r) => r.status() > 399 && errors.push(r.status() + ' ' + r.url()));
const shot = (n) => out && p.screenshot({ path: `${out}/${n}.png` });
const val = () => p.evaluate(() => document.querySelector('textarea[name=message], textarea[name=signature]').value);
const btn = (l) => p.locator(`.khe [aria-label="${l}"].khe-btn`);
const clear = async () => { await p.click('.khe-content'); await p.keyboard.press('Control+a'); await p.keyboard.press('Delete'); await p.evaluate(() => { document.querySelector('textarea[name=message], textarea[name=signature]').value = ''; }); await p.click('.khe-content'); };
let ok = 0;
let bad = 0;
const step = async (name, f) => { if (only && only !== group) return; try { await f(); ok++; console.log('ok   ' + name); } catch (e) { bad++; console.log('FEHLER ' + name + '\n     ' + String(e.message).split('\n').slice(0, 14).join('\n     ')); await shot('fehler-' + only + '-' + bad); } };

await p.goto(BASE + 'ucp.php?mode=login');
await p.fill('#username', FORUM_USER); await p.fill('#password', FORUM_PASS); await p.waitForTimeout(1000);
await p.click('input[name=login]'); await p.waitForLoadState();
const reply = BASE + 'posting.php?mode=reply&t=' + TOPIC;
await p.goto(reply);

await step('Tippen mit Fett, Enter, Smiley', async () => {
	await clear();
	await p.keyboard.type('Hallo ');
	await btn('Fett').click(); await p.keyboard.type('fett'); await btn('Fett').click();
	await p.keyboard.type(' normal'); await p.keyboard.press('Enter');
	await p.keyboard.type('Zeile zwei :) weiter');
	assert.equal(await p.locator('.khe-content img.smilies').count(), 1);
	assert.equal(await val(), 'Hallo [b]fett[/b] normal\nZeile zwei :) weiter');
});
await step('Farbe und Größe', async () => {
	await clear(); await p.keyboard.type('rot'); await p.keyboard.press('Control+a');
	await btn('Schriftfarbe').click(); await p.click('.khe-swatches button >> nth=0');
	assert.equal(await val(), '[color=#c0392b]rot[/color]');
	await btn('Schriftgröße').click(); await p.click('.khe-pop >> text=Groß');
	assert.equal(await val(), '[color=#c0392b][size=150]rot[/size][/color]');
	await btn('Formatierung entfernen').click(); assert.equal(await val(), 'rot');
});
await step('Link: Prüfung, Einfügen, auf Auswahl', async () => {
	await clear(); await btn('Link').click();
	await p.fill('#khe-url', 'keyhelp'); await p.click('.khe-submit');
	assert.ok(await p.isVisible('.khe-error'));
	await p.fill('#khe-url', 'www.keyhelp.de'); await p.fill('#khe-text', 'KeyHelp'); await p.keyboard.press('Enter');
	await p.keyboard.type(' danach');
	assert.equal(await val(), '[url=https://www.keyhelp.de]KeyHelp[/url] danach');
});
await step('Bild per Adresse', async () => {
	await clear(); await btn('Bild').click(); await p.fill('#khe-img', 'http://localhost:8099/images/smilies/icon_e_smile.gif'); await p.click('.khe-submit');
	assert.equal(await val(), '[img]http://localhost:8099/images/smilies/icon_e_smile.gif[/img]');
});
await step('Liste, Verschachtelung mit Tab, Umschalt+Enter', async () => {
	await clear(); await btn('Aufzählung').click(); await p.keyboard.type('eins'); await p.keyboard.press('Enter'); await p.keyboard.type('zwei');
	await p.keyboard.press('Shift+Enter'); await p.keyboard.type('Zusatz'); await p.keyboard.press('Enter'); await p.keyboard.press('Tab'); await p.keyboard.type('innen');
	assert.equal(await val(), '[list]\n[*]eins\n[*]zwei\nZusatz\n[list]\n[*]innen\n[/list]\n[/list]');
});
group = 2;
await step('Codeblock mit Sprache, BBCode darin bleibt Text', async () => {
	await clear(); await btn('Codeblock').click(); await p.keyboard.type('echo "[b]x[/b]" :)'); await p.keyboard.press('Enter'); await p.keyboard.type('ls');
	await p.selectOption('.khe-code select', 'bash');
	assert.equal(await val(), '[code=bash]echo "[b]x[/b]" :)\nls[/code]');
});
await step('Zitat, Spoiler mit Titel', async () => {
	await clear(); await btn('Spoiler').click(); await p.keyboard.type('geheim'); await p.click('.khe-spoiler-edit > input'); await p.keyboard.type('Mein Titel');
	assert.equal(await val(), '[spoiler="Mein Titel"]geheim[/spoiler]');
	await clear(); await btn('Zitat').click(); await p.keyboard.type('zitiert'); assert.equal(await val(), '[quote]zitiert[/quote]');
});
await step('Tabelle einfügen und erweitern', async () => {
	await clear(); await btn('Tabelle').click(); await p.keyboard.type('A'); await p.keyboard.press('Tab'); await p.keyboard.type('B');
	await btn('Spalte löschen').click(); await btn('Zeile löschen').click();
	assert.equal((await val()).match(/\[tr\]/g).length, 2);
	await btn('Tabelle löschen').click(); assert.equal(await val(), '');
});
await step('Überschrift', async () => {
	await clear(); await btn('Absatzformat').click(); await p.click('.khe-pop >> text="Überschrift"'); await p.keyboard.type('Titel'); await p.keyboard.press('Enter'); await p.keyboard.type('Text');
	assert.equal(await val(), '[h2]Titel[/h2]\nText');
});
await step('Einfügen: BBCode-Text und fremdes HTML', async () => {
	await clear();
	const paste = (d) => p.evaluate((data) => { const t = new DataTransfer(); Object.entries(data).forEach(([k, v]) => t.setData(k, v)); document.querySelector('.khe-content').dispatchEvent(new ClipboardEvent('paste', { clipboardData: t, bubbles: true, cancelable: true })); }, d);
	await paste({ 'text/plain': '[b]x[/b]\n\n[code]y[/code]' });
	assert.equal(await val(), '[b]x[/b]\n\n[code]y[/code]');
	await clear();
	await paste({ 'text/html': '<p style="color:red">a <b>b</b><br>c <a href="javascript:alert(1)">d</a> <a href="https://x.de">e</a></p><script>alert(1)</script>', 'text/plain': 'x' });
	assert.equal(await val(), 'a [b]b[/b]\nc d [url=https://x.de]e[/url]');
});
await step('Umschalter: hin, ändern, zurück; Wahl bleibt', async () => {
	await clear(); await p.keyboard.type('Text');
	await p.click('.khe-switch:not(.khe-back)'); assert.ok(await p.isVisible('#message')); assert.ok(await p.isVisible('#format-buttons'));
	await p.fill('#message', '[i]neu[/i]'); await p.click('.khe-back');
	assert.equal(await p.locator('.khe-content em').textContent(), 'neu');
	await p.click('.khe-switch:not(.khe-back)'); await p.reload(); assert.ok(await p.isVisible('#message'));
	await p.fill('#message', '[b]offen'); await p.click('.khe-back');
	assert.ok(await p.isVisible('.khe-note')); assert.equal(await val(), '[b]offen');
	await p.fill('#message', ''); await p.click('.khe-back'); assert.ok(await p.isVisible('.khe-content')); assert.ok(!(await p.isVisible('.khe-note')));
});
await step('Unveränderter Text bleibt Zeichen für Zeichen', async () => {
	const t = '[size=85][color=red]a[/color][/size][quote]x[/quote]  y\n';
	await p.evaluate((x) => { document.querySelector('#message').value = x; }, t);
	assert.equal(await val(), t);
});
group = 3;
await step('Zitatknopf der Themenansicht fügt ein, danach weiterschreiben', async () => {
	await clear(); await p.locator('#topicreview a[onclick*="addquote"]').first().click(); await p.keyboard.type('Antwort');
	const v = await val(); assert.match(v, /^\[quote=/); assert.match(v, /\[\/quote\]\n+Antwort$/);
});
await step('Bild aus der Zwischenablage wird Anhang', async () => {
	await clear(); await p.keyboard.type('Bild: ');
	const send = (n) => p.evaluate(async (name) => {
		const c = document.createElement('canvas'); c.width = 120; c.height = 60; const g = c.getContext('2d'); g.fillStyle = '#a02833'; g.fillRect(0, 0, 120, 60);
		const blob = await new Promise((r) => c.toBlob(r, 'image/png')); const t = new DataTransfer(); t.items.add(new File([blob], name, { type: 'image/png' }));
		document.querySelector('.khe-content').dispatchEvent(new ClipboardEvent('paste', { clipboardData: t, bubbles: true, cancelable: true }));
	}, n);
	await send('eins.png'); await p.waitForSelector('.khe-attachment', { timeout: 8000 });
	await p.keyboard.type(' und '); await send('zwei.png'); await p.waitForFunction(() => document.querySelectorAll('.khe-attachment').length === 2, null, { timeout: 8000 });
	assert.equal(await val(), 'Bild: [attachment=1]eins.png[/attachment] und [attachment=0]zwei.png[/attachment]');
	await shot('anhang');
	await p.click('#attach-panel-tab a'); await p.locator('#file-list .file-delete:visible').first().click(); await p.waitForFunction(() => document.querySelectorAll('.khe-attachment').length === 1);
	assert.equal(await val(), 'Bild: [attachment=0]eins.png[/attachment] und ');
});
await step('Absenden und Darstellung im Thema, dann bearbeiten', async () => {
	await p.evaluate(() => { document.querySelector('#message').value = '[h2]Lösung[/h2]\nMit [s]Neustart[/s] Update.\n[code=bash]apt upgrade # los[/code]\n[spoiler=Log]viel Text[/spoiler]\n[table][tr][th]A[/th][/tr][tr][td]1[/td][/tr][/table]'; });
	await p.locator('.khe-content p').last().click(); await p.keyboard.press('Control+End'); await p.keyboard.type('Danke :)'); 
	await p.click('input[name=post]'); await p.waitForLoadState(); await p.waitForSelector('.khe-h2');
	const post = p.locator('.post', { has: p.locator('.khe-h2') }).last();
	assert.equal(await post.locator('s').textContent(), 'Neustart'); assert.equal(await post.locator('details summary').textContent(), 'Log'); assert.equal(await post.locator('.khe-table th').textContent(), 'A');
	await p.waitForSelector('.codebox .hljs-comment'); assert.equal(await post.locator('img.smilies').count(), 1);
	await post.scrollIntoViewIfNeeded(); await shot('beitrag');
	const edit = await post.locator('a[href*="mode=edit"]').first().getAttribute('href'); await p.goto(new URL(edit, BASE).href);
	assert.ok(await p.isVisible('.khe-content h2')); assert.match(await val(), /Danke :\)$/);
});
await step('Schnellantwort', async () => {
	await p.goto(BASE + 'viewtopic.php?t=' + TOPIC); assert.ok(await p.isVisible('#qr_postform .khe-content'));
	await p.click('.khe-content'); await btn('Kursiv').click(); await p.keyboard.type('schnell'); assert.equal(await val(), '[i]schnell[/i]');
	await p.locator('#qr_postform').scrollIntoViewIfNeeded(); await shot('schnellantwort');
	await p.click('#qr_full_editor'); await p.waitForLoadState(); assert.equal(await p.locator('.khe-content em').textContent(), 'schnell');
});
await step('Private Nachricht und Signatur', async () => {
	await p.goto(BASE + 'ucp.php?i=pm&mode=compose'); assert.ok(await p.isVisible('.khe-content')); await shot('pn');
	await p.goto(BASE + 'ucp.php?i=ucp_profile&mode=signature'); assert.ok(await p.isVisible('.khe-content')); await p.click('.khe-content'); await p.keyboard.type('Sig'); assert.equal(await val(), 'Sig');
});
await step('BBCode ausschalten führt zum Quelltext', async () => {
	await p.goto(reply); await p.check('input[name=disable_bbcode]'); assert.ok(await p.isVisible('#message')); assert.ok(!(await p.isVisible('.khe-back')));
});
await step('Tastatur: Leiste mit Pfeiltasten, Esc schließt', async () => {
	await p.goto(reply); await p.locator('.khe-bar .khe-btn').first().focus(); await p.keyboard.press('ArrowRight');
	assert.equal(await p.evaluate(() => document.activeElement.getAttribute('aria-label')), 'Fett');
	await btn('Link').focus(); await p.keyboard.press('Enter'); assert.equal(await p.evaluate(() => document.activeElement.id), 'khe-url');
	await p.keyboard.press('Escape'); assert.equal(await p.locator('.khe-pop').count(), 0); assert.equal(await p.evaluate(() => document.activeElement.getAttribute('aria-label')), 'Link');
});
console.log(`\n${ok} bestanden, ${bad} fehlgeschlagen`, errors.length ? '\nSkript-/Ladefehler: ' + [...new Set(errors)].join('\n') : '');
await b.close();
process.exit(bad || errors.length ? 1 : 0);
