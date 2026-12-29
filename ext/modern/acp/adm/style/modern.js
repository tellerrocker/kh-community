/* Modern Admin: Navigation, Suche, Formulare und Listen. Ohne dieses Skript bleibt alles mit phpBBs Bordmitteln bedienbar. */
(function () {
'use strict';

const $ = (s, r = document) => r.querySelector(s);
const $$ = (s, r = document) => [...r.querySelectorAll(s)];
const data = JSON.parse($('#ma-data').textContent);
const L = data.l;
const el = (tag, props = {}, ...kids) => { const n = Object.assign(document.createElement(tag), props); n.append(...kids); return n; };
const svg = (d) => { const t = document.createElement('template'); t.innerHTML = `<svg viewBox="0 0 24 24" aria-hidden="true">${d}</svg>`; return t.content.firstChild; };
const say = (text) => { const s = $('.ma-status'); s.textContent = text; s.classList.add('is-on'); clearTimeout(say.t); say.t = setTimeout(() => s.classList.remove('is-on'), 2600); };
const store = { get: () => { try { return localStorage.getItem('modern-acp-theme') || 'auto'; } catch (e) { return 'auto'; } }, set: (v) => { try { localStorage.setItem('modern-acp-theme', v); } catch (e) { /* gesperrt */ } } };

/* ---------- Darstellung ---------- */
$$('[name=ma_theme]').forEach((r) => {
	r.checked = r.value === store.get();
	r.addEventListener('change', () => { store.set(r.value); if (r.value === 'auto') document.documentElement.removeAttribute('data-theme'); else document.documentElement.dataset.theme = r.value; });
});

/* ---------- Seitenleiste ---------- */
const side = $('#ma-side');
const shade = $('.ma-shade');
const opener = $('.ma-side-open');
const narrow = matchMedia('(max-width: 1000px)');
function drawer(open) {
	side.classList.toggle('is-open', open);
	shade.hidden = !open;
	side.inert = narrow.matches && !open;
	$('#wrap').inert = narrow.matches && open;
	opener.setAttribute('aria-expanded', open);
	if (open) $('.ma-side-close').focus();
}
drawer(false);
narrow.addEventListener('change', () => drawer(false));
opener.addEventListener('click', () => drawer(true));
[shade, $('.ma-side-close')].forEach((n) => n.addEventListener('click', () => { drawer(false); opener.focus(); }));
const current = $('.ma-nav [aria-current]');
if (current) { const box = $('.ma-nav'); box.scrollTop += current.getBoundingClientRect().top - box.getBoundingClientRect().top - box.clientHeight / 2; }

/* Offene Menüs schließen: Klick daneben oder Esc */
const closeMenus = (except) => $$('.ma-user[open], .ma-more[open]').forEach((d) => { if (d !== except) d.open = false; });
document.addEventListener('click', (e) => closeMenus(e.target.closest('.ma-user, .ma-more')));
document.addEventListener('keydown', (e) => {
	if (e.key !== 'Escape') return;
	const open = $('.ma-user[open], .ma-more[open]');
	if (open) { open.open = false; $('summary', open).focus(); }
	else if (side.classList.contains('is-open')) { drawer(false); opener.focus(); }
});

/* ---------- Suche ---------- */
const find = $('.ma-find');
const input = $('input', find);
const list = $('#ma-results');
const seen = new Set();
const entries = [];
$$('.ma-nav a:not([data-duplicate])').forEach((a) => {
	const q = new URL(a.href).searchParams;
	const key = q.get('i') + '/' + q.get('mode');
	if (seen.has(key)) return;
	seen.add(key);
	const cat = $('summary', a.closest('details')).textContent.trim();
	entries.push({ title: a.textContent.trim(), path: cat, url: a.href, key });
});
const pages = new Map(entries.map((e) => [e.key, e]));
data.settings.forEach(([field, module, mode, title]) => {
	const page = pages.get(module + '/' + mode);
	if (page && title) entries.push({ title, path: page.path + ' › ' + page.title, url: page.url + '#ma-' + field, setting: true });
});
const fold = (s) => s.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/ß/g, 'ss');
entries.forEach((e) => { e.t = fold(e.title); e.p = fold(e.path); });
let active = 0;

function results(query) {
	const words = fold(query).split(/\s+/).filter(Boolean);
	if (!words.length) return entries.filter((e) => !e.setting).slice(0, 8);
	const found = [];
	entries.forEach((e) => {
		let score = e.setting ? 0 : 3;
		for (const w of words) {
			const i = e.t.indexOf(w);
			if (i === 0) score += 10;
			else if (i > 0) score += /[\s\-(/„]/.test(e.t[i - 1]) ? 7 : 3;
			else if (e.p.includes(w)) score += 1;
			else return;
		}
		if (e.t === words.join(' ')) score += 10;
		found.push([score - e.t.length / 100, e]);
	});
	const out = found.sort((a, b) => b[0] - a[0]).slice(0, 30).map((f) => f[1]);
	const users = pages.get('acp_users/overview');
	if (users) out.push({ title: L.user.replace('%s', query.trim()), path: users.title, url: users.url + '&username=' + encodeURIComponent(query.trim()) });
	return out;
}
function mark(i) {
	const items = $$('li', list);
	active = items.length ? (i + items.length) % items.length : 0;
	items.forEach((n, k) => n.setAttribute('aria-selected', k === active));
	if (items[active]) { input.setAttribute('aria-activedescendant', items[active].id); items[active].scrollIntoView({ block: 'nearest' }); } else input.removeAttribute('aria-activedescendant');
}
function render() {
	const hits = results(input.value);
	list.replaceChildren(...hits.map((e, i) => {
		const li = el('li', { id: 'ma-r' + i }, el('a', { href: e.url, tabIndex: -1 }, el('span', { textContent: e.title }), el('small', { textContent: e.path })));
		li.setAttribute('role', 'option');
		li.addEventListener('mousemove', () => { if (active !== i) mark(i); });
		li.addEventListener('click', () => setTimeout(() => find.close()));
		return li;
	}));
	$('.ma-find-empty').hidden = hits.length > 0;
	mark(0);
}
function openFind() { if (find.open) return; drawer(false); input.value = ''; render(); find.showModal(); }
const mac = /Mac|iP(hone|ad)/.test(navigator.platform);
$('.ma-search-btn kbd').textContent = mac ? '⌘K' : (document.documentElement.lang.startsWith('de') ? 'Strg K' : 'Ctrl K');
$('.ma-search-btn').addEventListener('click', openFind);
input.addEventListener('input', render);
input.addEventListener('keydown', (e) => {
	if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); mark(active + (e.key === 'ArrowDown' ? 1 : -1)); }
	else if (e.key === 'Enter') { e.preventDefault(); const a = $$('a', list)[active]; if (a) a.click(); }
});
find.addEventListener('click', (e) => { if (e.target === find) find.close(); });
document.addEventListener('keydown', (e) => { if ((e.ctrlKey || e.metaKey) && !e.altKey && !e.shiftKey && e.key.toLowerCase() === 'k') { e.preventDefault(); openFind(); } });

