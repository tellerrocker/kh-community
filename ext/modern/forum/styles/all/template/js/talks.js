/* Unterhaltungen: schreiben, mitlesen, Bilder, Teilnehmer */
document.addEventListener('DOMContentLoaded', () => {
	'use strict';
	const { $, $$, el, post, later, toast, read } = window.mf || {};
	const T = read && read('mf-talk');
	if (!T) return;
	const L = T.lang, D = read('mf-data') || { url: {} };
	const call = async (what, data) => {
		const body = new URLSearchParams(data);
		body.set('token', D.token);
		const r = await fetch(T.do.replace(/aktion(?=$|[?#])/, what), { method: 'POST', body, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } });
		const j = await r.json().catch(() => ({}));
		if (!r.ok) throw new Error(j.error || L.FAILED);
		return j;
	};
	const url = (id) => T.url.replace('999999999', id);
	const root = $('.mf-talks'), box = $('.mf-t-scroll[data-last]'), form = $('.mf-t-write'), list = $('.mf-t-list');
	const area = form && $('textarea', form), images = form && $('.mf-t-images', form), fail = form && $('.mf-t-error', form);
	const touch = matchMedia('(pointer: coarse)').matches;

	// Die Unterhaltung füllt genau den Platz unter dem Kopf des Forums
	const narrow = matchMedia('(max-width: 760px)'), open = root.classList.contains('mf-talks-open');
	const top = () => Math.round(root.getBoundingClientRect().top + scrollY);
	// Auf dem Handy rückt sie dafür ganz nach oben, unter eine mitlaufende Leiste
	const bar = () => { const e = document.elementsFromPoint(innerWidth / 2, 4).find((x) => /sticky|fixed/.test(getComputedStyle(x).position)); return e ? Math.round(e.getBoundingClientRect().bottom) : 0; };
	const lift = () => { if (narrow.matches && open) scrollTo(0, top() - bar() - 6); else scrollTo(0, 0); };
	const fit = () => root.style.setProperty('--mf-top', (narrow.matches && open ? bar() + 6 : top()) + 'px');
	fit();
	if (open) lift();
	addEventListener('resize', later(fit, 150));

	/* ---------- Verlauf ---------- */
	const down = () => { if (box) box.scrollTop = box.scrollHeight; };
	const near = () => box && box.scrollHeight - box.scrollTop - box.clientHeight < 120;
	const nodes = (html) => { const t = document.createElement('template'); t.innerHTML = html; return [...t.content.children]; };
	let seen = box ? +box.dataset.seen : 0, last = box ? +box.dataset.last : 0;
	const mark = () => {
		if (!box) return;
		$$('.mf-m-seen', box).forEach((x) => x.remove());
		const mine = $$('.mf-m-mine', box).filter((m) => +m.dataset.id <= seen && !$('.mf-m-gone', m)).pop();
		if (mine) $('.mf-m-foot', mine).append(el('span', { className: 'mf-m-seen' }, L.SEEN));
		// Gelesenes lässt sich weder ändern noch zurückziehen
		$$('.mf-m-mine', box).forEach((m) => { if (+m.dataset.id <= seen) { const e = $('[data-do="source"]', m), d = $('[data-do="delete"]', m); if (e) e.remove(); if (d && d.dataset.all) { delete d.dataset.all; d.textContent = L.DELETE; } } });
	};
	// Datumszeilen gibt es je Tag nur einmal, auch wenn Teile nachgeladen werden
	const days = () => { let day = ''; $$('.mf-m-day', box).forEach((d) => { if (d.dataset.day === day) d.remove(); day = d.dataset.day; }); };
	const append = (html) => {
		const stay = !near();
		for (const n of nodes(html)) if (!n.id || !document.getElementById(n.id)) box.append(n);
		days();
		if (!stay) down();
		mark();
		return stay;
	};
	if (box) {
		const go = location.hash.match(/^#m\d+$/) && $(location.hash, box);
		if (go) { go.classList.add('mf-m-found'); box.scrollTop += go.getBoundingClientRect().top - box.getBoundingClientRect().top - box.clientHeight / 3; lift(); } else down();
		// Bilder ohne feste Höhe schieben den Verlauf nach
		$$('img', box).forEach((i) => { if (!i.complete && !go) i.addEventListener('load', () => { if (near() || box.scrollTop === 0) down(); }, { once: true }); });
		mark();
		const earlier = $('.mf-t-earlier', box), more = $('button', earlier);
		more.addEventListener('click', async () => {
			more.disabled = true;
			try {
				const first = $('.mf-m', box), r = await call('older', { talk: T.id, before: first.dataset.id });
				const from = box.scrollHeight - box.scrollTop;
				earlier.after(...nodes(r.html));
				days();
				box.scrollTop = box.scrollHeight - from;
				earlier.hidden = !r.more;
				mark();
			} catch (e) { toast(e.message); }
			more.disabled = false;
		});
		box.addEventListener('scroll', later(() => { if (box.scrollTop < 60 && !earlier.hidden && !more.disabled) more.click(); }, 120), { passive: true });
	}

	/* ---------- Mitlesen ---------- */
	let newest = T.newest, unread = -1, timer = 0, active = Date.now(), asking = false, hint = null;
	const title = document.title.replace(/^\(\d+\) /, '');
	const news = async () => {
		clearTimeout(timer);
		if (document.hidden || asking || (box && 'away' in box.dataset)) return;
		asking = true;
		try {
			const r = await call('news', { talk: T.id, after: last, newest, count: unread, focus: document.hasFocus() ? 1 : 0 });
			if (r.html && box) {
				last = r.last;
				active = Date.now();
				if (append(r.html) && !hint) {
					hint = el('button', { type: 'button', className: 'mf-pill', onclick: () => { down(); hint.remove(); hint = null; } }, L.NEW_MESSAGES);
					document.body.append(hint);
				}
			}
			if (r.seen !== undefined && r.seen !== seen) { seen = r.seen; mark(); }
			if (r.list !== undefined && !new URLSearchParams(location.search).get('q') && !new URLSearchParams(location.search).get('start')) list.innerHTML = r.list;
			newest = r.newest; unread = r.unread;
			document.title = (r.unread ? '(' + r.unread + ') ' : '') + title;
			if (r.again) { asking = false; return news(); }
		} catch (e) { /* nächster Versuch folgt */ }
		asking = false;
		if (T.live) { const idle = Date.now() - active; timer = setTimeout(news, idle < 120000 ? 3000 : idle < 600000 ? 10000 : 30000); }
	};
	if (T.live) timer = setTimeout(news, 1500);
	const wake = () => { active = Date.now(); if (T.live) news(); };
	document.addEventListener('visibilitychange', () => { if (!document.hidden) wake(); });
	addEventListener('focus', wake);
	if (box) box.addEventListener('scroll', later(() => { if (hint && near()) { hint.remove(); hint = null; } }, 150), { passive: true });

	/* ---------- Schreiben ---------- */
	let editing = 0, sending = false;
	const files = []; // { id, node, job }
	const grow = () => { area.style.height = 'auto'; area.style.height = area.scrollHeight + 2 + 'px'; };
	const say = (text) => { fail.textContent = text || ''; fail.hidden = !text; };
	const to = () => $$('.mf-t-chip', form.parentNode).map((c) => c.dataset.user);
	if (form) {
		const key = 'm' + T.id, store = later(() => { if (T.id && D.url.draft && !editing) post(D.url.draft, { key, message: area.value }).catch(() => {}); }, 1200);
		if (T.draft && !area.value) area.value = T.draft;
		grow();
		if (!touch && (T.id || to().length || form.dataset.group)) { area.focus({ preventScroll: true }); area.setSelectionRange(area.value.length, area.value.length); }
		area.addEventListener('input', () => { grow(); store(); active = Date.now(); });
		area.addEventListener('keydown', (e) => {
			if (e.key === 'Enter' && !e.shiftKey && !e.isComposing && (!touch || e.ctrlKey || e.metaKey)) { e.preventDefault(); form.requestSubmit(); }
			if (e.key === 'Escape' && editing) stop();
		});
		const stop = () => { editing = 0; $('.mf-t-editing', form).hidden = true; $('button[type="submit"]', form).textContent = L.SEND; area.value = ''; grow(); };
		$('.mf-t-editing button', form).addEventListener('click', stop);
		form.addEventListener('submit', async (e) => {
			e.preventDefault();
			if (sending) return;
			say('');
			if (!editing && !area.value.trim() && !files.length) { area.focus(); return; }
			sending = true;
			const button = $('button[type="submit"]', form);
			button.disabled = true;
			try {
				await Promise.all(files.map((f) => f.job));
				const data = new URLSearchParams({ message: area.value });
				if (editing) {
					data.set('msg', editing);
					await call('edit', data);
					location.hash = ''; location.reload();
					return;
				}
				files.forEach((f) => f.id && data.append('files[]', f.id));
				if (T.id) data.set('talk', T.id);
				else {
					to().forEach((id) => data.append('to[]', id));
					const name = $('#mf-title');
					if (name) data.set('title', name.value);
					if (form.dataset.group) data.set('group', form.dataset.group);
				}
				const r = await call(T.id ? 'send' : 'start', data);
				store.stop();
				if (!T.id) { location.href = url(r.talk); return; }
				area.value = '';
				files.splice(0).forEach((f) => f.node.remove());
				images.hidden = true;
				grow();
				down();
				active = Date.now();
				if (box && 'away' in box.dataset) { location.href = url(T.id); return; }
				asking = false;
				await news();
				if (!T.live) newest = r.msg;
				down();
			} catch (x) { say(x.message); }
			sending = false;
			button.disabled = false;
			if (!touch) area.focus({ preventScroll: true });
		});

		/* ---------- Bilder ---------- */
		// Große Fotos vor dem Hochladen verkleinern, bis sie unter die Grenze des Forums passen
		const shrink = async (file) => {
			const most = { w: T.width || 2000, h: T.height || 2000 };
			if (file.type === 'image/gif') return file;
			const bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' }).catch(() => null);
			if (!bitmap) return file;
			let scale = Math.min(1, most.w / bitmap.width, most.h / bitmap.height, 2000 / Math.max(bitmap.width, bitmap.height));
			if (scale === 1 && (!T.max || file.size <= T.max)) return file;
			for (let i = 0; i < 9; i++, scale *= 0.8) {
				const c = el('canvas', { width: Math.max(1, Math.round(bitmap.width * scale)), height: Math.max(1, Math.round(bitmap.height * scale)) });
				const g = c.getContext('2d');
				g.fillStyle = '#fff'; g.fillRect(0, 0, c.width, c.height);
				g.drawImage(bitmap, 0, 0, c.width, c.height);
				const blob = await new Promise((r) => c.toBlob(r, 'image/jpeg', 0.84 - i * 0.03));
				if (blob && (!T.max || blob.size <= T.max)) return new File([blob], file.name.replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg' });
			}
			throw new Error(L.TOO_BIG);
		};
		const take = (all) => {
			for (const file of all) {
				if (!file.type.startsWith('image/') || files.length >= 10) continue;
				const item = { id: 0 };
				item.node = el('button', { type: 'button', title: L.REMOVE_IMAGE, onclick: () => { files.splice(files.indexOf(item), 1); item.node.remove(); images.hidden = !files.length; } });
				item.node.setAttribute('aria-label', L.REMOVE_IMAGE + ': ' + file.name);
				item.node.setAttribute('aria-busy', 'true');
				item.node.style.backgroundImage = `url(${URL.createObjectURL(file)})`;
				files.push(item);
				images.append(item.node);
				images.hidden = false;
				item.job = (async () => {
					try {
						const data = new FormData();
						data.append('token', D.token);
						data.append('fileupload', await shrink(file));
						const r = await fetch(T.do.replace(/aktion(?=$|[?#])/, 'upload'), { method: 'POST', body: data, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } });
						const j = await r.json().catch(() => ({}));
						if (!r.ok) throw new Error(j.error || L.FAILED);
						item.id = j.id;
						item.node.removeAttribute('aria-busy');
					} catch (x) { if (files.includes(item)) item.node.click(); say(x.message); }
				})();
			}
		};
		const pick = $('.mf-t-image input', form);
		if (pick) {
			pick.addEventListener('change', () => { take(pick.files); pick.value = ''; });
			area.addEventListener('paste', (e) => { const f = [...e.clipboardData.files].filter((x) => x.type.startsWith('image/')); if (f.length) { e.preventDefault(); take(f); } });
			const main = $('.mf-t-main');
			main.addEventListener('dragover', (e) => { if ([...e.dataTransfer.types].includes('Files')) { e.preventDefault(); form.classList.add('mf-drop'); } });
			main.addEventListener('dragleave', (e) => { if (!main.contains(e.relatedTarget)) form.classList.remove('mf-drop'); });
			main.addEventListener('drop', (e) => { if (e.dataTransfer.files.length) { e.preventDefault(); form.classList.remove('mf-drop'); take(e.dataTransfer.files); } });
		}

		/* ---------- Nachricht ändern oder zitieren ---------- */
		root.addEventListener('mf-text', (e) => {
			if (e.detail.edit) { editing = e.detail.edit; area.value = e.detail.text; $('.mf-t-editing', form).hidden = false; $('button[type="submit"]', form).textContent = L.STORE; }
			else area.value = (area.value ? area.value.replace(/\n*$/, '\n\n') : '') + e.detail.text;
			grow(); area.focus(); area.setSelectionRange(area.value.length, area.value.length);
		});
	}

	/* ---------- Teilnehmer suchen ---------- */
	const add = $('#mf-add');
	if (add) {
		const names = el('ul', { className: 'mf-names', role: 'listbox', id: 'mf-people', hidden: true });
		document.body.append(names);
		add.setAttribute('role', 'combobox'); add.setAttribute('aria-controls', 'mf-people'); add.setAttribute('aria-expanded', 'false');
		let found = [], at = 0, ask = 0;
		const hide = () => { names.hidden = true; add.setAttribute('aria-expanded', 'false'); found = []; ask++; };
		const point = () => [...names.children].forEach((n, i) => n.setAttribute('aria-selected', i === at));
		const chips = $('.mf-t-to');
		const drop = (chip) => chip.append(el('button', { type: 'button', 'aria-label': L.REMOVE_PERSON.replace('%s', chip.textContent), onclick: () => { chip.remove(); state(); add.focus(); } }, '×'));
		const state = () => { const n = $$('.mf-t-chip', chips).length, t = $('.mf-t-title'); if (t) t.hidden = n < 2; add.hidden = !T.many && n > 0; };
		if (chips) { $$('.mf-t-chip', chips).forEach(drop); state(); if (!$$('.mf-t-chip', chips).length && !touch) add.focus({ preventScroll: true }); }
		const choose = async (p) => {
			hide(); add.value = '';
			if (chips) {
				if (!$(`[data-user="${p.id}"]`, chips)) { const c = el('span', { className: 'mf-t-chip' }, p.name); c.dataset.user = p.id; drop(c); add.before(c); }
				state();
				(add.hidden ? area : add).focus();
			} else {
				try { await call('add', { talk: T.id, user: p.id }); location.reload(); } catch (x) { toast(x.message); }
			}
		};
		add.addEventListener('input', later(async () => {
			const q = add.value.trim(), id = ++ask;
			if (!q) return hide();
			const r = await call('people', { q }).catch(() => ({ people: [] }));
			if (id !== ask) return;
			found = r.people; at = 0;
			names.replaceChildren(...(found.length ? found.map((p) => el('li', { role: 'option', onmousedown: (e) => { e.preventDefault(); choose(p); } }, p.name)) : [el('li', {}, L.NO_PERSON)]));
			if (found.length) point();
			const b = add.getBoundingClientRect();
			names.hidden = false; add.setAttribute('aria-expanded', 'true');
			names.style.left = b.left + scrollX + 'px'; names.style.top = b.bottom + 4 + scrollY + 'px';
		}, 160));
		add.addEventListener('keydown', (e) => {
			if (e.key === 'Backspace' && !add.value && chips) { const c = $$('.mf-t-chip', chips).pop(); if (c) { c.remove(); state(); } }
			if (names.hidden) { if (e.key === 'Enter') e.preventDefault(); return; }
			if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { at = (at + (e.key === 'ArrowDown' ? 1 : -1) + found.length) % (found.length || 1); point(); }
			else if ((e.key === 'Enter' || e.key === 'Tab') && found[at]) choose(found[at]);
			else if (e.key === 'Escape') hide();
			else return;
			e.preventDefault();
		});
		add.addEventListener('blur', () => setTimeout(hide, 150));
	}

	/* ---------- Knöpfe ---------- */
	document.addEventListener('click', async (e) => {
		$$('.mf-talks details[open]').forEach((d) => { if (!d.contains(e.target)) d.open = false; });
		const b = e.target.closest('.mf-talks [data-do]');
		if (!b) return;
		const what = b.dataset.do, m = b.closest('.mf-m');
		const ask = { wipe: L.WIPE_ASK, leave: L.LEAVE_ASK, remove: L.REMOVE_ASK.replace('%s', b.dataset.name || ''), delete: b.dataset.all ? L.DELETE_ALL : L.DELETE_MINE }[what];
		if (ask && !confirm(ask)) return;
		b.disabled = true;
		try {
			if (m) {
				const id = m.dataset.id, r = await call(what, { msg: id });
				if (what === 'delete') m.remove();
				else if (form) root.dispatchEvent(new CustomEvent('mf-text', { detail: { text: r.text, edit: what === 'source' ? id : 0 } }));
				const d = b.closest('details'); if (d) d.open = false;
			} else {
				await call(what, { talk: T.id, on: b.dataset.on || 0, user: b.dataset.user || 0 });
				if (what === 'mute') { const on = b.dataset.on === '1'; b.dataset.on = on ? 0 : 1; b.textContent = on ? L.UNMUTE : L.MUTE; }
				else if (what === 'wipe') location.href = T.list;
				else location.reload();
			}
		} catch (x) { toast(x.message); }
		b.disabled = false;
	});
	document.addEventListener('keydown', (e) => { if (e.key === 'Escape') $$('.mf-talks details[open]').forEach((d) => { d.open = false; $('summary', d).focus(); }); });
	// Oben im Verlauf klappt das Menü nach unten auf
	root.addEventListener('toggle', (e) => { const menu = e.target.open && $('.mf-m-menu', e.target); if (menu && box) menu.classList.toggle('mf-down', e.target.getBoundingClientRect().top - box.getBoundingClientRect().top < menu.offsetHeight + 8); }, true);
	const rename = $('.mf-t-rename');
	if (rename) rename.addEventListener('submit', async (e) => { e.preventDefault(); try { await call('rename', { talk: T.id, title: $('input', rename).value }); location.reload(); } catch (x) { toast(x.message); } });
});
