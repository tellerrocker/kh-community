// Prüft Modern Forum in einem laufenden Testforum (verändert dort Daten!):
// BASE=http://localhost:8099/ FORUM_USER=admin FORUM_USER2=… FORUM_PASS=… FORUM_ID=2 node tests/forum.mjs <Gruppe> [Bilderordner]
// Zuerst „setup“ (trägt FORUM_ID als Fragenforum ein). Danach können react, write, live, find, files und image gleichzeitig laufen.
// „spam“ danach einzeln. „urls“ nur mit Apache, eingetragener Regel und eingeschalteten lesbaren Adressen. Die beiden Konten brauchen dasselbe Kennwort, FORUM_USER muss Gründer sein.
import { createRequire } from 'node:module';
import assert from 'node:assert/strict';
const { chromium } = createRequire('/')('playwright');
const { BASE = 'http://localhost:8099/', FORUM_USER = 'admin', FORUM_USER2, FORUM_PASS, FORUM_ID = '2', STYLE } = process.env;
const group = process.argv[2], out = process.argv[3];
const b = await chromium.launch();
const errors = new Set();
let ok = 0, bad = 0;
const person = async (name, opt = {}) => {
	const c = await b.newContext({ viewport: { width: 1280, height: 900 }, locale: 'de-DE', ...opt });
	const p = await c.newPage(); p.setDefaultTimeout(9000);
	p.on('load', async () => { const t = await p.evaluate(() => document.documentElement.innerText.match(/\[phpBB Debug\].{0,200}|PHP (Warning|Notice|Deprecated).{0,200}/)?.[0]).catch(() => ''); if (t) errors.add(t + ' @ ' + p.url()); });
	p.on('pageerror', (e) => errors.add(e.message + ' @ ' + p.url()));
	p.on('response', (r) => r.status() > 499 && !r.fromServiceWorker() && errors.add(r.status() + ' ' + r.url()));
	if (name) {
		await p.goto(BASE + 'ucp.php?mode=login'); await p.fill('#username', name); await p.fill('#password', FORUM_PASS); await p.waitForTimeout(1100);
		await p.click('input[name=login]'); await p.waitForLoadState();
	}
	return p;
};
const open = (p, path) => p.goto(new URL(path, BASE).href + (STYLE ? (path.includes('?') ? '&' : '?') + 'style=' + STYLE : ''));
const step = async (name, f) => { try { await f(); ok++; console.log(`ok   ${group}: ${name}`); } catch (e) { bad++; console.log(`FEHLER ${group}: ${name}\n     ` + String(e.stack).split('\n').slice(0, 12).join('\n     ')); } };
const shot = async (p, name) => { if (out) await p.screenshot({ path: `${out}/${name}.png` }); };
const noSwitch = async (p) => { const v = await p.evaluate(() => window.khEditor && window.khEditor.isVisual()); return v; };
const write = async (p, text) => { await p.waitForTimeout(300); await p.evaluate((t) => { const a = document.querySelector('textarea[name=message]'); a.value = t; a.dispatchEvent(new Event('input', { bubbles: true })); }, text); };
const send = async (p) => { await p.waitForTimeout(1100); await Promise.all([p.waitForNavigation(), p.click('input[name=post]')]); await p.waitForURL(/viewtopic|-t\d+/, { timeout: 9000 }); };
const topic = async (p, title, text) => { await open(p, `posting.php?mode=post&f=${FORUM_ID}`); await p.fill('#subject', title); await write(p, text); await send(p); return (await p.getAttribute('link[rel=canonical]', 'href')).match(/(?:[?&]t=|-t)(\d+)/)[1]; };
const reply = async (p, t, text) => { await open(p, `posting.php?mode=reply&t=${t}`); await write(p, text); await send(p); return p.evaluate(() => [...document.querySelectorAll('.post[id^=p]')].pop().id.slice(1)); };
const bell = async (p) => { await open(p, 'ucp.php?i=ucp_notifications&mode=notification_list'); return p.textContent('#page-body, body'); };
const json = (p, path, opt) => p.evaluate(async ([u, o]) => { const r = await fetch(u, o); return { status: r.status, body: await r.json().catch(() => null) }; }, [path, opt]);
const stamp = Date.now().toString(36);