/* Sprung zu einer einzelnen Einstellung */
function jump() {
	const m = /^#ma-(\w+)$/.exec(location.hash);
	const field = m && ($(`[name="config[${m[1]}]"]`) || document.getElementById(m[1]));
	const row = field && field.closest('dl');
	if (!row) return;
	$$('.is-target').forEach((n) => n.classList.remove('is-target'));
	row.classList.add('is-target');
	row.scrollIntoView({ block: 'center' });
	const target = $('.ma-switch', row) || $('input:not([type=hidden]), select, textarea', row);
	if (target) target.focus({ preventScroll: true });
}

/* ---------- Schalter statt Ja/Nein ---------- */
const plain = (n) => n.textContent.replace(/\u00a0/g, ' ').trim();
let switches = 0;
const syncs = [];
$$('#main input[type=radio][value="1"]').forEach((on) => {
	const box = on.closest('dd');
	if (!box || !on.form || on.closest('.permissions')) return;
	const group = $$('input[type=radio]', on.form).filter((r) => r.name === on.name);
	const off = group.find((r) => r.value === '0');
	const [yes, no] = [on.closest('label'), off && off.closest('label')];
	if (group.length !== 2 || !yes || !no || yes === no || !box.contains(no)) return;
	const kind = data.yes.indexOf(plain(yes));
	if (kind < 0 || plain(no) !== data.no[kind]) return;

	const btn = el('button', { type: 'button', className: 'ma-switch', id: 'ma-switch-' + (++switches), disabled: on.disabled }, el('i'), el('span'));
	btn.setAttribute('role', 'switch');
	const sync = () => { btn.setAttribute('aria-checked', on.checked); $('span', btn).textContent = plain(on.checked ? yes : no); };
	btn.addEventListener('click', () => { (on.checked ? off : on).click(); sync(); });
	group.forEach((r) => r.addEventListener('change', sync));
	yes.hidden = no.hidden = true;
	(yes.compareDocumentPosition(no) & 4 ? yes : no).before(btn);
	const label = $('dt label', box.closest('dl'));
	if (label && (!label.htmlFor || group.some((r) => r.id === label.htmlFor))) label.htmlFor = btn.id;
	syncs.push(sync);
	sync();
});

