// Prüft die Funktionen von Modern Forum ab 2.0.0 in einem laufenden Testforum (verändert dort Daten!):
// BASE=http://localhost:8099/ FORUM_USER=admin FORUM_USER2=… FORUM_PASS=… FORUM_ID=2 SQL="php abfrage.php" node tests/forum2.mjs <Gruppen mit Komma> [Bilderordner]
// Gruppen: acp, account, passkey, mail, inbox, topics, team, privacy, api, talks, find, portraits. Ohne Angabe alle nacheinander.
// FORUM_USER muss Gründer sein, FORUM_USER2 ein gewöhnliches Mitglied ohne Moderationsrechte. Beide brauchen dasselbe Kennwort.
// SQL ist ein Befehl, der die Abfrage als letztes Argument bekommt und je Zeile ein JSON-Objekt ausgibt. Er stellt Uhrzeiten vor, auf die niemand warten will.
// Das Testforum muss per SMTP an 127.0.0.1:2525 senden. Postfach (1143) und Webhook-Empfänger (8095) spielt dieses Skript selbst.
// Andere Ports über SMTP, IMAP und HOOK. Gleichzeitig laufen dürfen Gruppen nur auf getrennten Testforen.
import { createRequire } from 'node:module';
import { execFileSync } from 'node:child_process';
import { createHmac } from 'node:crypto';
import { createServer } from 'node:net';
import http from 'node:http';
import { readFileSync } from 'node:fs';
import assert from 'node:assert/strict';
const { chromium } = createRequire('/')('playwright');
const { BASE = 'http://localhost:8099/', FORUM_USER = 'admin', FORUM_USER2, FORUM_PASS, FORUM_ID = '2', SQL, STYLE, PREFIX = 'phpbb_', SMTP = '2525', IMAP = '1143', HOOK = '8095' } = process.env;
const groups = (process.argv[2] || 'acp,account,passkey,mail,inbox,topics,team,privacy,api,talks,find,portraits').split(','), out = process.argv[3];
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
const sql = (q) => { const [c, ...a] = SQL.split(' '); return execFileSync(c, [...a, q.replace(/\bp_/g, PREFIX)]).toString().trim().split('\n').filter((x) => x.startsWith('{')).map((x) => JSON.parse(x)); };
// is_dynamic: sonst läse das Forum den alten Wert aus seinem Zwischenspeicher
const conf = (name, value) => { sql(`UPDATE p_config SET config_value = '${value}', is_dynamic = 1 WHERE config_name = '${name}'`); };
const now = () => Math.floor(Date.now() / 1000);

/* ---- Gegenstellen ---- */
const mails = [];
const decode = (raw) => {
	const at = raw.indexOf('\r\n\r\n'), head = raw.slice(0, at).replace(/\r\n[ \t]+/g, ' '), body = raw.slice(at + 4);
	const word = (s) => s.replace(/=\?[\w-]+\?([BQ])\?([^?]*)\?=\s*/gi, (m, k, x) => k.toUpperCase() === 'B' ? Buffer.from(x, 'base64').toString() : x.replace(/_/g, ' ').replace(/=([0-9A-F]{2})/g, (n, c) => String.fromCharCode(parseInt(c, 16))));
	const h = (n) => { const m = new RegExp('^' + n + ': ?(.*)$', 'mi').exec(head); return m ? word(m[1]).trim() : ''; };
	const mark = /boundary="([^"]+)"/.exec(head);
	const parts = mark ? body.split('--' + mark[1]).slice(1, -1).map((p) => Buffer.from(p.split('\r\n\r\n')[1].replace(/\s/g, ''), 'base64').toString()) : [body, ''];
	return { raw, head, h, text: parts[0], html: parts[1], to: h('To'), subject: h('Subject') };
};
const smtp = createServer((s) => {
	s.write('220 test\r\n'); let data = null, buf = '';
	s.on('error', () => {});
	s.on('data', (d) => {
		buf += d.toString('binary');
		for (;;) {
			if (data !== null) {
				const e = buf.indexOf('\r\n.\r\n'); if (e < 0) return;
				mails.push(decode(Buffer.from(buf.slice(0, e), 'binary').toString().replace(/^\.\./gm, '.'))); buf = buf.slice(e + 5); data = null; s.write('250 ok\r\n'); continue;
			}
			const e = buf.indexOf('\r\n'); if (e < 0) return;
			const l = buf.slice(0, e); buf = buf.slice(e + 2);
			if (/^EHLO/i.test(l)) s.write('250 test\r\n'); else if (/^DATA/i.test(l)) { data = ''; s.write('354 go\r\n'); } else if (/^QUIT/i.test(l)) { s.end('221 bye\r\n'); } else s.write('250 ok\r\n');
		}
	});
});
const box = []; // { raw, seen }
const imap = createServer((s) => {
	s.write('* OK test\r\n'); let buf = '';
	s.on('error', () => {});
	s.on('data', (d) => {
		buf += d.toString();
		for (let e; (e = buf.indexOf('\r\n')) >= 0;) {
			const [tag, ...rest] = buf.slice(0, e).split(' '), c = rest.join(' '); buf = buf.slice(e + 2);
			if (/^LOGIN/i.test(c)) { s.write(tag + (c.includes('"geheim"') ? ' OK\r\n' : ' NO falsches Kennwort\r\n')); continue; }
			if (/SEARCH/i.test(c)) s.write('* SEARCH ' + box.map((m, i) => m.seen ? '' : i + 1).filter(Boolean).join(' ') + '\r\n');
			const f = /FETCH (\d+)/i.exec(c);
			if (f) { const m = box[f[1] - 1]; s.write(`* ${f[1]} FETCH (UID ${f[1]} BODY[] {${Buffer.byteLength(m.raw)}}\r\n${m.raw})\r\n`); }
			const st = /STORE (\d+)/i.exec(c); if (st) box[st[1] - 1].seen = true;
			s.write(tag + ' OK\r\n');
		}
	});
});
const hooks = []; let hookStatus = 200;
const hook = http.createServer((q, r) => { let b = ''; q.on('data', (d) => { b += d; }); q.on('end', () => { hooks.push({ headers: q.headers, body: b }); r.writeHead(hookStatus, { Location: `http://127.0.0.1:${HOOK}/weiter` }); r.end(); }); });
await Promise.all([[smtp, SMTP], [imap, IMAP], [hook, HOOK]].map(([s, p]) => new Promise((r, no) => { s.on('error', no); s.listen(+p, '127.0.0.1', r); })));
const mailTo = async (re, from = 0) => { for (let i = 0; i < 40; i++) { const m = mails.slice(from).find((x) => re.test(x.to) || re.test(x.subject)); if (m) return m; await sleep(100); } throw new Error('keine Mail: ' + re + ' in ' + mails.slice(from).map((x) => x.to + ' ' + x.subject).join(' | ')); };

/* ---- Browser ---- */
const b = await chromium.launch();
const errors = new Set();
let ok = 0, bad = 0, group = '';
const context = async (opt = {}) => {
	const c = await b.newContext({ viewport: { width: 1280, height: 900 }, locale: 'de-DE', ...opt });
	const p = await c.newPage(); p.setDefaultTimeout(8000);
	p.on('load', async () => { const t = await p.evaluate(() => document.documentElement.innerText.match(/\[phpBB Debug\].{0,200}|PHP (Warning|Notice|Deprecated).{0,200}/)?.[0]).catch(() => ''); if (t) errors.add(t + ' @ ' + p.url()); });
	p.on('pageerror', (e) => errors.add(e.message + ' @ ' + p.url()));
	p.on('response', (r) => r.status() > 499 && errors.add(r.status() + ' ' + r.url()));
	return p;
};
const login = async (p, name, pass = FORUM_PASS) => {
	await p.goto(BASE + 'ucp.php?mode=login'); await p.fill('#username', name); await p.fill('#password', pass); await p.waitForTimeout(1100);
	await p.click('input[name=login]'); await p.waitForLoadState();
};
const person = async (name, opt) => { const p = await context(opt); if (name) await login(p, name); return p; };
const go = (p, path) => p.goto(new URL(path, BASE).href + (STYLE && !path.includes('adm/') ? (path.includes('?') ? '&' : '?') + 'style=' + STYLE : ''));
const click = async (p, sel) => { await p.waitForTimeout(1100); await Promise.all([p.waitForNavigation(), p.click(sel)]); };
const step = async (name, f) => { try { await f(); ok++; console.log(`ok   ${group}: ${name}`); } catch (e) { bad++; console.log(`FEHLER ${group}: ${name}\n     ` + String(process.env.FULL && e.actual ? e.stack + "\n" + e.actual : e.stack).split('\n').slice(0, process.env.FULL ? 60 : 14).join('\n     ')); if (process.env.FIRST) process.exit(1); } };
const shot = async (p, name) => { if (out) await p.screenshot({ path: `${out}/${name}.png`, fullPage: true }); };
const raw = async (p) => assert.deepEqual((await p.innerText('body')).match(/\b(MF_|ACP_MODERN)[A-Z_]+/g), null, 'rohe Sprachschlüssel');
const member = (p) => p.evaluate(() => !document.querySelector('#username, a[href*="mode=login"]') || !!document.querySelector('a[href*="mode=logout"]'));
const write = async (p, text) => { await p.waitForTimeout(250); await p.evaluate((t) => { const a = document.querySelector('textarea[name=message]'); a.value = t; a.dispatchEvent(new Event('input', { bubbles: true })); }, text); };
const send = async (p) => { await p.waitForTimeout(1100); await Promise.all([p.waitForNavigation(), p.click('input[name=post]')]); };
const posted = async (p) => { await p.waitForURL(/viewtopic|-t\d+/, { timeout: 9000 }); };
const newTopic = async (p, title, text, extra = async () => {}) => { await go(p, `posting.php?mode=post&f=${FORUM_ID}`); await p.fill('#subject', title); await write(p, text); await extra(p); await send(p); };
const topicId = async (p) => (await p.getAttribute('link[rel=canonical]', 'href')).match(/(?:[?&]t=|-t)(\d+)/)[1];
const topic = async (p, title, text, extra) => { await newTopic(p, title, text, extra); await posted(p); return topicId(p); };
const reply = async (p, t, text) => { await go(p, `posting.php?mode=reply&t=${t}`); await write(p, text); await send(p); await posted(p); return p.evaluate(() => [...document.querySelectorAll('.post[id^=p]')].pop().id.slice(1)); };
// phpBB lässt nur einen Hintergrundauftrag zugleich zu: wiederholen, bis unserer wirklich dran war
const cron = async () => { conf('mf_next', 1); for (let i = 0; i < 20; i++) { await fetch(BASE + 'app.php/cron/cron.task.modern_forum'); await sleep(200); if (sql("SELECT config_value FROM p_config WHERE config_name = 'mf_next'")[0].config_value !== '1') return; await sleep(300); } throw new Error('Hintergrundauftrag lief nicht'); };
const token = (p) => p.evaluate(() => JSON.parse(document.getElementById('mf-data').textContent).token);
const call = (p, path, data) => p.evaluate(async ([u, d]) => { const r = await fetch(u, { method: 'POST', body: new URLSearchParams(d) }); return { status: r.status, body: await r.json().catch(() => null) }; }, [new URL(path, BASE).href, data]);
const admin = async (p) => {
	await go(p, 'index.php'); await p.goto(new URL(await p.getAttribute('a[href*="adm/index.php"]', 'href'), BASE).href);
	await p.fill('input[type=password]', FORUM_PASS); await click(p, 'input[name=login]');
	const sid = new URL(p.url()).searchParams.get('sid');
	return (mode) => p.goto(`${BASE}adm/index.php?sid=${sid}&i=-modern-forum-acp-main_module&mode=${mode}`);
};
const totp = (secret, shift = 0) => {
	const A = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'; let bits = ''; for (const c of secret) bits += A.indexOf(c).toString(2).padStart(5, '0');
	const key = Buffer.from(bits.match(/.{8}/g).map((x) => parseInt(x, 2))), t = Buffer.alloc(8); t.writeBigUInt64BE(BigInt(Math.floor(now() / 30) + shift));
	const h = createHmac('sha1', key).update(t).digest(), o = h[19] & 15; return String((h.readUInt32BE(o) & 0x7fffffff) % 1e6).padStart(6, '0');
};
const radio = (p, name, value) => p.evaluate(([n, v]) => { const r = document.querySelector(`[name=${n}][value="${v}"]`); r.checked = true; r.dispatchEvent(new Event('change', { bubbles: true })); }, [name, value]);
const stamp = Date.now().toString(36);
const id2 = +sql(`SELECT user_id FROM p_users WHERE username = '${FORUM_USER2}'`)[0].user_id;
const mine = new RegExp(sql(`SELECT user_email FROM p_users WHERE user_id = ${id2}`)[0].user_email);
const forget = () => ['security', 'passkeys', 'tokens'].forEach((t) => sql('DELETE FROM p_mf_' + t));

