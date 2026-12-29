// Prüft Modern Admin in einem laufenden Testforum (verändert dort Daten!):
// BASE=http://localhost:8099/ FORUM_USER=… FORUM_PASS=… node tests/admin.mjs [Gruppe 1-7] [Bilderordner]
// 1 = alle Seiten breit, 2 = alle Seiten schmal, 3 = Suche und Menüs, 4 = Formulare, 5 = Listen, 6/7 = zweite Hälfte von 1/2
// Die Gruppen sind unabhängig und können gleichzeitig laufen, außer 4 mit 4 und 5 mit 5.
import { createRequire } from 'node:module';
import assert from 'node:assert/strict';
const { chromium } = createRequire('/')('playwright');
const { BASE = 'http://localhost:8099/', FORUM_USER = 'admin', FORUM_PASS } = process.env;
const only = +process.argv[2] || 0;
const out = process.argv[3];
const b = await chromium.launch();
const ctx = await b.newContext({ viewport: { width: 1440, height: 1000 } });
const p = await ctx.newPage(); p.setDefaultTimeout(8000);
const errors = new Set();
p.on('pageerror', (e) => errors.add(e.message + ' @ ' + p.url().replace(/sid=\w+&?/, '')));
p.on('response', (r) => r.status() > 399 && errors.add(r.status() + ' ' + r.url()));
let ok = 0, bad = 0, group = 0;
const step = async (name, f) => { if (only && only !== group) return; try { await f(); ok++; console.log('ok   ' + name); } catch (e) { bad++; console.log('FEHLER ' + name + '\n     ' + String(e.message).split('\n').slice(0, 9).join('\n     ')); } };
await p.goto(BASE + 'ucp.php?mode=login'); await p.fill('#username', FORUM_USER); await p.fill('#password', FORUM_PASS); await p.waitForTimeout(1000); await p.click('input[name=login]'); await p.waitForLoadState();
await p.goto(BASE + 'index.php'); await p.goto(new URL(await p.getAttribute('a[href*="adm/index.php"]', 'href'), BASE).href);
await p.waitForTimeout(1000); await p.fill('input[type=password]', FORUM_PASS); await p.click('input[name=login]'); await p.waitForURL(/adm\/index/);
const sid = new URL(p.url()).searchParams.get('sid');
const go = (q) => p.goto(`${BASE}adm/index.php?sid=${sid}&${q}`);
const crawl = async (width, half) => {
	await p.setViewportSize({ width, height: 900 });
	const urls = await p.$$eval('.ma-nav a:not([data-duplicate])', (a) => [...new Set(a.map((x) => x.href))]);
	const problems = [];
	for (const u of urls.filter((_, i) => i % 2 === half)) {
		await p.goto(u, { waitUntil: 'load' });
		const r = await p.evaluate(() => ({ over: document.documentElement.scrollWidth - innerWidth, h1: !!document.querySelector('#main h1, #main .errorbox, #main .successbox, #main .phpinfo'), key: [...document.querySelectorAll('.ma-side,.ma-top,#main h1')].some((n) => /\bMA_[A-Z]/.test(n.textContent)), wide: [...document.querySelectorAll('#main *')].filter((n) => n.getBoundingClientRect().right > innerWidth + 1 && !n.closest('.ma-scroll,.tablewrap')).slice(0, 2).map((n) => n.tagName + '.' + n.className) }));
		const n = u.replace(/.*?&/, '');
		if (r.over > 0 || r.wide.length || !r.h1 || r.key) problems.push(n + ' ' + JSON.stringify(r));
		if (out) await p.screenshot({ path: `${out}/${width}-${n.replace(/\W+/g, '_')}.png` });
	}
	console.log(`     ${urls.filter((_, i) => i % 2 === half).length} von ${urls.length} Seiten`);
	assert.deepEqual(problems, []);
};
group = 1; await step('Alle Seiten, breit', () => crawl(1440, 0));
group = 6; await step('Übrige Seiten, breit', () => crawl(1440, 1));
group = 2; await step('Alle Seiten, Handy', () => crawl(390, 0));
group = 7; await step('Übrige Seiten, Handy', () => crawl(390, 1));
group = 3;
await step('Suche öffnet mit Strg+K und findet Seite', async () => {
	await go('i=acp_main'); await p.keyboard.press('Control+k'); await p.keyboard.type('bbcod');
	assert.match(await p.textContent('#ma-results li[aria-selected=true] span'), /BBCode/); await p.keyboard.press('Enter'); await p.waitForURL(/acp_bbcodes/);
});
await step('Suche springt zu einzelner Einstellung', async () => {
	await p.click('.ma-search-btn'); await p.keyboard.type('site desc'); await p.keyboard.press('Enter'); await p.waitForURL(/#ma-site_desc/);
	await p.waitForSelector('dl.is-target #site_desc'); assert.equal(await p.evaluate(() => document.activeElement.id), 'site_desc');
	await p.keyboard.press('Control+k'); await p.keyboard.type('disable board'); await p.keyboard.press('Enter'); await p.waitForSelector('dl.is-target .ma-switch');
});
await step('Suche öffnet Benutzer, Leerfall', async () => {
	await p.keyboard.press('Control+k'); await p.keyboard.type('tuxlinde'); await p.keyboard.press('Enter'); await p.waitForURL(/username=tuxlinde/); assert.match(await p.textContent('#main h1'), /tuxlinde/);
	await p.keyboard.press('Control+k'); await p.keyboard.press('Escape'); assert.ok(!(await p.isVisible('.ma-find')));
});
await step('Bereiche klappen ohne Neuladen auf, nur einer offen', async () => {
	await go('i=acp_main'); await p.evaluate(() => { window.same = 1; }); await p.locator('.ma-nav summary').nth(3).click();
	assert.equal(await p.locator('.ma-nav details[open]').count(), 1); assert.equal(await p.evaluate(() => window.same), 1);
	assert.equal(await p.locator('.ma-nav > details').count() >= 8, true);
});
await step('Hell/dunkel bleibt nach Neuladen', async () => {
	await p.click('.ma-user summary'); await p.check('[name=ma_theme][value=dark]'); await p.reload();
	assert.equal(await p.evaluate(() => getComputedStyle(document.body).backgroundColor), 'rgb(20, 23, 24)');
	await p.click('.ma-user summary'); await p.check('[name=ma_theme][value=auto]'); await p.keyboard.press('Escape'); assert.equal(await p.locator('.ma-user[open]').count(), 0);
});
await step('Handy: Menü als Schublade', async () => {
	await p.setViewportSize({ width: 390, height: 844 }); await go('i=acp_main'); assert.ok(!(await p.isVisible('.ma-side')));
	await p.click('.ma-side-open'); await p.waitForTimeout(300); assert.ok(await p.isVisible('.ma-side')); await p.keyboard.press('Escape'); await p.waitForTimeout(300); assert.ok(!(await p.isVisible('.ma-side')));
	await p.setViewportSize({ width: 1440, height: 1000 });
});
// phpBB weist Formulare ab, die in derselben Sekunde abgeschickt werden, in der sie geladen wurden
group = 4;
const val = (n) => p.evaluate((x) => { const e = [...document.getElementsByName(x)]; return e[0].type === 'radio' ? e.find((r) => r.checked).value : e[0].value; }, n);
await step('Schalter, Speicherleiste, Verwerfen, Speichern', async () => {
	const load = async () => { await go('i=acp_board&mode=features'); await p.waitForTimeout(1100); };
	await load(); const name = await p.evaluate(() => document.querySelector('.ma-switch').closest('dd').querySelector('input').name); const before = await val(name);
	assert.ok(!(await p.isVisible('.ma-save'))); await p.locator('.ma-switch').first().click(); assert.notEqual(await val(name), before); await p.waitForSelector('.ma-save:visible');
	if (out) await p.screenshot({ path: out + '/speichern.png' });
	await p.click('.ma-save .button2'); await p.waitForSelector('.ma-save', { state: 'hidden' }); assert.equal(await val(name), before); assert.equal(await p.locator('.ma-switch').first().getAttribute('aria-checked'), String(before === '1'));
	for (const want of [before === '1' ? '0' : '1', before]) { await p.locator('.ma-switch').first().click(); await p.click('.ma-save .button1'); await p.waitForSelector('.successbox'); await load(); assert.equal(await val(name), want); }
});
await step('Beschriftung schaltet um, Tastatur', async () => {
	const sw = p.locator('.ma-switch').first(); const a = await sw.getAttribute('aria-checked'); await p.locator('dl', { has: sw }).first().locator('dt label').click(); assert.notEqual(await sw.getAttribute('aria-checked'), a);
	await sw.focus(); await p.keyboard.press('Space'); assert.equal(await sw.getAttribute('aria-checked'), a);
});
await step('Warnung beim Verlassen nur bei Änderungen', async () => {
	let warned = 0; const h = (d) => { if (d.type() === 'beforeunload') warned++; d.accept().catch(() => {}); }; p.on('dialog', h);
	await go('i=acp_board&mode=settings'); await p.waitForTimeout(1100); await go('i=acp_board&mode=settings'); assert.equal(warned, 0);
	await p.waitForTimeout(1100); await p.fill('#site_desc', 'x'); await p.waitForSelector('.ma-save:visible'); await go('i=acp_main'); assert.equal(warned, 1); p.off('dialog', h);
});
await step('Akzentfarbe wirkt und bleibt lesbar', async () => {
	const set = async (c) => { await go('i=acp_board&mode=settings'); await p.waitForTimeout(1100); await p.fill('#modern_acp_accent', c); await p.click('.ma-save .button1'); await p.waitForSelector('.successbox'); await go('i=acp_main'); return p.evaluate(() => getComputedStyle(document.querySelector('.ma-nav [aria-current]')).backgroundColor); };
	const yellow = await set('#ffe600'); assert.notEqual(yellow, 'rgb(255, 230, 0)'); console.log('     Gelb wird zu ' + yellow); assert.equal(await set('#0b6e4f'), 'rgb(11, 110, 79)');
});
group = 5;
const order = () => p.$$eval('table.forums .forum-desc strong', (n) => n.map((x) => x.textContent.trim()));
await step('Foren ziehen, Reihenfolge bleibt', async () => {
	await go('i=acp_forums&mode=manage&icat=7'); const a = await order(); const g = p.locator('.ma-grip');
	const drag = async (from, to) => { const f = await g.nth(from).boundingBox(); const t = await g.nth(to).boundingBox(); await p.mouse.move(f.x + 10, f.y + 10); await p.mouse.down(); await p.mouse.move(f.x + 10, (f.y + t.y) / 2, { steps: 6 }); await p.mouse.move(t.x + 10, t.y + (to > from ? 40 : -5), { steps: 6 }); await p.mouse.up(); await p.waitForSelector('.ma-status.is-on'); await p.waitForFunction(() => !document.body.classList.contains('is-busy')); };
	await drag(0, 2); const want = [a[1], a[2], a[0]]; assert.deepEqual(await order(), want); await p.reload(); assert.deepEqual(await order(), want);
	await drag(2, 0); await p.reload(); assert.deepEqual(await order(), a);
});
await step('Reihenfolge per Tastatur und über das Menü', async () => {
	const a = await order(); await p.locator('.ma-grip').first().focus(); await p.keyboard.press('ArrowDown'); await p.waitForSelector('.ma-status.is-on'); await p.reload(); assert.deepEqual(await order(), [a[1], a[0], a[2]]);
	await p.locator('.ma-more summary').nth(1).click(); if (out) await p.screenshot({ path: out + '/aktionen.png' });
	await p.locator('.ma-more[open] a[data-ajax=row_up]').click(); await p.waitForTimeout(1200); await p.reload(); assert.deepEqual(await order(), a);
});
await step('Löschen fragt nach, Abbrechen lässt alles', async () => {
	await go('i=acp_bbcodes&mode=bbcodes'); const n = await p.locator('#main tbody tr').count(); const more = p.locator('.ma-acts').first(); const del = more.locator('a.is-danger');
	if (!(await del.isVisible())) await more.locator('summary').click(); await del.click(); await p.waitForSelector('#phpbb_confirm:visible'); if (out) await p.screenshot({ path: out + '/dialog.png' });
	await p.click('#phpbb_confirm input[name=cancel]'); await p.waitForTimeout(600); assert.equal(await p.locator('#main tbody tr').count(), n);
});
await step('Rechte: Rolle wählen, erweiterte Rechte, speichern', async () => {
	await go('i=acp_permissions&mode=setting_forum_local&forum_id[]=2&group_id[]=5'); await p.click('.roles-options > span'); assert.ok(await p.evaluate(() => { const li = document.querySelectorAll('.roles-options li')[2]; const r = li.getBoundingClientRect(); return li.contains(document.elementFromPoint(r.x + 20, r.y + r.height / 2)); }), 'Rollenliste verdeckt'); if (out) await p.screenshot({ path: out + '/rollen.png' }); await p.keyboard.press('Escape'); await p.mouse.click(900, 950);
	await p.click('.permissions-switch > a'); assert.ok(await p.isVisible('.permissions-panel')); if (out) await p.screenshot({ path: out + '/rechte.png', fullPage: true });
	await p.locator('.permissions-category a').nth(1).click(); assert.equal(await p.locator('.permissions-panel:visible').count(), 1);
	await p.click('input[name^="action[apply_all"]'); await p.waitForSelector('#phpbb_alert:visible, .successbox');
});
console.log(`${ok} bestanden, ${bad} fehlgeschlagen` + (errors.size ? '\nSkript-/Ladefehler:\n' + [...errors].join('\n') : ''));
await b.close(); process.exit(bad || errors.size ? 1 : 0);