/* ---------- Ungespeicherte Änderungen ---------- */
const state = (form) => JSON.stringify([...new FormData(form)].map(([k, v]) => [k, typeof v === 'string' ? v : v.name]));
let dirty = null;
const checks = [];
let leaving = false;
const bar = el('div', { className: 'ma-save', hidden: true }, el('p', { textContent: L.unsaved }), el('button', { type: 'button', className: 'button2', textContent: L.discard }), el('button', { type: 'button', className: 'button1', textContent: L.save }));
bar.setAttribute('role', 'region');
bar.setAttribute('aria-label', L.unsaved);
document.body.append(bar);
const trackable = (f) => (f.getAttribute('method') || '').toLowerCase() === 'post' && !f.matches('#confirm, #list, #set-permissions, [data-ajax]') && $('.submit-buttons input[type=submit]', f) && $('dl :is(input:not([type=hidden], [type=submit]), select, textarea)', f);
$$('#main form').filter(trackable).forEach((form) => {
	let base = null;
	const check = () => {
		const changed = state(form) !== base;
		if (changed) dirty = form; else if (dirty === form) dirty = null;
		bar.hidden = !dirty;
		document.body.classList.toggle('has-save', !!dirty);
	};
	const later = () => setTimeout(check);
	checks.push(() => { if (base !== null) check(); });
	setTimeout(() => { base = state(form); ['input', 'change', 'click'].forEach((t) => form.addEventListener(t, later)); }, 300);
	form.addEventListener('reset', () => setTimeout(() => { syncs.forEach((s) => s()); check(); }));
	form.addEventListener('submit', () => { leaving = true; });
});
/* phpBBs Knöpfe heißen „submit“ und „reset“ und verdecken die gleichnamigen Methoden des Formulars */
const proto = HTMLFormElement.prototype;
const submit = proto.submit;
proto.submit = function () { if (this === dirty) leaving = true; return submit.call(this); };
const [discard, save] = $$('button', bar);
discard.addEventListener('click', () => { if (dirty) proto.reset.call(dirty); });
save.addEventListener('click', () => { if (dirty) proto.requestSubmit.call(dirty, $('.submit-buttons input[type=submit]', dirty)); });
addEventListener('beforeunload', (e) => { if (leaving) return; checks.forEach((c) => c()); if (dirty) { e.preventDefault(); e.returnValue = ''; } });
addEventListener('pageshow', () => { leaving = false; });

/* ---------- Aktionen in Listen ---------- */
const DOTS = '<circle cx="5" cy="12" r="1.2"/><circle cx="12" cy="12" r="1.2"/><circle cx="19" cy="12" r="1.2"/>';
const GRIP = '<path d="M9 6h.01M15 6h.01M9 12h.01M15 12h.01M9 18h.01M15 18h.01"/>';
$$('#main table td').filter((td) => $('i.acp-icon', td)).forEach((td) => {
	const icons = $$('i.acp-icon', td);
	const links = icons.map((i) => i.closest('a')).filter(Boolean);
	if (!links.length) return;
	links.forEach((a) => { const i = $('i.acp-icon', a); a.append(el('span', { textContent: i.title })); a.classList.add('ma-act'); if (i.classList.contains('acp-icon-delete')) a.classList.add('is-danger'); i.hidden = true; });
	const [up, down] = ['row_up', 'row_down'].map((k) => links.find((a) => a.dataset.ajax === k));
	const edit = links.find((a) => $('.acp-icon-settings', a));
	const menu = links.filter((a) => a !== edit);
	const wrap = el('div', { className: 'ma-acts' });
	const extra = [...td.childNodes].filter((n) => (n.nodeType === 1 ? n.tagName !== 'DFN' && !$('i.acp-icon', n) && !n.matches('i.acp-icon') : plain(n).replace(/[|·•]/g, '').trim()));
	const dfn = $(':scope > dfn', td);
	if (edit) wrap.append(edit);
	if (menu.length > 1) {
		const more = el('details', { className: 'ma-more' }, el('summary', {}, svg(DOTS)), el('div', { className: 'ma-pop' }, ...menu));
		$('summary', more).setAttribute('aria-label', L.more);
		more.addEventListener('toggle', () => { if (more.open) { more.classList.toggle('is-up', $('.ma-pop', more).getBoundingClientRect().bottom > innerHeight); } else more.classList.remove('is-up'); });
		menu.forEach((a) => a.addEventListener('click', () => { more.open = false; }));
		wrap.append(more);
	} else wrap.append(...menu);
	wrap.prepend(...extra);
	td.replaceChildren(...(dfn ? [dfn] : []), wrap);
	td.classList.add('ma-actions');
	if (up && down) grip(td.closest('tr'), up, down);
});