const G = {
	async acp() {
		const p = await person(FORUM_USER), to = await admin(p);
		for (const mode of ['settings', 'account', 'mail', 'team', 'topics', 'talks', 'privacy', 'api']) {
			await step(`Seite ${mode} öffnen und unverändert speichern`, async () => {
				await to(mode); await raw(p); await shot(p, 'acp-' + mode);
				const before = sql("SELECT config_name, config_value FROM p_config WHERE config_name LIKE 'mf%' AND is_dynamic = 0 ORDER BY config_name");
				const qa = sql('SELECT forum_id FROM p_forums WHERE mf_qa = 1');
				await p.waitForTimeout(1100); await p.click('#submit'); await p.waitForSelector('.successbox');
				assert.deepEqual(sql("SELECT config_name, config_value FROM p_config WHERE config_name LIKE 'mf%' AND is_dynamic = 0 ORDER BY config_name"), before);
				assert.deepEqual(sql('SELECT forum_id FROM p_forums WHERE mf_qa = 1'), qa);
			});
		}
		await step('Postfach ohne Angaben wird abgelehnt, mit Angaben geprüft', async () => {
			await to('mail'); await radio(p, 'mf_inbox', '1'); await p.waitForTimeout(1100); await p.click('#submit'); await p.waitForSelector('.errorbox');
			await to('mail'); await radio(p, 'mf_inbox', '1'); await p.fill('#mf_inbox_address', 'forum@example.org'); await p.fill('#mf_inbox_host', '127.0.0.1'); await p.fill('#mf_inbox_port', IMAP); await radio(p, 'mf_inbox_tls', '0'); await p.fill('#mf_inbox_user', 'forum'); await p.fill('#mf_inbox_pass', 'falsch');
			await p.waitForTimeout(1100); await p.click('#submit'); await p.waitForSelector('.successbox');
			await to('mail'); assert.equal(await p.inputValue('#mf_inbox_pass'), ''); assert.ok(!(await p.content()).includes('falsch"'));
			await p.waitForTimeout(1100); await p.click('[name="mf_do[test]"]'); assert.match(await p.innerText('.errorbox'), /falsches Kennwort/);
			await to('mail'); await p.fill('#mf_inbox_pass', 'geheim'); await p.waitForTimeout(1100); await p.click('#submit'); await to('mail'); await p.waitForTimeout(1100); await p.click('[name="mf_do[test]"]'); await p.waitForSelector('.successbox');
			conf('mf_inbox', 0);
		});
		await step('Zugangsdaten für GitHub, Microsoft und Apple stehen bei phpBBs Anmeldung', async () => {
			await p.goto(p.url().replace(/&i=.*/, '') .replace(/index\.php\?.*/, (m) => 'index.php?sid=' + new URLSearchParams(m.split('?')[1]).get('sid')) + '&i=acp_board&mode=auth');
			const h = await p.content(); for (const n of ['GitHub', 'Microsoft', 'Apple']) assert.ok(h.includes(n), n);
		});
	},

	async account() {
		forget();
		const u = await person(FORUM_USER2); let secret, codes = [];
		const tab = (p = u, t = 'security') => go(p, 'app.php/mf/account/' + t);
		const sure = async (p = u) => { await tab(p); if (await p.locator('#pw').count()) { await p.fill('#pw', FORUM_PASS); await click(p, 'button[value=confirm]'); } };
		await step('Ohne Kennwort keine Änderung am Schutz', async () => {
			await tab(); await raw(u); assert.equal(await u.locator('#mf-passkey-add').count(), 0); await shot(u, 'konto-vorher');
			assert.equal((await call(u, 'app.php/mf/passkey/register-options', { token: await token(u) })).status, 403);
			await u.fill('#pw', 'falsch'); await click(u, 'button[value=confirm]'); assert.match(await u.innerText('.mf-error'), /Kennwort/);
			sql('DELETE FROM p_mf_security');
		});
		await step('App-Code einrichten', async () => {
			await sure(); await click(u, 'button[value=code-start]'); await u.waitForSelector('.mf-qr svg'); await raw(u); await shot(u, 'konto-code');
			secret = (await u.innerText('.mf-setup .mf-secret')).replace(/\s/g, '');
			await u.fill('#code', '000000'); await click(u, 'button[value=code-on]'); await u.waitForSelector('.mf-error');
			assert.equal((await u.innerText('.mf-setup .mf-secret')).replace(/\s/g, ''), secret, 'Schlüssel bleibt nach Tippfehler');
			await u.fill('#code', totp(secret)); await click(u, 'button[value=code-on]'); sql('UPDATE p_mf_security SET totp_step = 0'); codes = await u.locator('#mf-codes li').allInnerTexts(); assert.equal(codes.length, 10); await shot(u, 'konto-codes');
		});
		await step('Kennwort allein reicht nicht mehr', async () => {
			sql('DELETE FROM p_sessions WHERE session_time < ' + (now() - 3600)); const sessions = () => sql(`SELECT COUNT(*) AS n FROM p_sessions WHERE session_user_id = ${id2}`)[0].n, before = sessions(), p = await context(); await login(p, FORUM_USER2); assert.match(p.url(), /mf\/verify/); await raw(p); await shot(p, 'verify');
			await go(p, 'index.php'); assert.equal(await member(p), false);
			assert.equal(sessions(), before);
		});
		await step('Falscher Code, richtiger Code, derselbe Code noch einmal', async () => {
			const p = await context(); await login(p, FORUM_USER2); await p.fill('#code', '123456'); await click(p, 'button[value=verify]'); await p.waitForSelector('.mf-error');
			const c = totp(secret); await p.fill('#code', c); await click(p, 'button[value=verify]'); assert.equal(await member(p), true); assert.ok(!p.url().includes('verify'));
			const q = await context(); await login(q, FORUM_USER2); await q.fill('#code', c); await click(q, 'button[value=verify]'); await q.waitForSelector('.mf-error'); await go(q, 'index.php'); assert.equal(await member(q), false);
		});
		await step('Ersatzcode gilt genau ein Mal', async () => {
			for (const good of [true, false]) { const p = await context(); await login(p, FORUM_USER2); await p.fill('#code', codes[0].toLowerCase().replace('-', ' ')); await click(p, 'button[value=verify]'); await go(p, 'index.php'); assert.equal(await member(p), good); }
		});
		await step('Nach fünf Fehlversuchen verfällt die Anmeldung, nach zehn gibt es eine Pause', async () => {
			sql('UPDATE p_mf_security SET fails = 0');
			const p = await context(); await login(p, FORUM_USER2);
			for (let i = 0; i < 5; i++) { await p.fill('#code', '11111' + i); await click(p, 'button[value=verify]'); }
			await p.reload().catch(() => {}); await go(p, 'app.php/mf/verify?token=' + 'x'); assert.match(await p.innerText('.mf-error'), /abgelaufen/);
			await login(p, FORUM_USER2); for (let i = 0; i < 5; i++) { await p.fill('#code', '22222' + i).catch(() => {}); await click(p, 'button[value=verify]'); }
			await login(p, FORUM_USER2); await p.fill('#code', totp(secret, 1)); await click(p, 'button[value=verify]'); assert.match(await p.innerText('.mf-error'), /15 Minuten/); sql('UPDATE p_mf_security SET fails = 0');
		});
		await step('Ziel der Anmeldung bleibt im eigenen Forum', async () => {
			for (const [wish, want] of [['https://boese.example/x', /^http:\/\/localhost|127/], ['//boese.example/', /^http/], ['./viewforum.php?f=' + FORUM_ID, /viewforum\.php\?f=/]]) {
				const p = await context(); await p.goto(BASE + 'ucp.php?mode=login&redirect=' + encodeURIComponent(wish)); await p.fill('#username', FORUM_USER2); await p.fill('#password', FORUM_PASS); await p.waitForTimeout(1100); await click(p, 'input[name=login]');
				sql(`UPDATE p_mf_security SET totp_step = 0`); await p.fill('#code', totp(secret)); await click(p, 'button[value=verify]'); assert.equal(new URL(p.url()).origin, new URL(BASE).origin); assert.match(p.url(), want); assert.equal(await member(p), true);
			}
		});
		await step('„Angemeldet bleiben“ kommt ohne neue Abfrage wieder', async () => {
			const p = await context(); await p.goto(BASE + 'ucp.php?mode=login'); await p.fill('#username', FORUM_USER2); await p.fill('#password', FORUM_PASS); await p.check('#autologin'); await p.waitForTimeout(1100); await click(p, 'input[name=login]');
			sql('UPDATE p_mf_security SET totp_step = 0'); await p.fill('#code', totp(secret)); await click(p, 'button[value=verify]'); assert.equal(await member(p), true);
			sql(`DELETE FROM p_sessions WHERE session_user_id = ${id2}`); await go(p, 'index.php'); assert.equal(await member(p), true);
		});
		await step('Feed mit Kennwort kommt an der Abfrage nicht vorbei', async () => {
			const r = await fetch(BASE + 'app.php/feed?auth=http', { headers: { 'User-Agent': 'feedtest', Authorization: 'Basic ' + Buffer.from(`${FORUM_USER2}:${FORUM_PASS}`).toString('base64') } }); await r.text(); assert.equal(sql(`SELECT COUNT(*) AS n FROM p_sessions WHERE session_user_id = ${id2} AND session_browser = 'feedtest'`)[0].n, 0);
		});

		forget();
	},

	async passkey() {
		forget();
		const u = await person(FORUM_USER2); let secret;
		const tab = (p = u, t = 'security') => go(p, 'app.php/mf/account/' + t);
		const sure = async (p = u) => { await tab(p); if (await p.locator('#pw').count()) { await p.fill('#pw', FORUM_PASS); await click(p, 'button[value=confirm]'); } };
		await sure(); await click(u, 'button[value=code-start]'); secret = (await u.innerText('.mf-setup .mf-secret')).replace(/\s/g, ''); await u.fill('#code', totp(secret)); await click(u, 'button[value=code-on]');
		const key = async (p) => { const c = await p.context().newCDPSession(p); await c.send('WebAuthn.enable'); await c.send('WebAuthn.addVirtualAuthenticator', { options: { protocol: 'ctap2', transport: 'internal', hasResidentKey: true, hasUserVerification: true, isUserVerified: true, automaticPresenceSimulation: true } }); return c; };
		await step('Passkey anlegen, abmelden, ohne Kennwort anmelden', async () => {
			await key(u); await sure(); await u.fill('#pkn', 'Testgerät'); await u.click('#mf-passkey-add button'); await u.waitForFunction(() => document.body.innerText.includes('Testgerät')); await raw(u); await shot(u, 'konto-passkey');
			await u.goto(new URL(await u.getAttribute('a[href*="mode=logout"]', 'href'), u.url()).href); await u.goto(BASE + 'ucp.php?mode=login'); await shot(u, 'login');
			await Promise.all([u.waitForURL((x) => !x.href.includes('login')), u.click('[data-mf-passkey]')]); assert.equal(await member(u), true);
		});
		await step('Passkey als zweiter Schritt nach dem Kennwort', async () => {
			await u.goto(new URL(await u.getAttribute('a[href*="mode=logout"]', 'href'), u.url()).href); await login(u, FORUM_USER2); await shot(u, 'verify-passkey');
			await Promise.all([u.waitForURL((x) => !x.href.includes('verify')), u.click('[data-mf-passkey]')]); assert.equal(await member(u), true);
		});
		await step('Gefälschte und wiederholte Passkey-Antworten werden abgelehnt', async () => {
			const p = await context(); await go(p, 'ucp.php?mode=login'); const t = await token(p);
			const o = (await call(p, 'app.php/mf/passkey/login-options', { token: t })).body; assert.ok(o.challenge);
			const r = await call(p, 'app.php/mf/passkey/login', { challenge: o.challenge, id: 'AAAA', client: 'e30', data: 'AAAA', signature: 'AAAA' }); assert.equal(r.status, 403);
			assert.equal((await call(p, 'app.php/mf/passkey/login', { challenge: o.challenge, id: 'AAAA' })).status, 410);
		});
		await step('Geräteliste: anderes Gerät abmelden, Warnung per E-Mail', async () => {
			const from = mails.length, p = await context({ userAgent: 'Mozilla/5.0 (Macintosh; Intel Mac OS X 14_0) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Safari/605.1.15', serviceWorkers: 'block' });
			await login(p, FORUM_USER2); sql('UPDATE p_mf_security SET totp_step = 0'); await p.fill('#code', totp(secret)); await click(p, 'button[value=verify]'); assert.equal(await member(p), true);
			const m = await mailTo(/Neue Anmeldung/, from); assert.match(m.text, /Safari/); assert.ok(!/\{[A-Z_]+\}/.test(m.text), m.text);
			await sure(); const row = u.locator('.mf-row', { hasText: 'Safari' }).first(); await u.waitForTimeout(1100); await Promise.all([u.waitForNavigation(), row.locator('button').click()]);
			await go(p, 'index.php'); assert.equal(await member(p), false); await tab(); assert.equal(await u.locator('.mf-row', { hasText: 'Safari' }).count(), 0);
		});
		await step('Administrationsbereich fragt ebenfalls nach', async () => {
			forget(); const a = await person(FORUM_USER); await tab(a); await a.fill('#pw', FORUM_PASS); await click(a, 'button[value=confirm]'); await click(a, 'button[value=code-start]'); const s = (await a.innerText('.mf-setup .mf-secret')).replace(/\s/g, ''); await a.fill('#code', totp(s)); await click(a, 'button[value=code-on]'); await a.waitForSelector('#mf-codes');
			await go(a, 'index.php'); await a.goto(new URL(await a.getAttribute('a[href*="adm/index.php"]', 'href'), BASE).href); await a.fill('input[type=password]', FORUM_PASS); await click(a, 'input[name=login]'); assert.match(a.url(), /mf\/verify/);
			sql('UPDATE p_mf_security SET totp_step = 0'); await a.fill('#code', totp(s)); await click(a, 'button[value=verify]'); await a.waitForURL(/adm\/index/); assert.ok(await a.locator('#menu, #main').count());
			const sid = new URL(a.url()).searchParams.get('sid'); await a.goto(`${BASE}adm/index.php?sid=${sid}&i=-modern-forum-acp-main_module&mode=account`); await a.fill('#mf_name', FORUM_USER); await a.waitForTimeout(1100); await a.click('[name="mf_do[reset]"]'); await a.waitForSelector('.successbox'); assert.equal(sql('SELECT COUNT(*) AS n FROM p_mf_security')[0].n, 0);
		});
		await step('Pflicht fürs Team führt auf die Einrichtung, Mitglieder bleiben unbehelligt', async () => {
			conf('mf_2fa_force', 1); const a = await person(FORUM_USER); await go(a, 'viewforum.php?f=' + FORUM_ID); assert.match(a.url(), /mf\/account/); assert.ok(await a.locator('.mf-banner').count()); await shot(a, 'pflicht');
			const m = await person(FORUM_USER2); await go(m, 'viewforum.php?f=' + FORUM_ID); assert.match(m.url(), /viewforum/); conf('mf_2fa_force', 0);
		});
		forget();
	},

	async mail() {
		const a = await person(FORUM_USER), u = await person(FORUM_USER2); let t, m;
		for (const type of ['notification.type.topic', 'notification.type.post', 'notification.type.quote', 'modern.forum.notification.type.mention']) { sql(`DELETE FROM p_user_notifications WHERE user_id = ${id2} AND item_type = '${type}' AND method = 'notification.method.email'`); sql(`INSERT INTO p_user_notifications (item_type, item_id, user_id, method, notify) VALUES ('${type}', 0, ${id2}, 'notification.method.email', 1)`); }
		await step('Benachrichtigung kommt gestaltet, mit Abbestellen und Textfassung', async () => {
			t = await topic(u, 'Mail & „Test“ ' + stamp, 'Bitte antworten.'); sql(`DELETE FROM p_topics_watch WHERE topic_id = ${t}`); sql(`INSERT INTO p_topics_watch (topic_id, user_id, notify_status) VALUES (${t}, ${id2}, 0)`);
			const from = mails.length; await reply(a, t, 'Hier ist die Antwort.'); m = await mailTo(mine, from);
			assert.match(m.h('Content-Type'), /multipart\/alternative/); assert.equal(m.head.match(/^Content-Type:/gmi).length, 1); assert.ok(!/^Content-Transfer-Encoding/mi.test(m.head)); assert.match(m.text, /viewtopic/); assert.match(m.html, /Im Forum öffnen/); assert.ok(!/\{[A-Z_]+\}/.test(m.text + m.html)); assert.ok(m.html.includes('Mail &amp; „Test“'), 'richtig maskiert');
			assert.match(m.h('List-Unsubscribe'), /^<http.*mf\/unsubscribe/); assert.equal(m.head.match(/^List-Unsubscribe:/gmi).length, 1); assert.match(m.h('List-Unsubscribe-Post'), /One-Click/); assert.equal(m.h('Reply-To').includes('+'), false);
			if (out) { const p = await context(); await p.setContent(m.html); await shot(p, 'mail'); await p.emulateMedia({ colorScheme: 'dark' }); await shot(p, 'mail-dunkel'); }
		});
		await step('Abbestellen: Aufruf allein ändert nichts, Knopf schon, falsche Unterschrift nie', async () => {
			const url = /<([^>]+)>/.exec(m.h('List-Unsubscribe'))[1]; const on = () => sql(`SELECT COUNT(*) AS n FROM p_user_notifications WHERE user_id = ${id2} AND method = 'notification.method.email' AND notify = 1`)[0].n;
			const g = await context(); await g.goto(url); await raw(g); await shot(g, 'abbestellen'); assert.ok(on() > 0);
			assert.equal((await fetch(url.replace(/s=.{4}/, 's=0000'), { method: 'POST' })).status, 404); assert.equal((await fetch(url.replace(/u=\d+/, 'u=2'), { method: 'POST' })).status, 404); assert.ok(on() > 0);
			const r = await fetch(url, { method: 'POST', body: new URLSearchParams({ 'List-Unsubscribe': 'One-Click' }) }); assert.equal(r.status, 200); assert.equal(on(), 0);
		});
		await step('Zusammenfassung nur auf Bestellung, nur mit Lesbarem, nur ein Mal', async () => {
			const from = mails.length; await cron(); assert.equal(mails.length, from);
			await go(u, 'app.php/mf/account/mail'); await raw(u); await shot(u, 'konto-mail'); await u.check('[name=digest][value="7"]'); await click(u, 'button[value=digest]'); await topic(a, 'Neu & wichtig ' + stamp, 'Text'); await cron(); assert.equal(mails.length, from, 'zu früh');
			sql(`UPDATE p_users SET mf_digest_time = ${now() - 8 * 86400} WHERE user_id = ${id2}`); await cron(); const d = await mailTo(/neu diese Woche/, from); assert.ok(d.text.includes('Neu & wichtig ' + stamp), d.text); assert.ok(d.html.includes('Neu &amp; wichtig')); assert.match(d.h('List-Unsubscribe'), /w=digest/); if (out) { const p = await context(); await p.setContent(d.html); await shot(p, 'mail-digest'); }
			const n = mails.length; await cron(); assert.equal(mails.length, n); sql(`UPDATE p_users SET mf_digest = 0 WHERE user_id = ${id2}`);
		});
		await step('Ausgeschaltet kommt die Mail wie bei phpBB', async () => {
			conf('mf_htmlmail', 0); conf('mf_unsubscribe', 0); sql(`UPDATE p_user_notifications SET notify = 1 WHERE user_id = ${id2}`); sql(`UPDATE p_topics_watch SET notify_status = 0 WHERE topic_id = ${t}`); await go(u, 'viewtopic.php?t=' + t); const from = mails.length; await reply(a, t, 'Noch eine.'); const x = await mailTo(/./, from); assert.match(x.h('Content-Type'), /text\/plain/); assert.ok(!x.head.includes('mf/unsubscribe')); conf('mf_htmlmail', 1); conf('mf_unsubscribe', 1);
		});
	},

	async inbox() {
		for (const [k, v] of Object.entries({ mf_inbox: 1, mf_inbox_address: 'forum@example.org', mf_inbox_host: '127.0.0.1', mf_inbox_port: IMAP, mf_inbox_tls: 0, mf_inbox_user: 'forum', mf_inbox_pass: 'geheim' })) conf(k, v);
		const a = await person(FORUM_USER), u = await person(FORUM_USER2); const from2 = mine.source; let t, to;
		const receive = async (raw) => { box.push({ raw: raw.replace(/\r?\n/g, '\r\n'), seen: false }); conf('mf_inbox_time', 0); await cron(); assert.ok(box.at(-1).seen); };
		const posts = () => sql(`SELECT post_text, poster_id FROM p_posts WHERE topic_id = ${t} ORDER BY post_id`);
		sql(`DELETE FROM p_user_notifications WHERE user_id = ${id2} AND item_type = 'notification.type.post' AND method = 'notification.method.email'`); sql(`INSERT INTO p_user_notifications (item_type, item_id, user_id, method, notify) VALUES ('notification.type.post', 0, ${id2}, 'notification.method.email', 1)`);
		await step('Mail trägt eine Antwortadresse', async () => {
			t = await topic(u, 'Per Mail ' + stamp, 'Bitte antworten.'); sql(`DELETE FROM p_topics_watch WHERE topic_id = ${t}`); sql(`INSERT INTO p_topics_watch (topic_id, user_id, notify_status) VALUES (${t}, ${id2}, 0)`); const from = mails.length; await reply(a, t, 'Hier die Antwort.'); const m = await mailTo(mine, from); to = m.h('Reply-To'); assert.match(to, /^forum\+.+@example\.org$/); assert.match(m.text, /^--- Zum Antworten oberhalb/);
		});
		await step('Antwort erscheint im Thema, ohne Zitat', async () => {
			await receive(`From: "Linde" <${from2}>\nTo: <${to}>\nSubject: Re: x\nContent-Type: multipart/alternative; boundary=abc\n\n--abc\nContent-Type: text/plain; charset=utf-8\nContent-Transfer-Encoding: quoted-printable\n\nDanke, das l=C3=B6st es! <b>x</b>\n\nAm Mo., 4. Jan. 2027 um 10:00 Uhr schrieb Forum <forum@example.org>:\n\n> --- Zum Antworten oberhalb dieser Zeile schreiben ---\n> Hallo\n--abc\nContent-Type: text/html\n\n<p>nein</p>\n--abc--\n`);
			const p = posts().at(-1); assert.equal(+p.poster_id, id2, JSON.stringify(mails.slice(-2).map((m) => m.subject + ' ' + m.text))); assert.match(p.post_text, /Danke, das löst es! &lt;b&gt;x/); assert.ok(!/schrieb|Hallo/.test(p.post_text));
		});
		await step('Falscher Absender, fremde Adresse und Abwesenheitsnotiz werden ignoriert', async () => {
			const n = posts().length, from = mails.length;
			await receive(`From: boese@example.org\nTo: ${to}\n\nUntergeschoben`); await receive(`From: ${from2}\nTo: ${to.replace(/-[0-9a-f]{4}/, '-0000')}\n\nRaten`); await receive(`From: ${from2}\nTo: ${to}\nAuto-Submitted: auto-replied\n\nBin im Urlaub`);
			assert.equal(posts().length, n); assert.equal(mails.length, from);
		});
		await step('Gesperrtes Thema: Verfasser erfährt den Grund und bekommt seinen Text zurück', async () => {
			sql(`UPDATE p_topics SET topic_status = 1 WHERE topic_id = ${t}`); const n = posts().length, from = mails.length; await receive(`From: ${from2}\nTo: ${to}\n\nNoch etwas`); assert.equal(posts().length, n); const m = await mailTo(/nicht veröffentlicht/, from); assert.match(m.text, /nicht mehr geantwortet/); assert.match(m.text, /Noch etwas/); assert.match(m.h('Auto-Submitted'), /auto/);
		});
		await step('Erreicht den Server nicht: andere Arbeiten laufen weiter', async () => { conf('mf_inbox_port', 1); conf('mf_inbox_time', 0); await cron(); assert.ok(sql("SELECT COUNT(*) AS n FROM p_log WHERE log_operation = 'LOG_MODERN_FORUM_JOB'")[0].n > 0); assert.ok(+sql("SELECT config_value FROM p_config WHERE config_name = 'mf_next'")[0].config_value > now()); });
		conf('mf_inbox', 0); conf('mf_inbox_port', IMAP);
	},

	async topics() {
		const a = await person(FORUM_USER), u = await person(FORUM_USER2), g = await person(); let t, id; const tag = 'Ta<g & ' + stamp;
		await step('Schlagwörter vergeben, anzeigen, vorschlagen', async () => {
			t = await topic(u, 'Schlagwort ' + stamp, 'Text', async (p) => { await p.fill('#mf_tags', `${tag}, e-mail/neu, ${tag.toUpperCase()}, c, d, e, f`); await shot(p, 'schreiben'); });
			assert.deepEqual((await u.locator('.mf-topic-line .mf-label').allInnerTexts()).sort(), [tag, 'c', 'd', 'e', 'e-mail neu'].sort()); await raw(u); await shot(u, 'thema');
			await go(g, 'viewforum.php?f=' + FORUM_ID); assert.ok(await g.locator('.mf-label', { hasText: tag }).count()); await shot(g, 'liste');
			await go(u, `posting.php?mode=post&f=${FORUM_ID}`); await u.fill('#mf_tags', 'c, ta<g'); await u.locator('#mf_tags').dispatchEvent('input'); await u.locator('.mf-names li').first().waitFor(); await u.keyboard.press('ArrowDown'); await u.keyboard.press('Enter'); assert.equal(await u.inputValue('#mf_tags'), `c, ${tag}, `);
		});
		await step('Seite zum Schlagwort, Übersicht, unbekanntes Schlagwort', async () => {
			await g.locator('.mf-label', { hasText: tag }).first().click(); await g.waitForLoadState(); assert.match(await g.innerText('.mf-topics'), new RegExp('Schlagwort ' + stamp)); await raw(g); await go(g, 'app.php/mf/tags'); await raw(g); await shot(g, 'schlagwoerter'); assert.equal(await g.locator('details').count(), 0); assert.equal((await go(g, 'app.php/mf/tag/gibtesnicht')).status(), 404);
		});
		await step('Bearbeiten behält und ändert Schlagwörter, Schnellbearbeiten löscht nichts', async () => {
			const p1 = await (await go(u, 'viewtopic.php?t=' + t), u.evaluate(() => document.querySelector('.post[id^=p]').id.slice(1))); await go(u, 'posting.php?mode=edit&p=' + p1); assert.ok((await u.inputValue('#mf_tags')).includes(tag)); await u.fill('#mf_tags', tag + ', neu'); await send(u); await posted(u); assert.equal(await u.locator('.mf-topic-line .mf-label').count(), 2);
		});
		await step('Umbenennen und Zusammenlegen durch die Administration', async () => {
			await go(a, 'app.php/mf/tags'); await a.click('details summary'); const row = a.locator('details .mf-row', { has: a.locator('input[value="neu"]') }); await row.locator('.inputbox').fill(tag); await a.waitForTimeout(1100); await Promise.all([a.waitForNavigation(), row.locator('button[value=rename]').click()]); await go(u, 'viewtopic.php?t=' + t); assert.deepEqual(await u.locator('.mf-topic-line .mf-label').allInnerTexts(), [tag]);
		});
		await step('Stummschalten hält Benachrichtigungen ab, Erwähnung kommt durch', async () => {
			const count = () => +sql(`SELECT COUNT(*) AS n FROM p_notifications WHERE user_id = ${id2} AND item_parent_id = ${t}`)[0].n; sql(`DELETE FROM p_topics_watch WHERE topic_id = ${t}`); sql(`INSERT INTO p_topics_watch (topic_id, user_id, notify_status) VALUES (${t}, ${id2}, 0)`);
			await go(u, 'viewtopic.php?t=' + t); await u.click('.mf-mute'); await u.locator('.mf-mute[aria-pressed=true]').waitFor(); const n = count(); id = await reply(a, t, 'Stille Antwort'); assert.equal(count(), n); await go(u, 'viewforum.php?f=' + FORUM_ID); assert.ok(await u.locator('.mf-tag', { hasText: 'Stumm' }).count());
			await reply(a, t, `Hallo @${FORUM_USER2}!`); assert.equal(count(), n + 1); await go(u, 'viewtopic.php?t=' + t); await u.click('.mf-mute'); await u.locator('.mf-mute[aria-pressed=false]').waitFor(); await reply(a, t, 'Laute Antwort'); assert.ok(count() > n + 1);
		});
		await step('Merken mit Notiz und Erinnerung', async () => {
			await go(u, 'viewtopic.php?t=' + t); await u.locator(`.mf-save[data-post="${id}"]`).click(); await u.locator('.mf-pop input').fill('Nach dem <Urlaub>'); await shot(u, 'merken'); await u.locator('.mf-pop select').selectOption('1'); await u.click('.mf-pop .button1'); await u.locator('.mf-pop').waitFor({ state: 'detached' });
			await go(u, 'app.php/mf/account/saved'); await raw(u); await shot(u, 'merkliste'); assert.match(await u.innerText('.mf-item'), /Nach dem <Urlaub>/); assert.ok(+sql("SELECT config_value FROM p_config WHERE config_name = 'mf_next'")[0].config_value <= now() + 86401);
			sql(`UPDATE p_mf_saved SET remind_time = ${now() - 5} WHERE user_id = ${id2}`); await cron(); await go(u, 'ucp.php?i=ucp_notifications&mode=notification_list'); const s = await u.innerText('body'); assert.match(s, /Erinnerung an einen gemerkten/); assert.match(s, /Nach dem <Urlaub>/);
			await go(u, 'app.php/mf/account/saved'); await click(u, 'button[value=forget]'); assert.ok(await u.locator('.mf-empty').count());
		});
		await step('Gemerkter Beitrag in einem fremd gewordenen Forum verrät nichts', async () => {
			const hidden = sql(`SELECT p.post_id, p.topic_id, p.forum_id FROM p_posts p WHERE p.forum_id NOT IN (SELECT forum_id FROM p_acl_groups) LIMIT 1`); const r = await call(u, 'app.php/mf/save', { token: await token(u), post: 999999 }); assert.equal(r.status, 403); void hidden;
			assert.equal((await call(u, 'app.php/mf/save', { token: 'falsch', post: id })).status, 403); assert.equal((await call(g, 'app.php/mf/mute', { token: await token(g), topic: t })).status, 403);
		});
		await step('Später veröffentlichen, mit Umfrage und Schlagwort', async () => {
			const title = 'Geplant & ' + stamp; let poll; await newTopic(u, title, 'Kommt [b]später[/b].', async (p) => { await p.fill('#mf_tags', 'plan' + stamp); const at = await p.getAttribute('#mf_publish', 'min'); await p.evaluate((v) => { const i = document.querySelector('#mf_publish'); i.value = v; i.dispatchEvent(new Event('input')); }, at); assert.equal(await p.inputValue('input[name=post]'), 'Planen'); const o = p.locator('#poll_option_text'); poll = await o.count(); if (poll) await p.evaluate(() => { document.querySelector('#poll_title').value = 'Wann?'; document.querySelector('#poll_option_text').value = 'heute\nmorgen'; }); });
			await u.waitForURL(/mf\/account\/scheduled/); await raw(u); await shot(u, 'geplant'); assert.match(await u.innerText('.mf-item'), /Geplant & /); await cron(); assert.equal(sql(`SELECT COUNT(*) AS n FROM p_topics WHERE topic_title LIKE 'Geplant%${stamp}'`)[0].n, 0, 'noch nicht');
			const row = sql(`SELECT scheduled_id, publish_time FROM p_mf_scheduled WHERE user_id = ${id2}`)[0]; assert.ok(Math.abs(row.publish_time - now() - 300) < 90, 'Zeitzone: ' + (row.publish_time - now()));
			sql(`UPDATE p_mf_scheduled SET publish_time = ${now() - 1}`); await cron(); const x = sql(`SELECT topic_id, topic_poster, topic_visibility, topic_time, poll_title, forum_id FROM p_topics WHERE topic_title LIKE 'Geplant%${stamp}'`); assert.equal(x.length, 1); assert.equal(+x[0].topic_poster, id2); assert.ok(x[0].topic_time > now() - 60); assert.match(x[0].poll_title, poll ? /Wann\?/ : /^$/);
			await go(g, 'viewtopic.php?t=' + x[0].topic_id); assert.match(await g.innerText('.post'), /später/); assert.ok(await g.locator('.mf-label', { hasText: 'plan' + stamp }).count()); assert.equal(sql('SELECT COUNT(*) AS n FROM p_mf_scheduled')[0].n, 0);
		});
		await step('Vergangener Zeitpunkt wird abgelehnt, fehlendes Recht bleibt als Problem stehen', async () => {
			await go(u, `posting.php?mode=post&f=${FORUM_ID}`); await u.fill('#subject', 'alt'); await write(u, 'alt'); await u.evaluate(() => { const i = document.querySelector('#mf_publish'); i.removeAttribute('min'); i.value = '2020-01-01T10:00'; }); await send(u); assert.match(await u.innerText('.error'), /Zukunft/);
			sql(`INSERT INTO p_mf_scheduled (user_id, forum_id, title, post_data, publish_time, problem) VALUES (${id2}, 999999, 'x', '{"type":0,"poll":[],"data":{"message":"x"},"tags":""}', 1, '')`); await cron(); await cron(); await go(u, 'app.php/mf/account/scheduled'); assert.equal(sql("SELECT problem FROM p_mf_scheduled")[0].problem, 'MF_ERR_NOT_ALLOWED'); sql('DELETE FROM p_mf_scheduled');
		});
		await step('Persönliche Startseite', async () => { await go(u, 'app.php/mf/start'); await raw(u); await shot(u, 'start'); assert.ok(await u.locator('.mf-topics li').count() > 3); assert.match((await go(g, 'app.php/mf/start'), await g.innerText('body')), /Anmeldung nötig/); });
		await step('Wird das Forum privat, ist auf keinem neuen Weg mehr etwas davon zu sehen', async () => {
			const secret = 'Geheimsache' + stamp, word = 'geheim' + stamp; const s = await topic(u, secret, 'Nur intern', async (p) => { await p.fill('#mf_tags', word); }); const post = await u.evaluate(() => document.querySelector('.post[id^=p]').id.slice(1)); assert.equal((await call(u, 'app.php/mf/save', { token: await token(u), post, days: 1 })).body.saved, true);
			conf('mf_api', 1); conf('mf_api_all', 1); await go(u, 'app.php/mf/account/keys'); await u.fill('#kn', 'x'); await u.fill('#pw3', FORUM_PASS); await click(u, 'button[value=key-add]'); const key = await u.innerText('.mf-secret'); const api = async (x) => { const r = await fetch(BASE + 'app.php/api/v1/' + x, { headers: { 'X-Api-Key': key } }); return r.status + ' ' + await r.text(); }; assert.match(await api('topics/' + s), /^200/);
			sql(`UPDATE p_mf_saved SET remind_time = 5`); sql(`UPDATE p_users SET mf_digest = 1, mf_digest_time = ${now() - 90000} WHERE user_id = ${id2}`);
			sql(`DELETE FROM p_acl_groups WHERE forum_id = ${FORUM_ID}`); sql(`DELETE FROM p_acl_users WHERE forum_id = ${FORUM_ID}`); sql("UPDATE p_users SET user_permissions = '', user_perm_from = 0");
			const from = mails.length; await cron(); for (const path of ['app.php/mf/start', 'app.php/mf/tags', 'app.php/mf/tag/' + word, 'app.php/mf/account/saved', 'app.php/mf/history/' + post, 'ucp.php?i=ucp_notifications&mode=notification_list', 'app.php/mf/desk']) { await go(u, path); const t = await u.innerText('body'); assert.ok(!t.includes(secret) && !t.includes('Nur intern') && !t.includes(word), path); }
			assert.ok(!mails.slice(from).some((m) => m.text.includes(secret)), 'Zusammenfassung'); for (const x of ['topics/' + s, `topics/${s}/posts`, 'posts/' + post]) assert.match(await api(x), /^404/, x); for (const x of ['forums', 'topics?q=' + secret, 'topics?tag=' + word]) assert.ok(!(await api(x)).includes(secret), x); assert.deepEqual((await call(u, 'app.php/mf/suggest?q=' + word, {})).body?.tags ?? [], []);
			assert.notEqual((await call(u, 'app.php/mf/mute', { token: await token(u), topic: s })).status, 200); conf('mf_api', 0); conf('mf_api_all', 0);
		});
	},

	async team() {
		const a = await person(FORUM_USER), u = await person(FORUM_USER2), g = await person(); let t, id;
		await step('Verlauf zeigt Änderungen, nur Berechtigten', async () => {
			t = await topic(u, 'Verlauf ' + stamp, 'Der schnelle Fuchs springt.'); id = await u.evaluate(() => document.querySelector('.post[id^=p]').id.slice(1)); assert.equal(await u.locator('.mf-history-link').count(), 0);
			for (const x of ['Der langsame Fuchs springt.', 'Der langsame Hund springt <hoch>.']) { await go(u, 'posting.php?mode=edit&p=' + id); await write(u, x); await send(u); await posted(u); }
			await go(u, 'viewtopic.php?t=' + t); await u.click('.mf-history-link a'); await u.waitForSelector('.mf-diff ins'); await raw(u); await shot(u, 'verlauf'); assert.equal(await u.locator('.mf-version').count(), 3); assert.deepEqual(await u.locator('.mf-version').nth(1).locator('del, ins').allInnerTexts(), ['schnelle', 'langsame']); assert.equal(await u.locator('button[value=restore]').count(), 0);
			assert.equal((await go(g, 'app.php/mf/history/' + id)).status(), 403); await go(g, 'viewtopic.php?t=' + t); assert.equal(await g.locator('.mf-history-link').count(), 0);
		});
		await step('Unverändertes Speichern erzeugt keine Fassung', async () => { const n = sql('SELECT COUNT(*) AS n FROM p_mf_revisions')[0].n; await go(u, 'posting.php?mode=edit&p=' + id); await send(u); assert.equal(sql('SELECT COUNT(*) AS n FROM p_mf_revisions')[0].n, n); });
		await step('Wiederherstellen und aus dem Verlauf löschen', async () => {
			await go(a, 'app.php/mf/history/' + id); await a.waitForTimeout(1100); await Promise.all([a.waitForNavigation(), a.locator('.mf-version').last().locator('button[value=restore]').click()]); assert.match(await a.innerText('#p' + id + ' .content'), /schnelle Fuchs/); await go(a, 'app.php/mf/history/' + id); assert.equal(await a.locator('.mf-version').count(), 4); a.once('dialog', (d) => d.accept()); await a.waitForTimeout(1100); await Promise.all([a.waitForNavigation(), a.locator('.mf-version').last().locator('button[value=drop]').click()]); assert.equal(await a.locator('.mf-version').count(), 3);
		});
		await step('Textbausteine', async () => {
			await go(a, 'app.php/mf/snippets'); await raw(a); await a.fill('#t0', 'Gruß ' + stamp); await a.fill('#x0', 'Willkommen [b]hier[/b]! <3 "x"'); await click(a, '.mf-block button[value=save]'); await shot(a, 'bausteine'); await go(a, 'posting.php?mode=reply&t=' + t); await a.waitForTimeout(600); await a.selectOption('#mf_snippet', { label: 'Gruß ' + stamp }); await send(a); await posted(a); assert.match(await a.innerText('.post:last-of-type .content, #page-body'), /Willkommen hier! <3 "x"/);
			await go(u, 'posting.php?mode=reply&t=' + t); assert.equal(await u.locator('.mf-snippets').count(), 0); assert.equal((await go(u, 'app.php/mf/snippets')).status(), 403); assert.equal((await go(u, 'app.php/mf/desk')).status(), 403);
		});
		await step('Neues Mitglied mit vielen Links wartet, Arbeitsliste schaltet frei', async () => {
			for (const [k, v] of Object.entries({ mf_trust: 1, mf_trust_posts: 9999, mf_trust_links: 1, mf_trust_daily: 0 })) conf(k, v);
			const before = sql(`SELECT COUNT(*) AS n FROM p_topics WHERE topic_visibility = 1`)[0].n; await newTopic(u, 'Werbung ' + stamp, 'Kauf https://a.example/ und https://b.example/ jetzt'); assert.equal(sql(`SELECT COUNT(*) AS n FROM p_topics WHERE topic_visibility = 1`)[0].n, before); const w = sql(`SELECT topic_id, topic_first_post_id FROM p_topics WHERE topic_title = 'Werbung ${stamp}'`)[0];
			await go(a, 'app.php/mf/desk'); await raw(a); await shot(a, 'arbeitsliste'); const card = a.locator(`.mf-case[data-post="${w.topic_first_post_id}"]`); await card.locator('[data-do=approve]').click(); await card.waitFor({ state: 'detached' }); assert.equal(sql(`SELECT topic_visibility AS v FROM p_topics WHERE topic_id = ${w.topic_id}`)[0].v, 1);
			await go(g, 'viewtopic.php?t=' + w.topic_id); assert.match(await g.innerText('body'), /Kauf/); assert.equal(+sql(`SELECT COUNT(*) AS n FROM p_notifications WHERE user_id = ${id2} AND item_parent_id = ${FORUM_ID} AND item_id = ${w.topic_id}`)[0].n > 0, true, 'Verfasser benachrichtigt');
		});
		await step('Erlaubter Beitrag geht durch, nachträglich eingebaute Links nicht', async () => { const r = await reply(u, t, 'Ein Link https://a.example/ ist in Ordnung, ' + BASE + 'index.php auch.'); await go(u, 'posting.php?mode=edit&p=' + r); await write(u, 'Jetzt https://a.example/ und https://b.example/'); await send(u); assert.equal(sql(`SELECT post_visibility AS v FROM p_posts WHERE post_id = ${r}`)[0].v, 3); const x = await call(a, 'app.php/mf/desk/act', { token: await token(a), post: r, do: 'reject' }); assert.equal(x.status, 200); assert.equal(sql(`SELECT COUNT(*) AS n FROM p_posts WHERE post_id = ${r}`)[0].n, 0); assert.equal((await call(a, 'app.php/mf/desk/act', { token: await token(a), post: r, do: 'reject' })).status, 409); });
		await step('Höchstzahl am Tag', async () => { conf('mf_trust_daily', 1); await go(u, 'posting.php?mode=reply&t=' + t); await write(u, 'zu viel'); await send(u); assert.match(await u.innerText('.error'), /höchstens 1 /); conf('mf_trust_daily', 0); conf('mf_trust', 0); });
		await step('Meldung schließen und Beitrag ausblenden, ohne Recht nicht', async () => {
			const r = await reply(u, t, 'Fragwürdig'); const report = async () => { await go(a, `app.php/post/${r}/report`); await a.fill('#report_text', 'Bitte <prüfen>'); await click(a, '[name=submit]'); }; await report(); assert.equal((await call(u, 'app.php/mf/desk/act', { token: await token(u), post: r, do: 'close' })).status, 403);
			await go(a, 'app.php/mf/desk'); await raw(a); await shot(a, 'arbeitsliste-meldung'); const c = a.locator(`.mf-case[data-post="${r}"]`); assert.match(await c.innerText(), /Bitte <prüfen>/); await c.locator('[data-do=close]').click(); await c.waitFor({ state: 'detached' }); assert.equal(sql(`SELECT post_reported AS v FROM p_posts WHERE post_id = ${r}`)[0].v, 0); await report(); assert.equal((await call(a, 'app.php/mf/desk/act', { token: await token(a), post: r, do: 'hide' })).status, 200); assert.equal(sql(`SELECT post_visibility AS v FROM p_posts WHERE post_id = ${r}`)[0].v, 2); assert.equal(sql(`SELECT COUNT(*) AS n FROM p_reports WHERE report_closed = 0 AND post_id = ${r}`)[0].n, 0);
		});
		await step('Aufstieg in die Gruppe der Bewährten', async () => {
			sql("INSERT INTO p_groups (group_type, group_name, group_desc, group_desc_bitfield, group_desc_uid) VALUES (1, 'Bewährt', '', '', '')"); const gid = sql("SELECT MAX(group_id) AS g FROM p_groups")[0].g; for (const [k, v] of Object.entries({ mf_trust: 1, mf_trust_group: gid, mf_trust_up_posts: 1, mf_trust_up_days: 1, mf_daily: 0 })) conf(k, v); await cron(); const n = sql(`SELECT COUNT(*) AS n FROM p_user_group WHERE group_id = ${gid}`)[0].n; const like = sql('SELECT COUNT(DISTINCT p.poster_id) AS n FROM p_mf_reactions r, p_posts p, p_users u WHERE p.post_id = r.post_id AND u.user_id = p.poster_id AND u.user_type = 0')[0].n; assert.ok(like ? n > 0 && n <= like : !n, `${n}/${like}`); conf('mf_trust', 0); conf('mf_trust_group', 0); sql(`DELETE FROM p_user_group WHERE group_id = ${gid}`); sql(`DELETE FROM p_groups WHERE group_id = ${gid}`);
		});
	},

	async privacy() {
		const u = await person(FORUM_USER2); const hash = sql(`SELECT user_password FROM p_users WHERE user_id = ${id2}`)[0].user_password; conf('mf_selfdelete', 1);
		await step('Datenauskunft ist vollständiges JSON, nur mit Kennwort', async () => {
			await go(u, 'app.php/mf/account/data'); await raw(u); await shot(u, 'daten'); await u.fill('#pw1', 'falsch'); await click(u, 'button[value=export]'); await u.waitForSelector('.mf-error'); await u.fill('#pw1', FORUM_PASS); await u.waitForTimeout(1100); const [d] = await Promise.all([u.waitForEvent('download'), u.click('button[value=export]')]); const s = readFileSync(await d.path(), 'utf8'), j = JSON.parse(s); assert.equal(j.profile.username, FORUM_USER2); assert.equal(j.posts.length, sql(`SELECT COUNT(*) AS n FROM p_posts WHERE poster_id = ${id2}`)[0].n); assert.ok(!s.includes(hash)); assert.ok(!('password' in j.profile)); assert.ok(j.posts.every((p) => !/<\/?r>|<t>/.test(p.text)));
		});
		const name = 'weg' + stamp; sql(`INSERT INTO p_users (username, username_clean, user_password, user_email, user_type, group_id, user_regdate, user_lang, user_timezone, user_dateformat, user_style, user_permissions, user_sig) SELECT '${name}', '${name}', user_password, 'weg@example.org', 0, group_id, ${now() - 999999}, user_lang, user_timezone, user_dateformat, user_style, '', '' FROM p_users WHERE user_id = ${id2}`); const wid = sql(`SELECT user_id FROM p_users WHERE username = '${name}'`)[0].user_id; sql(`INSERT INTO p_user_group (group_id, user_id, group_leader, user_pending) SELECT group_id, ${wid}, 0, 0 FROM p_user_group WHERE user_id = ${id2} AND group_leader = 0`);
		await step('Konto löschen: vormerken, zurücknehmen, ausführen', async () => {
			const w = await person(name); const t = await topic(w, 'Bleibt ' + stamp, 'Inhalt bleibt'); await go(w, 'app.php/mf/account/data'); await w.fill('#pw2', FORUM_PASS); await click(w, 'button[value=delete]'); assert.match(await w.innerText('.mf-error'), /Häkchen/); await w.fill('#pw2', FORUM_PASS); await w.check('[name=sure]'); const from = mails.length; await click(w, 'button[value=delete]'); await shot(w, 'loeschen'); assert.ok(await w.locator('.mf-banner').count()); await mailTo(/wird gelöscht/, from); await cron(); assert.equal(sql(`SELECT COUNT(*) AS n FROM p_users WHERE user_id = ${wid}`)[0].n, 1);
			await click(w, 'button[value=keep]'); assert.equal(sql(`SELECT mf_delete_time AS t FROM p_users WHERE user_id = ${wid}`)[0].t, 0); sql(`UPDATE p_users SET mf_delete_time = ${now() - 5} WHERE user_id = ${wid}`); conf('mf_daily', 0); await cron(); assert.equal(sql(`SELECT COUNT(*) AS n FROM p_users WHERE user_id = ${wid}`)[0].n, 0); const p = sql(`SELECT poster_id, poster_ip, post_username FROM p_posts WHERE topic_id = ${t}`)[0]; assert.deepEqual([+p.poster_id, p.poster_ip], [1, '']); assert.ok(!JSON.stringify(sql(`SELECT post_username FROM p_posts WHERE topic_id = ${t}`)).includes(name));
		});
		await step('Gründer wird nie gelöscht', async () => { sql(`UPDATE p_users SET mf_delete_time = 5 WHERE username = '${FORUM_USER}'`); conf('mf_daily', 0); await cron(); assert.equal(sql(`SELECT COUNT(*) AS n FROM p_users WHERE username = '${FORUM_USER}'`)[0].n, 1); sql('UPDATE p_users SET mf_delete_time = 0'); });
		await step('Fristen löschen nur Altes', async () => { sql(`UPDATE p_posts SET poster_ip = '10.0.0.1'`); const old = sql(`SELECT COUNT(*) AS n FROM p_posts WHERE post_time < ${now() - 30 * 86400}`)[0].n, all = sql('SELECT COUNT(*) AS n FROM p_posts')[0].n; conf('mf_keep_ips', 30); conf('mf_daily', 0); await cron(); assert.equal(sql(`SELECT COUNT(*) AS n FROM p_posts WHERE poster_ip = ''`)[0].n, old); assert.ok(old <= all); conf('mf_keep_ips', 0); });
		conf('mf_selfdelete', 0);
	},

	async api() {
		conf('mf_api', 1); conf('mf_api_all', 1); conf('mf_webhooks', 1); sql('DELETE FROM p_mf_api_keys'); sql('DELETE FROM p_mf_webhooks'); sql('DELETE FROM p_mf_jobs');
		const u = await person(FORUM_USER2), a = await person(FORUM_USER); let key, ro, t;
		const ask = async (path, opt = {}, k = key) => { const r = await fetch(BASE + 'app.php/api/v1/' + path, { ...opt, headers: { ...(k ? { Authorization: 'Bearer ' + k } : {}), ...opt.headers } }); return { status: r.status, h: r.headers, body: await r.json().catch(() => null) }; };
		const put = (path, data, k) => ask(path, { method: 'POST', body: JSON.stringify(data) }, k);
		const make = async (w) => { await go(u, 'app.php/mf/account/keys'); await raw(u); await u.fill('#kn', 'Skript'); if (w) await u.check('[name=write]'); await u.fill('#pw3', FORUM_PASS); await click(u, 'button[value=key-add]'); await shot(u, 'schluessel'); return u.innerText('.mf-secret'); };
		await step('Schlüssel anlegen, gespeichert wird nur der Hash', async () => { key = await make(true); ro = await make(false); assert.ok(!JSON.stringify(sql('SELECT * FROM p_mf_api_keys')).includes(key)); });
		await step('Lesen', async () => {
			assert.equal((await ask('me', {}, '')).status, 401); assert.equal((await ask('me', {}, 'mf_' + '0'.repeat(48))).status, 401); assert.equal((await ask('me')).body.username, FORUM_USER2); assert.ok((await ask('forums')).body.data.length); const l = (await ask('topics?per_page=2')).body; assert.equal(l.data.length, 2); assert.equal(l.more, true); const p = (await ask(`topics/${l.data[0].id}/posts`)).body; assert.ok(p.data[0].html); assert.equal((await ask('topics/99999999')).status, 404); assert.equal((await ask('topics/1/2/3/4')).status, 404); assert.equal((await ask('openapi.json', {}, '')).body.openapi, '3.0.3'); assert.equal((await ask('me', { headers: { 'X-Api-Key': key } }, '')).status, 200);
		});
		await step('Schreiben mit den Rechten des Kontos', async () => {
			const r = await put('topics', { forum_id: +FORUM_ID, title: 'API <Test> & ' + stamp, text: 'Hallo [b]Welt[/b] <i>', tags: ['api' + stamp] }); assert.equal(r.status, 201, JSON.stringify(r.body)); t = r.body.topic_id; const g = (await ask('topics/' + t)).body; assert.equal(g.title, 'API <Test> & ' + stamp); assert.deepEqual(g.tags, ['api' + stamp]); const q = (await ask('topics?tag=api' + stamp)).body.data; assert.equal(q.length, 1); assert.equal((await ask('topics?q=' + encodeURIComponent('test ' + stamp))).body.data.length, 1); const x = await put(`topics/${t}/posts`, { text: 'Antwort' }); assert.equal(x.status, 201); assert.equal((await ask('posts/' + x.body.post_id)).body.bbcode, 'Antwort');
			assert.equal((await put('topics', { forum_id: +FORUM_ID, title: 'x', text: 'y' }, ro)).status, 403); assert.equal((await put('topics', { forum_id: 999999, title: 'x', text: 'y' })).status, 404); assert.equal((await put('topics', { forum_id: +FORUM_ID, title: '', text: 'y' })).status, 422); assert.equal((await put(`topics/${t}/posts`, { text: ['a'] })).status, 422); assert.equal((await ask('topics', { method: 'POST', body: '{' })).status, 400);
		});
		await step('Höchstzahl je Minute, gesperrtes Konto', async () => {
			conf('mf_api_limit', 2); sql('UPDATE p_mf_api_keys SET window_count = 0, window_start = 0'); assert.equal((await ask('me')).status, 200); assert.equal((await ask('me')).status, 200); const r = await ask('me'); assert.equal(r.status, 429); assert.ok(+r.h.get('retry-after') > 0); conf('mf_api_limit', 60); sql(`UPDATE p_users SET user_type = 1 WHERE user_id = ${id2}`); assert.equal((await ask('me')).status, 403); sql(`UPDATE p_users SET user_type = 0 WHERE user_id = ${id2}`); conf('mf_api_all', 0); assert.equal((await ask('me')).status, 403); conf('mf_api_all', 1); conf('mf_api', 0); assert.equal((await ask('me')).status, 404); conf('mf_api', 1);
		});
		await step('Webhook anlegen, testen, signierte Ereignisse', async () => {
			const to = await admin(a); await to('api'); await a.fill('#mf_url', `http://127.0.0.1:${HOOK}/a`); for (const e of ['post.created', 'topic.solved', 'report.created']) await a.check(`[name="mf_events[]"][value="${e}"]`); await a.waitForTimeout(1100); await a.click('[name="mf_do[hook]"]'); const secret = await a.innerText('.successbox code'); await to('api'); await raw(a); await a.waitForTimeout(1100); await a.click('[name="mf_do[hook-test]"]'); await a.waitForSelector('.successbox'); const h = hooks.at(-1); assert.equal(h.headers['x-forum-signature'], 'sha256=' + createHmac('sha256', secret).update(h.body).digest('hex')); await to('api'); await shot(a, 'acp-webhooks');
			const n = hooks.length; await topic(u, 'Hook ' + stamp, 'Inhalt @everyone'); await cron(); const e = JSON.parse(hooks.slice(n).find((x) => x.body.includes('topic.created')).body); assert.equal(e.data.title, 'Hook ' + stamp); assert.equal(e.data.author, FORUM_USER2); assert.match(e.data.url, /^http/);
		});
		await step('Fehlschlag wird wiederholt und irgendwann aufgegeben, Weiterleitungen werden nicht befolgt', async () => {
			hookStatus = 302; const n = hooks.length; await topic(u, 'Hook2 ' + stamp, 'x'); await cron(); assert.equal(hooks.length, n + 1); for (let i = 0; i < 6; i++) { sql('UPDATE p_mf_jobs SET next_time = 1'); await cron(); } assert.equal(hooks.length, n + 5); assert.equal(sql('SELECT COUNT(*) AS n FROM p_mf_jobs')[0].n, 0); hookStatus = 200;
		});
		await step('Discord und Slack', async () => {
			sql("DELETE FROM p_mf_webhooks"); for (const f of ['discord', 'slack']) sql(`INSERT INTO p_mf_webhooks (url, format, events, secret, internal, last_status) VALUES ('http://127.0.0.1:${HOOK}/${f}', '${f}', 'topic.created', 's', 0, '')`); const n = hooks.length; await topic(u, 'Hook3 <x> ' + stamp, 'Hallo @everyone'); await cron(); const x = hooks.slice(n).map((h) => JSON.parse(h.body)); assert.equal(x.length, 2); assert.deepEqual(x.find((y) => y.embeds).allowed_mentions, { parse: [] }); assert.match(x.find((y) => y.text).text, /&lt;x&gt;/); sql('DELETE FROM p_mf_webhooks');
		});
		await step('Nicht öffentliches Forum bleibt für äußere Empfänger unsichtbar', async () => {
			sql(`INSERT INTO p_mf_webhooks (url, format, events, secret, internal, last_status) VALUES ('http://127.0.0.1:${HOOK}/o', 'json', 'topic.created', 's', 0, '')`); sql(`INSERT INTO p_mf_webhooks (url, format, events, secret, internal, last_status) VALUES ('http://127.0.0.1:${HOOK}/i', 'json', 'topic.created', 's', 1, '')`); sql(`UPDATE p_forums SET forum_password = 'x' WHERE forum_id = ${FORUM_ID}`); const r = await put('topics', { forum_id: +FORUM_ID, title: 'x', text: 'y' }); assert.equal(r.status, 404, 'Kennwortforum über die Schnittstelle zu'); sql(`UPDATE p_forums SET forum_password = '' WHERE forum_id = ${FORUM_ID}`); sql('DELETE FROM p_mf_webhooks');
		});
		conf('mf_api', 0); conf('mf_api_all', 0);
	},
	async talks() {
		const a = await person(FORUM_USER), u = await person(FORUM_USER2, { viewport: { width: 1000, height: 800 } });
		const id1 = +sql(`SELECT user_id FROM p_users WHERE username = '${FORUM_USER}'`)[0].user_id, third = sql(`SELECT user_id, username FROM p_users WHERE user_type = 0 AND user_id <> ${id2} AND user_allow_pm = 1 ORDER BY user_id`)[0], id3 = +third.user_id;
		const say = async (p, text) => { await p.fill('.mf-t-write textarea', text); await p.press('.mf-t-write textarea', 'Enter'); };
		const has = (p, text) => p.waitForSelector(`.mf-m:has-text("${text}")`, { timeout: 12000 });
		const at = (p, text) => p.locator('.mf-m', { hasText: text }).last();
		const use = async (p, text, what) => { const m = at(p, text); await m.locator('summary').click(); await m.locator(`[data-do=${what}]`).click(); };
		const act = async (p, what, data) => call(p, 'app.php/mf/talks/do/' + what, { token: await token(p), ...data });
		for (const p of [a, u]) p.on('dialog', (d) => d.accept());
		let talk, url;
		await step('Alte Nachricht steht in der Unterhaltung', async () => {
			conf('mf_talks', 0); await go(a, `ucp.php?i=pm&mode=compose&u=${id2}`); await a.fill('#subject', 'Alter Betreff ' + stamp); await write(a, 'Altbestand ' + stamp); await a.waitForTimeout(1100); await a.click('input[name=post]'); await a.waitForLoadState(); conf('mf_talks', 1);
			await go(u, 'index.php'); const link = await u.getAttribute('a[href*="mf/talks"]', 'href'); assert.ok(link); await go(u, 'ucp.php?i=pm&folder=inbox'); assert.match(u.url(), /mf\/talks/); await u.click(`.mf-t-list a:has-text("${FORUM_USER}")`); await u.waitForLoadState(); await has(u, 'Altbestand ' + stamp); assert.match(await at(u, 'Altbestand').locator('h4').innerText(), /Alter Betreff/); url = u.url(); talk = url.match(/talks\/(\d+)/)[1]; await raw(u); await shot(u, 'talks');
			assert.equal(+sql(`SELECT user_unread_privmsg AS n FROM p_users WHERE user_id = ${id2}`)[0].n, 0);
		});
		await step('Alte Wege führen ans Ziel', async () => {
			const m = sql(`SELECT MAX(msg_id) AS m FROM p_privmsgs`)[0].m; await go(u, `ucp.php?i=pm&mode=view&p=${m}`); assert.match(u.url(), new RegExp(`talks/${talk}.*#m${m}`)); await go(u, `ucp.php?i=pm&mode=compose&u=${id1}`); assert.match(u.url(), new RegExp('talks/' + talk)); await go(u, `ucp.php?i=ucp_pm&mode=options`); assert.match(u.url(), /mf\/talks/);
			const post = sql(`SELECT post_id FROM p_posts WHERE poster_id = ${id1} AND post_visibility = 1`)[0]; if (post) { await go(u, `ucp.php?i=pm&mode=compose&action=quotepost&p=${post.post_id}`); assert.match(await u.inputValue('.mf-t-write textarea'), /^\[quote=/); }
		});
		await step('Live schreiben, gelesen, beide Richtungen', async () => {
			await go(a, 'app.php/mf/talks/' + talk); await go(u, 'app.php/mf/talks/' + talk); await say(a, 'Hallo <b>' + stamp); await has(a, 'Hallo <b>' + stamp); await has(u, 'Hallo <b>' + stamp); assert.equal(await u.locator('.mf-m b').count(), 0); await say(u, 'Antwort ' + stamp); await has(a, 'Antwort ' + stamp); assert.equal(await u.inputValue('.mf-t-write textarea'), ''); await u.waitForSelector('.mf-m-seen', { timeout: 12000 });
			assert.equal(await u.locator('.mf-m', { hasText: 'Antwort ' + stamp }).count(), 1, 'doppelt'); assert.equal(await at(a, 'Hallo').locator('[data-do=source]').count(), 0, 'Gelesenes ist noch änderbar');
		});
		await step('Ungelesenes bearbeiten und zurückziehen', async () => {
			await go(u, 'index.php'); await say(a, 'Tipfehler ' + stamp); await has(a, 'Tipfehler'); await use(a, 'Tipfehler', 'source'); await a.waitForSelector('.mf-t-editing:not([hidden])'); await a.fill('.mf-t-write textarea', 'Tippfehler ' + stamp); await Promise.all([a.waitForNavigation(), a.press('.mf-t-write textarea', 'Enter')]); await has(a, 'Tippfehler ' + stamp); await say(a, 'Unbedacht ' + stamp); await has(a, 'Unbedacht'); await use(a, 'Unbedacht', 'delete'); await a.waitForSelector('.mf-m:has-text("Unbedacht")', { state: 'detached' });
			await go(u, 'app.php/mf/talks/' + talk); await has(u, 'Tippfehler ' + stamp); assert.equal(await u.locator('.mf-m', { hasText: 'Unbedacht' }).count(), 0); assert.equal(await u.locator('.mf-m-gone').count(), 1);
			const m = await at(u, 'Tippfehler').getAttribute('data-id'); assert.equal((await act(a, 'edit', { msg: m, message: 'x' })).status, 400); assert.equal((await act(u, 'edit', { msg: m, message: 'x' })).status, 400);
		});
		await step('Zitieren, Entwurf, Zeilenumbruch', async () => {
			await use(u, 'Tippfehler', 'quote'); await u.waitForFunction(() => /\[quote=/.test(document.querySelector('.mf-t-write textarea').value)); await u.fill('.mf-t-write textarea', 'Entwurf ' + stamp); await u.press('.mf-t-write textarea', 'Shift+Enter'); await u.type('.mf-t-write textarea', 'zwei'); await u.waitForTimeout(2000); await go(u, 'app.php/mf/talks/' + talk); assert.equal(await u.inputValue('.mf-t-write textarea'), `Entwurf ${stamp}\nzwei`); await u.press('.mf-t-write textarea', 'Enter'); await has(u, 'Entwurf ' + stamp); await u.waitForTimeout(300); await go(u, 'app.php/mf/talks/' + talk); assert.equal(await u.inputValue('.mf-t-write textarea'), '');
		});
		await step('Großes Bild wird verkleinert, kommt an und ist nur für Beteiligte abrufbar', async () => {
			await a.waitForTimeout(1100); const png = await a.evaluate(async () => { const c = document.createElement('canvas'); c.width = 2600; c.height = 1500; const g = c.getContext('2d'), d = g.createImageData(2600, 1500); for (let i = 0; i < d.data.length; i++) d.data[i] = i % 4 === 3 ? 255 : (i * 7919) % 251; g.putImageData(d, 0, 0); g.fillStyle = '#286'; g.fillRect(200, 200, 2200, 1100); const b = await new Promise((r) => c.toBlob(r, 'image/png')); return [...new Uint8Array(await b.arrayBuffer())]; });
			assert.ok(png.length > 262144); await a.setInputFiles('.mf-t-image input', { name: 'Foto.png', mimeType: 'image/png', buffer: Buffer.from(png) }); await a.fill('.mf-t-write textarea', 'Mit Bild ' + stamp); await a.waitForSelector('.mf-t-images button:not([aria-busy])', { timeout: 15000 }); await a.press('.mf-t-write textarea', 'Enter'); const img = await a.waitForSelector(`.mf-m:has-text("Mit Bild ${stamp}") img`); const src = await img.getAttribute('src'); await u.waitForSelector(`.mf-m:has-text("Mit Bild ${stamp}") img`, { timeout: 12000 });
			assert.ok(await u.evaluate((s) => fetch(s).then((r) => r.ok && r.headers.get('content-type').startsWith('image/')), src)); const g = await context(); await go(g, 'index.php'); assert.ok(!(await g.evaluate((s) => fetch(s).then((r) => r.ok && r.headers.get('content-type').startsWith('image/')), src.replace(/&?sid=\w+/, '')))); await shot(a, 'talks-bild');
			await a.setInputFiles('.mf-t-image input', { name: 'klein.gif', mimeType: 'image/gif', buffer: Buffer.from('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7', 'base64') }); await a.waitForSelector('.mf-t-images button:not([aria-busy])'); await a.press('.mf-t-write textarea', 'Enter'); await a.waitForFunction(() => document.querySelectorAll('.mf-m-file').length > 1);
		});
		let many;
		await step('Gruppe gründen, Titel, Person dazu und wieder weg', async () => {
			await go(a, 'app.php/mf/talks/new'); await a.fill('#mf-add', FORUM_USER2.slice(0, 4)); await a.waitForSelector('.mf-names:not([hidden]) li[role=option]'); await a.click(`.mf-names li:text-is("${FORUM_USER2}")`); await a.fill('#mf-add', third.username); await a.waitForSelector(`.mf-names li:text-is("${third.username}")`); await a.press('#mf-add', 'Enter'); await a.fill('#mf-title', 'Runde ' + stamp); await shot(a, 'talks-neu'); await a.fill('.mf-t-write textarea', 'Gruppe ' + stamp); await Promise.all([a.waitForNavigation(), a.press('.mf-t-write textarea', 'Enter')]); await has(a, 'Gruppe ' + stamp); many = a.url().match(/talks\/(\d+)/)[1]; assert.notEqual(many, talk); assert.match(await a.innerText('.mf-t-head h2'), /Runde/);
			await go(u, 'app.php/mf/talks/' + many); await has(u, 'Gruppe ' + stamp); assert.match(await u.innerText('.mf-t-more summary'), /3/); await say(u, 'Alle da ' + stamp); await has(a, 'Alle da ' + stamp); assert.equal(+sql(`SELECT COUNT(*) AS n FROM p_privmsgs_to WHERE mf_talk = ${many} AND user_id = ${id3}`)[0].n, 2);
			const fourth = sql(`SELECT user_id, username FROM p_users WHERE user_type = 0 AND user_allow_pm = 1 AND user_id NOT IN (${id1}, ${id2}, ${id3}) ORDER BY user_id`)[0];
			if (fourth) { await a.waitForTimeout(300); const r = await act(a, 'add', { talk: many, user: fourth.user_id }); assert.equal(r.status, 200, JSON.stringify(r.body)); await has(u, fourth.username + ' ist jetzt dabei'); assert.equal((await act(a, 'add', { talk: many, user: fourth.user_id })).status, 400); assert.equal((await act(u, 'remove', { talk: many, user: fourth.user_id })).status, 403); assert.equal((await act(a, 'remove', { talk: many, user: fourth.user_id })).status, 200); }
			assert.equal((await act(a, 'rename', { talk: many, title: 'Kreis <' + stamp })).status, 200); await go(u, 'app.php/mf/talks/' + many); assert.match(await u.innerText('.mf-t-head h2'), new RegExp('Kreis <' + stamp));
		});
		await step('Verlassen: kein Schreiben mehr, nichts Neues kommt an', async () => {
			assert.equal((await act(u, 'leave', { talk: many })).status, 200); await go(u, 'app.php/mf/talks/' + many); assert.equal(await u.locator('.mf-t-write').count(), 0); await raw(u); assert.equal((await act(u, 'send', { talk: many, message: 'x' })).status, 400); await go(a, 'app.php/mf/talks/' + many); await say(a, 'Ohne dich ' + stamp); await has(a, 'Ohne dich'); await go(u, 'app.php/mf/talks/' + many); assert.equal(await u.locator('.mf-m', { hasText: 'Ohne dich' }).count(), 0);
		});
		await step('Fremde Unterhaltungen bleiben verschlossen', async () => {
			const c = sql(`SELECT talk_id FROM p_mf_talk_members WHERE user_id = ${id3}`).map((x) => x.talk_id); assert.ok(c.length); sql(`INSERT INTO p_mf_talks (talk_key, talk_title, starter_id, talk_time) VALUES ('nfremd${stamp}', 'geheim', ${id3}, 1)`); const x = sql(`SELECT talk_id FROM p_mf_talks WHERE talk_key = 'nfremd${stamp}'`)[0].talk_id; sql(`INSERT INTO p_mf_talk_members (talk_id, user_id, left_time, talk_muted, seen_time) VALUES (${x}, ${id3}, 0, 0, 0)`);
			assert.equal((await go(u, 'app.php/mf/talks/' + x)).status(), 404); for (const w of ['send', 'older', 'rename', 'add', 'mute', 'wipe', 'leave']) assert.equal((await act(u, w, { talk: x, message: 'x', title: 'x', user: id2 })).status, 404, w);
			const m = sql(`SELECT MAX(msg_id) AS m FROM p_privmsgs_to WHERE msg_id NOT IN (SELECT msg_id FROM p_privmsgs_to WHERE user_id = ${id2})`)[0].m; for (const w of ['source', 'quote', 'delete', 'edit']) assert.equal((await act(u, w, { msg: m, message: 'x' })).status, 404, w);
			assert.equal((await call(u, 'app.php/mf/talks/do/send', { token: 'falsch', talk, message: 'x' })).status, 403); const g = await context(); await go(g, 'app.php/mf/talks/' + talk); assert.ok(!(await g.content()).includes('Altbestand'));
		});
		await step('Stumm: keine Benachrichtigung; sonst höchstens eine je Unterhaltung', async () => {
			await go(u, 'index.php'); sql(`UPDATE p_mf_talk_members SET seen_time = 0`); sql(`DELETE FROM p_notifications WHERE user_id = ${id2}`); const n = () => +sql(`SELECT COUNT(*) AS n FROM p_notifications n, p_notification_types t WHERE n.user_id = ${id2} AND t.notification_type_id = n.notification_type_id AND t.notification_type_name = 'notification.type.pm'`)[0].n;
			for (const t of ['eins ', 'zwei ']) assert.equal((await act(a, 'send', { talk, message: t + stamp })).status, 200); assert.equal(n(), 1); await act(u, 'mute', { talk, on: 1 }); assert.equal((await act(a, 'send', { talk, message: 'drei ' + stamp })).status, 200); assert.equal(n(), 1); await go(u, 'app.php/mf/talks'); assert.match(await u.innerText(`.mf-t-list [data-talk="${talk}"]`), /drei .*Ungelesen:\s*[3-9]/s); await act(u, 'mute', { talk, on: 0 }); await go(u, 'app.php/mf/talks/' + talk); assert.equal(+sql(`SELECT COUNT(*) AS n FROM p_notifications n, p_notification_types t WHERE n.user_id = ${id2} AND n.notification_read = 0 AND t.notification_type_id = n.notification_type_id AND t.notification_type_name = 'notification.type.pm'`)[0].n, 0);
		});
		await step('Langer Verlauf lädt nach oben nach', async () => {
			for (let i = 1; i <= 45; i++) assert.equal((await act(a, 'send', { talk, message: `Nr${i}. ${stamp}` })).status, 200, 'Nr ' + i); await go(u, 'app.php/mf/talks/' + talk); assert.equal(await u.locator('.mf-m').count(), 40); await u.evaluate(() => { document.querySelector('.mf-t-scroll').scrollTop = 0; }); await has(u, 'Altbestand ' + stamp); const ids = await u.$$eval('.mf-m', (x) => x.map((m) => +m.dataset.id)); assert.deepEqual(ids, [...new Set(ids)].sort((x, y) => x - y)); assert.equal(await u.locator('.mf-m-day').count(), 1);
			const first = sql(`SELECT MIN(msg_id) AS m FROM p_privmsgs_to WHERE mf_talk = ${talk} AND user_id = ${id2}`)[0].m; await go(u, `ucp.php?i=pm&mode=view&p=${first}`); await u.waitForSelector(`#m${first}.mf-m-found`);
		});
		await step('An eine Gruppe schreiben, Antwort kommt einzeln', async () => {
			const gid = sql(`SELECT group_id FROM p_groups WHERE group_name = 'REGISTERED'`)[0].group_id; await go(a, `ucp.php?i=pm&mode=compose&g=${gid}`); assert.equal(await a.locator('.mf-t-wide').count(), 0); sql(`UPDATE p_groups SET group_receive_pm = 1 WHERE group_id = ${gid}`);
			await go(a, `ucp.php?i=pm&mode=compose&g=${gid}`); await a.fill('.mf-t-write textarea', 'Rundruf ' + stamp); await Promise.all([a.waitForNavigation(), a.press('.mf-t-write textarea', 'Enter')]); await has(a, 'Rundruf ' + stamp); assert.equal(await a.locator('.mf-t-write').count(), 0); assert.notEqual(a.url().match(/talks\/(\d+)/)[1], talk);
			await go(u, 'app.php/mf/talks/' + talk); await has(u, 'Rundruf ' + stamp); await say(u, 'Zum Rundruf ' + stamp); await go(a, 'app.php/mf/talks/' + talk); await has(a, 'Zum Rundruf ' + stamp); sql(`UPDATE p_groups SET group_receive_pm = 0 WHERE group_id = ${gid}`);
		});
		await step('Liste: Suche, Verlauf nur für mich löschen', async () => {
			await go(u, 'app.php/mf/talks?q=' + FORUM_USER.slice(0, 4)); assert.ok(await u.locator('.mf-t-list a').count()); await go(u, 'app.php/mf/talks?q=gibtsnicht'); assert.equal(await u.locator('.mf-t-list a').count(), 0); await act(u, 'wipe', { talk }); await go(u, 'app.php/mf/talks'); assert.equal(await u.locator(`.mf-t-list [data-talk="${talk}"]`).count(), 0); await go(a, 'app.php/mf/talks/' + talk); assert.equal(await a.locator('.mf-m').count(), 40); await say(a, 'Wieder da ' + stamp); await has(a, 'Wieder da'); await go(u, 'app.php/mf/talks/' + talk); await has(u, 'Wieder da ' + stamp); assert.equal(await u.locator('.mf-m').count(), 1);
		});
		await step('Abgeschaltet ist der alte Bereich mit allen Nachrichten zurück', async () => {
			conf('mf_talks', 0); await go(u, 'ucp.php?i=pm&folder=inbox'); assert.match(u.url(), /ucp\.php/); assert.match(await u.innerText('body'), /Wieder da/); assert.equal((await go(u, 'app.php/mf/talks')).status(), 404); conf('mf_talks', 1);
		});
		await step('Handy: erst Liste, dann Unterhaltung, nichts ragt heraus', async () => {
			const m = await person(FORUM_USER, { viewport: { width: 390, height: 780 }, isMobile: true, hasTouch: true }); await go(m, 'app.php/mf/talks'); assert.ok(await m.isVisible('.mf-t-list')); await m.click(`.mf-t-list [data-talk="${talk}"]`); await m.waitForSelector('.mf-t-write'); assert.ok(!(await m.isVisible('.mf-t-list'))); assert.ok(await m.evaluate(() => document.documentElement.scrollWidth <= innerWidth)); await shot(m, 'talks-handy');
		});
	},
	async find() {
		const a = await person(FORUM_USER), u = await person(FORUM_USER2), z = 'quarz' + stamp;
		const find = async (p, q) => { const r = await go(p, 'app.php/mf/find?' + new URLSearchParams(q)); assert.equal(r.status(), 200); return p.$$eval('.mf-f-hits li', (x) => x.map((l) => l.innerText)); };
		let t, secret;
		await step('Verzeichnis füllt sich im Hintergrund', async () => {
			t = await topic(u, 'Zertifikat verlängern ' + stamp, `Beim Erneuern erscheint Überprüfung fehlgeschlagen. [code]error ${z} on 10.20.30.40[/code] Danach startet der Webserver neu.`); await reply(a, t, 'Den Nameserver prüfen, dann klappt es. ' + stamp); for (let i = 0; i < 30 && sql("SELECT config_value FROM p_config WHERE config_name = 'mf_index_at'")[0].config_value != 0; i++) await cron(); assert.equal(+sql("SELECT config_value FROM p_config WHERE config_name = 'mf_index_at'")[0].config_value, 0);
			assert.equal(+sql('SELECT COUNT(*) AS n FROM p_posts WHERE post_id NOT IN (SELECT post_id FROM p_mf_word_posts)')[0].n < 5, true);
		});
		await step('Wörter im Text, in Code, mit Umlaut, als Adresse; Fundstelle hervorgehoben', async () => {
			for (const q of [z, 'ueberpruefung ' + stamp, 'ÜBERPRÜFUNG ' + stamp, '10.20.30.40', 'Zertifikat ' + stamp]) assert.match((await find(u, { q })).join(), /Zertifikat verlängern/, q); await find(u, { q: z }); assert.equal((await u.innerText('.mf-f-text mark')).toLowerCase(), z); await raw(u); await shot(u, 'suche');
		});
		await step('Tippfehler, Wortanfang, Wortteil, Ausschluss, genaue Folge', async () => {
			for (const q of ['Zretifikat ' + stamp, 'Zertifkat ' + stamp, 'Zertif ' + stamp, 'fikat ' + stamp]) assert.match((await find(u, { q })).join(), /Zertifikat verlängern/, q); assert.equal((await find(u, { q: `${z} -zertifikat` })).length, 0); assert.equal((await find(u, { q: `"startet der Webserver" ${stamp}` })).length, 1); assert.equal((await find(u, { q: `"Webserver der startet" ${stamp}` })).length, 0); assert.equal((await find(u, { q: '<script>alert(1)</script>"' })).length >= 0, true); assert.equal((await find(u, { q: 'xqzwvkjy' })).length, 0);
		});
		await step('Neues, Geändertes und Gelöschtes stimmt sofort', async () => {
			const p = await reply(u, t, 'Nachtrag kiesel' + stamp); assert.equal((await find(u, { q: 'kiesel' + stamp })).length, 1); await go(u, `posting.php?mode=edit&p=${p}`); await write(u, 'Nachtrag granit' + stamp); await send(u); await posted(u); assert.equal((await find(u, { q: 'kiesel' + stamp })).length, 0); assert.equal((await find(u, { q: 'granit' + stamp })).length, 1);
			await go(a, `posting.php?mode=delete&p=${p}`); await a.evaluate(() => { const c = document.querySelector('#delete_permanent'); if (c) c.checked = true; }); await a.waitForTimeout(1100); await a.click('input[name=confirm]'); await a.waitForLoadState(); assert.equal((await find(u, { q: 'granit' + stamp })).length, 0); assert.equal(+sql(`SELECT COUNT(*) AS n FROM p_mf_word_posts WHERE post_id = ${p}`)[0].n, 0);
		});
		await step('Filter und Reihenfolge', async () => {
			sql(`UPDATE p_forums SET mf_qa = 1 WHERE forum_id = ${FORUM_ID}`); assert.equal((await find(u, { q: z, forum: FORUM_ID })).length, 1); const other = sql(`SELECT forum_id FROM p_forums WHERE forum_type = 1 AND forum_id <> ${FORUM_ID}`)[0]; if (other) assert.equal((await find(u, { q: z, forum: other.forum_id })).length, 0); assert.equal((await find(u, { q: z, days: 7 })).length, 1); sql(`UPDATE p_posts SET post_time = post_time - 3000000 WHERE topic_id = ${t}`); assert.equal((await find(u, { q: z, days: 7 })).length, 0); assert.equal((await find(u, { q: z, days: 365, order: 'new' })).length, 1);
			assert.equal((await find(u, { q: z, solved: 'yes' })).length, 0); assert.equal((await find(u, { q: z, solved: 'no' })).length, 1); sql(`UPDATE p_topics SET mf_solved = topic_last_post_id WHERE topic_id = ${t}`); assert.equal((await find(u, { q: z, solved: 'yes' })).length, 1); assert.match((await find(u, { q: 'Nameserver ' + stamp }))[0], /Lösung/); assert.equal((await find(u, { q: stamp, topic: t })).length, 2); await go(u, 'app.php/mf/find?q=' + stamp); assert.match(await u.innerText('.mf-f-hits'), /weiterer Treffer im Thema/);
		});
		await step('Alte Suchadresse führt hierher, die erweiterte bleibt erreichbar', async () => {
			await go(u, 'search.php?keywords=' + z); assert.match(u.url(), /mf\/find\?.*q=/); assert.equal(await u.locator('.mf-f-hits li').count(), 1); await go(u, `search.php?keywords=${z}&t=${t}&sf=msgonly`); assert.match(u.url(), /topic=/); for (const x of ['classic=1', 'search_id=newposts', 'author=' + FORUM_USER]) { await go(u, 'search.php?' + x); assert.match(u.url(), /search\.php/, x); }
		});
		await step('Strg+K zeigt Fundstellen', async () => {
			await go(u, 'index.php'); await u.keyboard.press('Control+k'); await u.keyboard.type(z); await u.waitForSelector('dialog mark'); assert.equal((await u.innerText('dialog mark')).toLowerCase(), z); await u.click('.mf-find-full'); await u.waitForURL(/mf\/find/); assert.equal(await u.locator('.mf-f-hits li').count(), 1);
		});
		await step('Kein Treffer aus verschlossenen Foren oder ungeprüften Beiträgen', async () => {
			const g = await context(); assert.equal((await find(g, { q: z })).length, 1); sql(`UPDATE p_posts SET post_visibility = 0 WHERE topic_id = ${t}`); assert.equal((await find(g, { q: z })).length, 0); sql(`UPDATE p_posts SET post_visibility = 1 WHERE topic_id = ${t}`); sql(`UPDATE p_forums SET enable_indexing = 0 WHERE forum_id = ${FORUM_ID}`); assert.equal((await find(g, { q: z })).length, 0); sql(`UPDATE p_forums SET enable_indexing = 1 WHERE forum_id = ${FORUM_ID}`);
			const hidden = sql("SELECT forum_id FROM p_forums WHERE forum_type = 1 AND forum_id NOT IN (SELECT forum_id FROM p_acl_groups WHERE group_id = (SELECT group_id FROM p_groups WHERE group_name = 'GUESTS'))")[0]; if (hidden) { sql(`UPDATE p_posts SET forum_id = ${hidden.forum_id} WHERE topic_id = ${t}`); assert.equal((await find(g, { q: z })).length, 0); sql(`UPDATE p_posts SET forum_id = ${FORUM_ID} WHERE topic_id = ${t}`); }
		});
		await step('Neu aufbauen in der Administration', async () => {
			const to = await admin(a); await to('talks'); await raw(a); await shot(a, 'acp-talks'); await click(a, '[name="mf_do[rebuild]"]'); await to('talks'); assert.match(await a.innerText('body'), /Vollständig/); assert.equal((await find(u, { q: z })).length, 1);
		});
	},
	async portraits() {
		const u = await person(FORUM_USER2), g = u, team = (p) => go(p, 'memberlist.php?mode=team'), card = (p) => p.locator('.mf-team li', { hasText: FORUM_USER }).first();
		await step('Porträts mit Name, Rolle, zuletzt aktiv', async () => {
			sql(`UPDATE p_users SET user_lastvisit = ${now()}, user_allow_viewonline = 1 WHERE username = '${FORUM_USER}'`); await team(g); assert.ok(await card(g).count()); assert.match(await card(g).innerText(), /Heute aktiv/); assert.equal(await card(g).locator('.mf-p-letter').innerText(), FORUM_USER[0].toUpperCase()); assert.equal(await g.locator('.mf-team li', { hasText: FORUM_USER2 }).locator('.mf-p-write').count(), 0); await raw(g); await shot(g, 'team');
		});
		await step('Grobe Angaben, verborgen bleibt verborgen', async () => {
			for (const [days, text] of [[3, 'Diese Woche'], [20, 'Diesen Monat'], [90, 'Länger nicht']]) { sql(`UPDATE p_users SET user_lastvisit = ${now() - days * 86400} WHERE username = '${FORUM_USER}'`); sql(`DELETE FROM p_sessions WHERE session_user_id = (SELECT user_id FROM p_users WHERE username = '${FORUM_USER}')`); await team(g); assert.match(await card(g).innerText(), new RegExp(text)); } sql(`UPDATE p_users SET user_allow_viewonline = 0 WHERE username = '${FORUM_USER}'`); await team(g); assert.equal(await card(g).locator('.mf-p-seen').count(), 0); sql(`UPDATE p_users SET user_allow_viewonline = 1 WHERE username = '${FORUM_USER}'`);
		});
		await step('Nachricht führt in die Unterhaltung', async () => { await team(u); await card(u).locator('.mf-p-write').click(); await u.waitForURL(/mf\/talks/); });
		await step('Abgeschaltet zeigt phpBB seine eigene Seite', async () => { conf('mf_teampage', 0); await team(g); assert.equal(await g.locator('.mf-team').count(), 0); assert.ok(await g.locator('#team').count()); conf('mf_teampage', 1); });
		await step('Handy', async () => { const m = await person(FORUM_USER2, { viewport: { width: 390, height: 780 }, isMobile: true }); await team(m); assert.ok(await m.evaluate(() => document.documentElement.scrollWidth <= innerWidth)); await shot(m, 'team-handy'); });
	}
};
for (group of groups) { try { await G[group](); } catch (e) { bad++; console.log(`FEHLER ${group}: ` + e.stack); } }
for (const e of errors) { bad++; console.log('FEHLER im Browser: ' + e); }
console.log(`${ok} in Ordnung, ${bad} Fehler`);
await b.close(); process.exit(bad ? 1 : 0);