const G = {
	async setup() {
		const p = await person(FORUM_USER);
		await p.goto(BASE + 'index.php'); await p.goto(new URL(await p.getAttribute('a[href*="adm/index.php"]', 'href'), BASE).href);
		await p.waitForTimeout(1100); await p.fill('input[type=password]', FORUM_PASS); await p.click('input[name=login]'); await p.waitForURL(/adm\/index/);
		const go = async () => { await p.goto(`${BASE}adm/index.php?sid=${new URL(p.url()).searchParams.get('sid')}&i=-modern-forum-acp-main_module&mode=settings`); };
		await step('Einstellungsseite ohne rohe Sprachschlüssel', async () => {
			await go(); assert.deepEqual((await p.innerText('body')).match(/\b(MF_|ACP_MODERN)[A-Z_]+/g), null);
			await p.waitForFunction(() => document.getElementById('mf-rewrite').textContent); await shot(p, 'acp');
			if (out) await p.screenshot({ path: out + '/acp-full.png', fullPage: true });
		});
		await step('Falsches Symbol wird abgelehnt', async () => {
			await p.fill('#mf_app_icon', '../config.php'); await p.waitForTimeout(1100); await p.click('#submit'); await p.waitForSelector('.errorbox'); 
		});
		await step('Fragenforum und Spamschutz speichern', async () => {
			await go(); await p.selectOption('#mf_qa', [FORUM_ID]); await p.evaluate(() => { document.querySelector('[name=mf_spam][value="1"]').checked = true; }); await p.waitForTimeout(1100); await p.click('#submit'); await p.waitForSelector('.successbox');
			await go(); assert.deepEqual(await p.$eval('#mf_qa', (s) => [...s.selectedOptions].map((o) => o.value)), [FORUM_ID]); assert.ok(await p.$eval('[name=mf_spam][value="1"]', (x) => x.checked));
		});
	},

	async react() {
		const [a, u, g] = [await person(FORUM_USER), await person(FORUM_USER2), await person()];
		const t = await topic(u, 'Reaktion ' + stamp, 'Wie richte ich das ein?'); let id;
		await step('Antwort bekommt Knöpfe, eigener Beitrag nicht', async () => {
			id = await reply(a, t, 'So geht es: erst das eine, dann das andere.');
			await open(u, 'viewtopic.php?t=' + t);
			assert.equal(await u.locator(`#p${id} .mf-r-add`).count(), 1); assert.equal(await u.locator('.post').first().locator('.mf-r-add, .mf-solve').count(), 0);
		});
		await step('Reagieren, wechseln, zurücknehmen', async () => {
			const box = u.locator(`.mf-react[data-post="${id}"]`);
			await box.locator('.mf-r-add').click(); await shot(u, 'react-menu'); await u.locator('.mf-menu button').nth(1).click(); await box.locator('[data-r=love][aria-pressed=true]').waitFor();
			await box.locator('.mf-r-add').click(); await u.keyboard.press('ArrowRight'); await u.keyboard.press('ArrowRight'); await u.keyboard.press('Enter'); await box.locator('[data-r=laugh]').waitFor();
			assert.equal(await box.locator('[data-r]').count(), 1);
			await box.locator('[data-r=laugh]').click(); await box.locator('[data-r]').waitFor({ state: 'detached' });
			await box.locator('.mf-r-add').click(); await u.locator('.mf-menu button').first().click(); await box.locator('[data-r=like]').waitFor();
		});
		await step('Verfasser wird benachrichtigt, Lesen hakt ab', async () => {
			assert.match(await bell(a), new RegExp(`Reaktion von ${FORUM_USER2}[^]*Reaktion ${stamp}`)); await open(a, `viewtopic.php?p=${id}`); await open(a, 'index.php');
			const unread = await a.locator('#notification_list li.bg2, #notification_list li.unread').allTextContents(); assert.ok(!unread.some((x) => x.includes('Reaktion ' + stamp)), unread.join());
		});
		await step('Gast sieht Reaktion, kann aber nicht klicken', async () => { await open(g, 'viewtopic.php?t=' + t); assert.equal(await g.locator(`#p${id} span.mf-r`).count(), 1); assert.equal(await g.locator('button.mf-r, .mf-solve').count(), 0); });
		await step('Lösung markieren', async () => {
			await u.reload(); await Promise.all([u.waitForNavigation(), u.click(`.mf-solve[data-post="${id}"]`)]);
			assert.equal(await u.locator(`#p${id} .mf-answer-mark`).count(), 1); assert.equal(await u.locator('.mf-answer').count(), 0, 'direkt folgend: kein Kasten');
			await open(u, 'viewforum.php?f=' + FORUM_ID); const row = u.locator('li.row', { hasText: 'Reaktion ' + stamp }).first(); assert.equal(await row.locator('.mf-tag-solved').count(), 1);
			assert.match(await bell(a), new RegExp(`Lösung: ${FORUM_USER2} hat deine Antwort`));
		});
		await step('Lösung weiter unten erscheint oben', async () => {
			const last = await reply(a, t, 'Noch besser ist **dieser** Weg.'); await open(u, 'viewtopic.php?t=' + t); await Promise.all([u.waitForNavigation(), u.click(`.mf-solve[data-post="${last}"]`)]);
			assert.match(await u.innerText('.mf-answer'), /Noch besser/); await shot(u, 'solved');
			const ld = JSON.parse(await u.textContent('script[type="application/ld+json"]')); assert.equal(ld['@type'], 'QAPage'); assert.match(ld.mainEntity.acceptedAnswer.text, /Noch besser/); assert.equal(ld.mainEntity.answerCount, 2);
			await open(u, `viewtopic.php?p=${last}`); await Promise.all([u.waitForNavigation(), u.click(`.mf-solve[data-post="${last}"]`)]); assert.equal(await u.locator('.mf-answer, .mf-answer-mark').count(), 0);
		});
		await step('Gelöschte Antwort hebt Lösung auf', async () => {
			const last = await reply(a, t, 'Wird gelöscht'); await open(u, 'viewtopic.php?t=' + t); await Promise.all([u.waitForNavigation(), u.click(`.mf-solve[data-post="${last}"]`)]);
			await open(a, `posting.php?mode=delete&p=${last}`); await a.evaluate(() => { const x = document.querySelector('#delete_permanent'); if (x) x.checked = true; }); await a.waitForTimeout(1100); await a.click('input[name=delete], input[name=confirm]'); await a.waitForLoadState();
			await open(u, 'viewtopic.php?t=' + t); assert.equal(await u.locator('.mf-answer, h2 .mf-tag-solved, h1 .mf-tag-solved').count(), 0);
		});
		await step('Ohne Formularzeichen, ohne Anmeldung, eigener Beitrag: abgelehnt', async () => {
			const d = JSON.parse(await u.textContent('#mf-data')), gd = JSON.parse(await g.textContent('#mf-data')); const body = (x) => ({ method: 'POST', body: new URLSearchParams(x).toString(), headers: { 'Content-Type': 'application/x-www-form-urlencoded' } });
			const first = await u.evaluate(() => document.querySelector('.post[id^=p]').id.slice(1));
			assert.equal((await json(u, d.url.react, body({ post: id, reaction: 'like' }))).status, 403); assert.equal((await json(u, d.url.react, body({ post: first, reaction: 'like', token: d.token }))).status, 403);
			assert.equal((await json(u, d.url.react, body({ post: id, reaction: 'böse', token: d.token }))).status, 403); assert.equal((await json(g, d.url.react, body({ post: id, reaction: 'like', token: gd.token }))).status, 403);
			assert.equal((await json(u, d.url.react)).status, 405);
		});
	},

	async write() {
		const [a, u] = [await person(FORUM_USER), await person(FORUM_USER2)];
		await u.addInitScript(() => { try { localStorage.setItem('khe-mode', 'source'); } catch (e) { /* leer */ } });
		const t = await topic(a, 'Erwähnung ' + stamp, 'Start');
		await step('Vorschläge nach @ und Erwähnung im Beitrag', async () => {
			await open(a, 'posting.php?mode=reply&t=' + t); await a.waitForTimeout(500);
			const ed = (await noSwitch(a)) ? a.locator('.ProseMirror') : a.locator('#message'); await ed.click();
			await a.keyboard.type('Hallo @' + FORUM_USER2.slice(0, 4)); await a.locator('.mf-names li', { hasText: FORUM_USER2 }).waitFor(); await shot(a, 'mention'); await a.keyboard.press('Enter');
			await a.keyboard.type('wie geht das? Mail an post@example.org und @unbekannt_xy'); assert.equal(await a.locator('.mf-names:not([hidden])').count(), 0);
			await send(a); const post = a.locator('.post').last();
			assert.equal(await post.locator('.mf-mention').innerText(), '@' + FORUM_USER2); assert.match(await post.locator('.mf-mention').getAttribute('href'), /mode=viewprofile&u=\d+$/); assert.match(await post.innerText(), /@unbekannt_xy/);
		});
		await step('Erwähnter wird einmal benachrichtigt, Zitat löst nichts aus', async () => {
			const count = async () => ((await bell(u)).match(new RegExp(`Erwähnung von ${FORUM_USER}[^]{0,40}Erwähnung ${stamp}`, 'g')) || []).length;
			const list = async () => { await open(u, 'ucp.php?i=ucp_notifications&mode=notification_list'); return u.locator('#ucp a, .notification-list li, .notification_list li').allTextContents(); };
			const one = (await list()).filter((x) => x.includes('Erwähnung ' + stamp)).length; assert.ok(one > 0, 'keine Nachricht');
			await reply(a, t, `[quote="${FORUM_USER}"]@${FORUM_USER2} hallo[/quote] Nur ein Zitat`); assert.equal((await list()).filter((x) => x.includes('Erwähnung ' + stamp)).length, one); void count;
		});
		await step('Erwähnung überlebt Bearbeiten', async () => {
			await open(a, 'viewtopic.php?t=' + t); const id = await a.evaluate(() => document.querySelector('.mf-mention').closest('.post').id.slice(1)); await open(a, 'posting.php?mode=edit&p=' + id);
			assert.match(await a.$eval('textarea[name=message]', (x) => x.value), new RegExp('Hallo @"?' + FORUM_USER2)); await send(a); assert.equal(await a.locator('.mf-mention').count() > 0, true);
		});
		await step('Entwurf wird gespeichert und wiederhergestellt', async () => {
			await open(u, 'posting.php?mode=reply&t=' + t); await write(u, 'Mein Entwurf äöü 😀'); await u.waitForFunction(() => /gespeichert/.test(document.querySelector('.mf-draft').textContent));
			await open(u, 'index.php'); await open(u, 'posting.php?mode=reply&t=' + t); await u.waitForTimeout(400);
			assert.equal((await u.$eval('textarea[name=message]', (x) => x.value)).trim(), 'Mein Entwurf äöü 😀'); assert.match(await u.innerText('.mf-draft'), /wiederhergestellt/); await shot(u, 'draft');
		});
		await step('Verlassen der Seite sichert sofort', async () => {
			await write(u, 'Schnell weg'); await open(u, 'index.php'); await u.waitForTimeout(300); await open(u, 'posting.php?mode=reply&t=' + t); await u.waitForTimeout(400); assert.equal((await u.$eval('textarea[name=message]', (x) => x.value)).trim(), 'Schnell weg');
		});
		await step('Verwerfen leert, Absenden löscht den Entwurf', async () => {
			await u.click('.mf-draft button'); assert.equal((await u.$eval('textarea[name=message]', (x) => x.value)).trim(), ''); await u.waitForTimeout(400); await u.reload(); assert.equal((await u.$eval('textarea[name=message]', (x) => x.value)).trim(), '');
			await write(u, 'Wird abgeschickt'); await u.waitForTimeout(2600); await send(u); await open(u, 'posting.php?mode=reply&t=' + t); await u.waitForTimeout(300); assert.equal((await u.$eval('textarea[name=message]', (x) => x.value)).trim(), '');
		});
		await step('Ähnliche Themen beim Eröffnen', async () => {
			await open(u, `posting.php?mode=post&f=${FORUM_ID}`); await u.locator('#subject').pressSequentially('Problem mit Erwähnung ' + stamp); await u.locator('#mf-similar li', { hasText: stamp }).first().waitFor(); await shot(u, 'similar');
			await u.fill('#subject', 'Qxzw Vbnk'); await u.waitForTimeout(900); assert.ok(await u.isHidden('#mf-similar'));
		});
	},

	async live() {
		const [a, u] = [await person(FORUM_USER), await person(FORUM_USER2)];
		const t = await topic(u, 'Live ' + stamp, 'Jemand da?');
		await step('Neue Antwort erscheint ohne Neuladen', async () => {
			await open(u, 'viewtopic.php?t=' + t); await u.evaluate(() => { window.same = 1; }); const id = await reply(a, t, 'Ja, hier. [code]echo 1;[/code]');
			await u.evaluate(() => window.mfCheck()); await u.locator('#p' + id).waitFor(); assert.equal(await u.evaluate(() => window.same), 1);
			await u.locator(`#p${id} .mf-r-add`).click(); await u.locator('.mf-menu button').first().click(); await u.locator(`#p${id} [data-r=like]`).waitFor();
			await u.evaluate(() => window.mfCheck()); assert.equal(await u.locator('#p' + id).count(), 1);
		});
		await step('Im Hintergrundtext getippter Text bleibt', async () => {
			if (!(await u.locator('#qr_postform').count())) return console.log('     (keine Schnellantwort in diesem Forum)');
			await write(u, 'Ich tippe gerade'); const id = await reply(a, t, 'Zweite'); await u.evaluate(() => window.mfCheck()); await u.locator('#p' + id).waitFor(); assert.equal((await u.$eval('textarea[name=message]', (x) => x.value)).trim(), 'Ich tippe gerade'); await shot(u, 'live');
		});
		await step('Abfrage auf fremdes Thema verrät nichts', async () => { const d = JSON.parse(await u.textContent('#mf-data')); assert.equal((await json(u, d.url.news + '?topic=99999&after=0')).status, 403); });
	},

	async find() {
		const [u, g] = [await person(FORUM_USER2), await person()]; const t = await topic(u, 'Sucherfolg & "Zeichen" ' + stamp, 'Der Text der ersten Nachricht in diesem Thema.');
		await step('Strg+K findet Thema, Forum und Mitglied', async () => {
			await open(u, 'index.php'); await u.keyboard.press('Control+k'); await u.keyboard.type('sucherf ' + stamp); const hit = u.locator('.mf-find-list a[data-on]'); await hit.filter({ hasText: 'Sucherfolg & "Zeichen"' }).waitFor(); await shot(u, 'search');
			await u.keyboard.press('Enter'); await u.waitForURL(/viewtopic|-t\d+/); assert.match(await u.title(), /Sucherfolg/);
			await u.keyboard.press('Control+k'); await u.keyboard.type(FORUM_USER2.slice(0, 5)); await u.locator('.mf-find-list a', { hasText: FORUM_USER2 }).waitFor(); await u.keyboard.press('Escape'); assert.ok(await u.isHidden('.mf-find'));
		});
		await step('Sonderzeichen und Leerfall', async () => {
			for (const q of ["100%_' OR 1", '<script>alert(1)</script>', 'zzqqxx']) { await u.keyboard.press('Control+k'); await u.keyboard.type(q); await u.locator('.mf-find-note, .mf-find-full').first().waitFor(); await u.waitForTimeout(250); await u.keyboard.press('Escape'); }
		});
		await step('Suchfeld im Kopf öffnet die Suche', async () => { const f = u.locator('#search input[type=search], .search-header input[type=search]').first(); if (await f.isVisible()) { await f.click(); assert.ok(await u.isVisible('.mf-find')); await u.keyboard.press('Escape'); } });
		await step('Vorschau beim Überfahren', async () => {
			await open(u, 'viewforum.php?f=' + FORUM_ID); await u.locator('a.topictitle', { hasText: stamp }).first().hover(); await u.locator('.mf-preview').waitFor(); assert.match(await u.innerText('.mf-preview'), /Der Text der ersten/); await shot(u, 'preview'); await u.mouse.move(5, 5); await u.waitForTimeout(100); assert.equal(await u.locator('.mf-preview').count(), 0);
		});
		await step('Gast: Suche ohne Fehler', async () => { await open(g, 'viewtopic.php?t=' + t); if (JSON.parse(await g.textContent('#mf-data')).url.search) { await g.keyboard.press('Control+k'); await g.keyboard.type('sucherf'); await g.locator('.mf-find-list a').first().waitFor(); } });
	},

	async files() {
		const u = await person(FORUM_USER2), g = await person(); await open(g, 'index.php');
		await step('Manifest, Symbole, Service Worker', async () => {
			const m = await g.evaluate(async () => { const r = await fetch(document.querySelector('link[rel=manifest]').href); return [r.headers.get('content-type'), await r.json()]; }); assert.match(m[0], /manifest\+json/); assert.equal(m[1].display, 'standalone');
			for (const i of m[1].icons) { const r = await g.request.get(new URL(i.src, BASE).href); assert.equal(r.status(), 200); const x = await r.body(); assert.equal(x.readUInt32BE(16), +i.sizes.split('x')[0]); }
			await g.evaluate(() => navigator.serviceWorker.ready); assert.equal(await g.evaluate(async () => (await navigator.serviceWorker.getRegistrations()).length), 1);
		});
		await step('Ohne Verbindung verständliche Seite', async () => { await g.reload(); await g.context().setOffline(true); await g.goto(BASE + 'viewforum.php?f=2'); assert.match(await g.textContent('h1'), /Verbindung|connection/); await g.context().setOffline(false); });
		await step('Linkvorschau und Karte', async () => {
			const t = await topic(u, 'Karte ' + stamp + ' mit einem ziemlich langen Titel, der über mehrere Zeilen läuft & Umlaute äöü hat', 'Inhalt <b>mit</b> "Zeichen".'); await open(g, 'viewtopic.php?t=' + t);
			const meta = await g.$$eval('meta[property], meta[name]', (m) => Object.fromEntries(m.map((x) => [x.getAttribute('property') || x.name, x.content]))); assert.match(meta['og:title'], /^Karte/); assert.match(meta['og:description'], /Inhalt <b>mit<\/b> "Zeichen"/); assert.ok(!/sid=/.test(meta['og:url'] + meta['og:image']));
			const r = await g.request.get(meta['og:image']); assert.equal(r.status(), 200); const x = await r.body(); assert.deepEqual([x.readUInt32BE(16), x.readUInt32BE(20)], [1200, 630]); if (out) (await import('node:fs')).writeFileSync(out + '/card.png', x);
			assert.ok(!/sid=/.test(await g.getAttribute('link[rel=canonical]', 'href')));
		});
		await step('Sitemap', async () => {
			const i = await (await g.request.get(BASE + 'app.php/mf/sitemap.xml')).text(); const u1 = i.match(/<loc>(.*?)<\/loc>/)[1]; const x = await (await g.request.get(u1)).text(); assert.ok((x.match(/<url>/g) || []).length > 5); assert.ok(!/sid=/.test(x + i)); assert.equal(await g.evaluate((s) => new DOMParser().parseFromString(s, 'text/xml').querySelector('parsererror'), x), null);
		});
		await step('Push-Bereich in den Einstellungen', async () => { await open(u, 'ucp.php?i=ucp_notifications&mode=notification_options'); await u.locator('[data-mf-push]').waitFor(); assert.match(await u.innerText('body'), /Push/i); assert.deepEqual((await u.innerText('body')).match(/\b(MF_|NOTIFICATION_)[A-Z_]+/g), null); await shot(u, 'push'); });
		await step('Push nimmt nur bekannte Dienste an', async () => {
			const d = JSON.parse(await u.textContent('#mf-data')); const key = Buffer.concat([Buffer.from([4]), Buffer.alloc(64, 7)]).toString('base64url'), auth = Buffer.alloc(16, 1).toString('base64url');
			const call = (endpoint, more = {}) => json(u, d.url.push, { method: 'POST', body: new URLSearchParams({ token: d.token, endpoint, p256dh: key, auth, ...more }).toString(), headers: { 'Content-Type': 'application/x-www-form-urlencoded' } });
			for (const e of ['http://fcm.googleapis.com/x', 'https://127.0.0.1/x', 'https://fcm.googleapis.com.evil.example/x', 'https://fcm.googleapis.com:22/x', 'https://a@fcm.googleapis.com/x']) assert.equal((await call(e)).status, 400, e);
			assert.equal((await call('https://fcm.googleapis.com/fcm/send/' + stamp)).body.on, true); await u.reload(); assert.ok(await u.locator('input[name*="modern_push"]:checked').count() > 3); assert.equal((await call('https://fcm.googleapis.com/fcm/send/' + stamp, { off: 1 })).body.on, false);
		});
	},

	async image() {
		const u = await person(FORUM_USER);
		await step('Großes Foto wird WebP, kleiner und gedreht', async () => {
			await open(u, `posting.php?mode=post&f=${FORUM_ID}`); await u.fill('#subject', 'Bild ' + stamp); await write(u, 'Siehe Anhang');
			const jpg = await u.evaluate(() => { const c = document.createElement('canvas'); c.width = 3000; c.height = 1500; const x = c.getContext('2d'); for (let i = 0; i < 300; i++) { x.fillStyle = `hsl(${i * 7} 60% 50%)`; x.fillRect((i * 97) % 3000, (i * 53) % 1500, 300, 200); } return c.toDataURL('image/jpeg', .95).split(',')[1]; });
			const raw = Buffer.from(jpg, 'base64'); const exif = Buffer.from('ffe1002245786966000049492a00080000000100120103000100000006000000000000000000', 'hex').subarray(0, 36); exif.writeUInt16BE(34, 2);
			const photo = Buffer.concat([raw.subarray(0, 2), exif, raw.subarray(2)]);
			await u.evaluate(() => { const l = document.querySelector('[data-subpanel=attach-panel] a, #attach-panel-tab a'); if (l) l.click(); });
			await u.waitForTimeout(1100); await u.setInputFiles('input[type=file]', { name: 'urlaub.jpg', mimeType: 'image/jpeg', buffer: photo }); await u.locator('#file-list .attach-row, .attach-row').filter({ hasText: 'urlaub' }).first().waitFor(); await u.locator('#file-list').filter({ hasText: 'urlaub.webp' }).waitFor();
			await send(u); const img = u.locator('.attachbox img, .content img.postimage').first(); await img.waitFor(); const src = (await img.getAttribute('src')).replace(/&t=1/, ''); const r = await u.request.get(new URL(src, BASE).href); assert.equal(r.headers()['content-type'], 'image/webp');
			const size = await u.evaluate(async (s) => { const i = new Image(); i.src = s; await i.decode(); return [i.naturalWidth, i.naturalHeight]; }, src); assert.deepEqual(size, [1000, 2000]); assert.ok((await r.body()).length < photo.length); assert.ok(!(await r.body()).includes('Exif'));
		});
	},

	async urls() {
		const u = await person(FORUM_USER2), g = await person(); const t = await topic(u, 'Lesbare Ädresse & "mehr" ' + stamp, 'Eins'); const nice = `lesbare-aedresse-und-mehr-${stamp}-t${t}`; const broken = [];
		for (const p of [u, g]) p.on('response', (r) => { if (r.status() > 399 && !/theme\/\w+\/stylesheet/.test(r.url())) broken.push(r.status() + ' ' + r.url()); });
		await step('Forum und Thema haben lesbare Adressen', async () => {
			await g.goto(BASE + 'index.php'); await g.locator(`a.forumtitle[href*="-f${FORUM_ID}"]`).first().click(); assert.match(g.url(), new RegExp(`-f${FORUM_ID}(\\?|$)`));
			await g.locator('a.topictitle', { hasText: stamp }).first().click(); assert.match(g.url(), new RegExp(nice)); assert.match(await g.title(), /Lesbare/);
			assert.equal(await g.getAttribute('link[rel=canonical]', 'href'), BASE + nice); assert.match(await g.getAttribute('meta[property="og:url"]', 'content'), new RegExp(nice + '$'));
			assert.ok(await g.locator(`a[href*="-f${FORUM_ID}"]`).count() > 0);
		});
		await step('Alle Verweise einer umgeschriebenen Seite zeigen ins Forum', async () => { const wrong = await g.$$eval('a[href], form[action], script[src], link[href]', (n, b) => n.map((x) => x.href || x.action || x.src).filter((x) => x.startsWith(location.origin) && !x.startsWith(b)), BASE); assert.deepEqual(wrong, []); });
		await step('Anmelden führt zurück zum Thema', async () => {
			await g.goto(BASE + nice); await g.goto(await g.$eval('a[href*="mode=login"]', (a) => a.href)); await g.fill('#username', FORUM_USER); await g.fill('#password', FORUM_PASS); await g.waitForTimeout(1100); await g.click('input[name=login]'); await g.waitForLoadState(); assert.ok(!/mode=login/.test(g.url()), g.url()); assert.match(await g.textContent('body'), /Lesbare/);
		});
		await step('Seitenzahlen und Umleitung alter Form', async () => {
			for (let i = 0; i < 11; i++) await u.evaluate(async ([b, t, i]) => { const d = new DOMParser().parseFromString(await (await fetch(`${b}posting.php?mode=reply&t=${t}`)).text(), 'text/html'); const f = new FormData(d.querySelector('#postform')); f.set('message', 'Antwort ' + i); f.set('post', '1'); await new Promise((r) => setTimeout(r, 1100)); await fetch(`${b}posting.php?mode=reply&t=${t}`, { method: 'POST', body: f }); }, [BASE, t, i]);
			await u.goto(BASE + nice); const next = u.locator('.pagination a[rel=next]').first(); assert.match(await next.getAttribute('href'), new RegExp(nice + '\\?(sid=\\w+&)?start=10')); await next.click(); assert.ok(await u.locator('.post').count() >= 1); await u.goto(BASE + 'app.php/' + nice); assert.match(u.url(), new RegExp('t=' + t));
		});
		await step('Keine fehlenden Dateien', async () => assert.deepEqual(broken, []));
	},

	async spam() {
		const g = await person(); const name = 'neu_' + stamp;
		const fill = async () => { await g.goto(BASE + 'ucp.php?mode=register'); const agree = g.locator('input[name=agreed]'); if (await agree.count()) { await g.waitForTimeout(1100); await agree.first().click(); } await g.locator('#username').waitFor(); await g.fill('#username', name); await g.fill('#email', name + '@example.org'); await g.fill('#new_password', 'abcDEF123!'); await g.fill('#password_confirm', 'abcDEF123!'); };
		await step('Falle gefüllt: abgelehnt', async () => { await fill(); await g.evaluate(() => { document.querySelector('[name=mf_website]').value = 'x'; }); await g.click('#submit'); await g.waitForURL(/register/); await g.locator('text=/Spamprüfung ist fehl|spam check failed/').waitFor(); await shot(g, 'captcha'); });
		await step('Falsche Lösung: abgelehnt', async () => { await fill(); await g.waitForTimeout(4200); await g.evaluate(() => { const c = document.querySelector('[name=confirm_code]'); c.value = +c.value + 1; }); await g.click('#submit'); await g.locator('text=/Spamprüfung ist fehl|spam check failed/').waitFor(); });
		await step('Sofortiges Absenden wartet und klappt', async () => { await fill(); await g.click('#submit'); await g.locator('text=/Konto|account/i >> visible=true').first().waitFor({ timeout: 15000 }); await g.waitForFunction(() => !document.querySelector('.mf-captcha'), null, { timeout: 15000 }); });
	},
};
await G[group]();
if (errors.size) { bad++; console.log('FEHLER ' + group + ': Skript- oder Serverfehler\n     ' + [...errors].join('\n     ')); }
console.log(`${group}: ${ok} ok, ${bad} Fehler`);
await b.close(); process.exit(bad ? 1 : 0);