/* ---------- Reihenfolge per Ziehen ---------- */
function grip(row, up, down) {
	const cell = row.cells[0];
	const btn = el('button', { type: 'button', className: 'ma-grip', title: L.drag }, svg(GRIP));
	btn.setAttribute('aria-label', L.drag);
	cell.prepend(btn);
	cell.classList.add('has-grip');
	const movable = (r) => r && $('.ma-grip', r);
	const index = () => [...row.parentNode.rows].indexOf(row);

	btn.addEventListener('keydown', (e) => {
		const dir = { ArrowUp: -1, ArrowDown: 1 }[e.key];
		if (!dir) return;
		e.preventDefault();
		const other = dir < 0 ? row.previousElementSibling : row.nextElementSibling;
		if (busy || !movable(other)) return;
		if (dir < 0) other.before(row); else other.after(row);
		btn.focus();
		send(dir < 0 ? up : down, 1);
	});
	btn.addEventListener('pointerdown', (e) => {
		if (busy || e.button) return;
		e.preventDefault();
		const start = index();
		row.classList.add('is-dragged');
		const move = (ev) => {
			const [prev, next] = [row.previousElementSibling, row.nextElementSibling];
			const mid = (r) => { const b = r.getBoundingClientRect(); return b.top + b.height / 2; };
			if (movable(prev) && ev.clientY < mid(prev)) prev.before(row);
			else if (movable(next) && ev.clientY > mid(next)) next.after(row);
			if (ev.clientY < 90) scrollBy(0, -12); else if (ev.clientY > innerHeight - 50) scrollBy(0, 12);
		};
		const end = (ev) => {
			removeEventListener('pointermove', move);
			['pointerup', 'pointercancel'].forEach((t) => removeEventListener(t, end));
			row.classList.remove('is-dragged');
			const steps = index() - start;
			if (ev.type === 'pointercancel') { const rows = [...row.parentNode.rows].filter((r) => r !== row); if (rows[start]) rows[start].before(row); else row.parentNode.append(row); }
			else if (steps) send(steps < 0 ? up : down, Math.abs(steps));
		};
		// Am Fenster statt am Griff: Beim Umsetzen der Zeile verlöre der Griff die Zeigerereignisse
		addEventListener('pointermove', move);
		['pointerup', 'pointercancel'].forEach((t) => addEventListener(t, end));
	});
}
let busy = false;
/* phpBB kennt nur „einen Schritt hoch/runter“, deshalb nacheinander über dessen eigene Links */
async function send(link, steps) {
	busy = true;
	document.body.classList.add('is-busy');
	try {
		while (steps--) {
			const r = await fetch(link.href, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
			const answer = await r.json();
			if (!r.ok || !answer.success) throw new Error('move');
		}
		say(L.saved);
	} catch (e) {
		say(L.failed);
		setTimeout(() => location.reload(), 1800);
	}
	busy = false;
	document.body.classList.remove('is-busy');
}

/* Lange Tabellen ohne phpBBs Handy-Darstellung seitlich scrollbar machen */
$$('#main table.not-responsive').forEach((t) => { if (!t.closest('.tablewrap')) { const w = el('div', { className: 'ma-scroll' }); t.before(w); w.append(t); } });

addEventListener('hashchange', jump);
setTimeout(jump, 50);
})();
