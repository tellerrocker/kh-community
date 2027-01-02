/* Modern Forum: Reaktionen, Erwähnungen, Lösungen, Live-Ansicht, Entwürfe, Vorschau, Suche, App und Push */
(() => {
	'use strict';
	const read = (id) => { const e = document.getElementById(id); return e ? JSON.parse(e.textContent) : null; };
	const D = read('mf-data');
	if (!D) return;
	const U = D.url, L = D.lang;
	const $ = (s, r = document) => r.querySelector(s);
	const $$ = (s, r = document) => [...r.querySelectorAll(s)];
	const el = (tag, props = {}, ...kids) => {
		const e = document.createElement(tag);
		for (const k in props) { if (k in e && k !== 'list') e[k] = props[k]; else e.setAttribute(k, props[k]); }
		e.append(...kids.filter((x) => x !== null && x !== undefined && x !== false));
		return e;
	};
	const json = async (r) => { const d = await r.json().catch(() => ({})); if (!r.ok) throw new Error(d.error || L.FAILED); return d; };
	const headers = { 'X-Requested-With': 'XMLHttpRequest' };
	const get = (url, params, signal) => fetch(url + (url.includes('?') ? '&' : '?') + new URLSearchParams(params), { headers, signal, credentials: 'same-origin' }).then(json);
	const post = (url, params, signal) => fetch(url, { method: 'POST', headers, signal, credentials: 'same-origin', body: new URLSearchParams({ token: D.token, ...params }) }).then(json);
	const later = (f, ms) => { let t; const g = (...a) => { clearTimeout(t); t = setTimeout(f, ms, ...a); }; g.stop = () => clearTimeout(t); return g; };

	const toast = (text) => {
		const t = el('div', { className: 'mf-toast', role: 'alert' }, text);
		document.body.append(t);
		setTimeout(() => t.remove(), 6000);
	};

	// Werkzeug für more.js und account.js
	window.mf = { $, $$, el, get, post, later, toast, read, L };

	/* Akzent ist die Verweisfarbe des Styles: passt zu jedem Style, auch im Dunkelmodus */
	const accent = () => {
		const probe = el('a', { href: '#', hidden: false });
		probe.style.cssText = 'position:absolute;visibility:hidden;transition:none';
		const host = $('.postbody .content, #page-body, body');
		host.append(probe);
		const c = getComputedStyle(probe).color;
		probe.remove();
		document.documentElement.style.setProperty('--mf-accent', c);
		const bg = (n) => { for (; n; n = n.parentElement) { const b = getComputedStyle(n).backgroundColor; if (!/, 0\)$|transparent/.test(b)) return b; } return '#fff'; };
		const surface = bg($('.post') || $('.panel') || $('.forumbg li.row, .forumbg, .forabg') || document.body);
		const [r, g, b] = surface.match(/[\d.]+/g).map(Number);
		document.documentElement.style.setProperty('--mf-surface', surface);
		document.documentElement.style.setProperty('--mf-ink', r * 0.3 + g * 0.59 + b * 0.11 > 140 ? '#1a1f24' : '#eef1f3');
	};
	accent();
	new MutationObserver(accent).observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme', 'class'] });
	matchMedia('(prefers-color-scheme: dark)').addEventListener('change', accent);

	/* ---------- Reaktionen ---------- */
	if (U.react) {
		let menu = null;
		const close = (focus) => {
			if (!menu) return;
			const b = menu.button;
			b.setAttribute('aria-expanded', 'false');
			menu.remove();
			menu = null;
			if (focus) b.focus();
		};
		const send = async (box, name) => {
			if (box.dataset.busy) return;
			box.dataset.busy = '1';
			try {
				const r = await post(U.react, { post: box.dataset.post, reaction: name });
				const fresh = el('div'); fresh.innerHTML = r.html;
				box.replaceWith(fresh.firstElementChild);
				const again = $(`.mf-react[data-post="${box.dataset.post}"] [data-r="${name}"]`) || $(`.mf-react[data-post="${box.dataset.post}"] .mf-r-add`);
				if (again) again.focus({ preventScroll: true });
			} catch (e) { delete box.dataset.busy; toast(e.message); }
		};
		document.addEventListener('click', (e) => {
			const b = e.target.closest('button.mf-r');
			if (!b) { if (menu && !menu.contains(e.target)) close(); return; }
			const box = b.closest('.mf-react');
			if (b.dataset.r) { close(); send(box, b.dataset.r); return; }
			if (menu) { const same = menu.button === b; close(); if (same) return; }
			menu = el('div', { className: 'mf-menu', role: 'menu' }, ...D.reactions.map(([name, sign, title]) => el('button', { type: 'button', role: 'menuitem', title, 'aria-label': title, onclick: () => { close(); send(box, name); } }, sign)));
			menu.button = b;
			b.setAttribute('aria-expanded', 'true');
			box.append(menu);
			const over = menu.getBoundingClientRect().right - document.documentElement.clientWidth + 8;
			if (over > 0) menu.style.marginInlineStart = -over + 'px';
			menu.firstElementChild.focus();
		});
		document.addEventListener('keydown', (e) => {
			if (!menu) return;
			const items = [...menu.children], i = items.indexOf(document.activeElement);
			if (e.key === 'Escape') close(true);
			else if (e.key === 'ArrowRight' || e.key === 'ArrowLeft') { e.preventDefault(); items[(i + (e.key === 'ArrowRight' ? 1 : -1) + items.length) % items.length].focus(); }
			else if (e.key === 'Tab') close();
		});
	}

	/* ---------- Lösung ---------- */
	if (U.solve) {
		document.addEventListener('click', async (e) => {
			const b = e.target.closest('.mf-solve');
			if (!b || b.disabled) return;
			b.disabled = true;
			try { await post(U.solve, { post: b.dataset.post }); location.reload(); } catch (x) { b.disabled = false; toast(x.message); }
		});
	}

	/* ---------- Neue Antworten ohne Neuladen ---------- */
	const live = read('mf-live');
	if (live && U.news) {
		let last = live.last, timer = 0, since = Date.now(), pill = null, unseen = 0;
		const title = document.title;
		const wake = (area) => {
			if (!window.jQuery) return;
			if (typeof window.parseDocument === 'function') window.parseDocument(jQuery(area));
			if (window.phpbb && phpbb.registerDropdown) jQuery(area).find('.dropdown-container').each(function () {
				phpbb.registerDropdown(jQuery(this).find('.dropdown-trigger').first(), jQuery(this).find('.dropdown').first(), { direction: 'auto', verticalDirection: 'auto' });
			});
		};
		const show = (n, url) => {
			if (pill) pill.remove();
			pill = el('a', { className: 'mf-pill', href: url, role: 'status' }, n === 1 ? L.NEW_REPLY : L.NEW_REPLIES.replace('%d', n));
			pill.addEventListener('click', () => setTimeout(() => { if (pill) pill.remove(); pill = null; }));
			document.body.append(pill);
		};
		const check = async () => {
			clearTimeout(timer);
			if (document.hidden) return;
			try {
				const r = await get(U.news, { topic: live.topic, after: last });
				if (r.count) {
					last = r.last;
					unseen += r.count;
					let added = [];
					if (live.end) {
						const here = new URL(location.href); here.hash = '';
						const page = new DOMParser().parseFromString(await (await fetch(here, { credentials: 'same-origin' })).text(), 'text/html');
						const known = new Set($$('.post[id^="p"]').map((p) => p.id));
						let at = $$('.post[id^="p"]').pop();
						for (const p of $$('.post[id^="p"]', page)) {
							if (known.has(p.id) || !at) continue;
							const fresh = document.importNode(p, true);
							fresh.classList.add('mf-fresh');
							at.after(fresh);
							at = fresh;
							added.push(fresh);
							wake(fresh);
						}
						live.end = added.length > 0 && !!page.getElementById('p' + r.last);
					}
					const below = added.find((p) => p.getBoundingClientRect().top > innerHeight - 80);
					if (!added.length || below) show(unseen, added.length ? '#' + added[0].id : r.url);
					if (!added.length || below || document.hidden) document.title = '(' + unseen + ') ' + title; else unseen = 0;
				}
			} catch (e) { /* nächster Versuch folgt */ }
			// Wer lange nichts tut, fragt seltener
			timer = setTimeout(check, live.every * 1000 * (Date.now() - since > 600000 ? 4 : 1));
		};
		document.addEventListener('visibilitychange', () => { if (!document.hidden) { since = Date.now(); check(); } else clearTimeout(timer); });
		addEventListener('scroll', later(() => { since = Date.now(); if (unseen && innerHeight + scrollY > document.documentElement.scrollHeight - 400 && live.end) { unseen = 0; document.title = title; if (pill) pill.remove(); pill = null; } }, 200), { passive: true });
		timer = setTimeout(check, live.every * 1000);
		window.mfCheck = check;
	}

	/* ---------- Entwürfe ---------- */
	const form = $('#postform, #qr_postform');
	const area = form && $('textarea[name="message"]', form);
	const subject = form && $('input[name="subject"]', form);
	const draft = read('mf-draft');
	if (draft && area && U.draft) {
		const note = $('.mf-draft', form);
		const say = (...x) => { note.replaceChildren(...x); note.hidden = !x.length; };
		const button = (text, f) => el('button', { type: 'button', className: 'mf-link', onclick: f }, text);
		let sent = false, kept = area.value, running = null;
		const data = () => ({ key: draft.key, subject: subject ? subject.value : '', message: area.value });
		const save = async () => {
			if (sent || area.value === kept) return;
			const d = data();
			if (running) running.abort();
			running = new AbortController();
			try {
				const r = await post(U.draft, d, running.signal);
				kept = d.message;
				say(...(r.time ? [L.DRAFT_SAVED.replace('%s', r.time)] : []));
			} catch (e) { if (e.name !== 'AbortError') say(L.DRAFT_FAILED); }
		};
		const soon = later(save, 1500);
		form.addEventListener('input', soon);
		form.addEventListener('submit', (e) => {
			if (e.defaultPrevented) return;
			const name = e.submitter && e.submitter.name;
			sent = true;
			soon.stop();
			if (running && name === 'post') running.abort();
		});
		// Beim Verlassen sofort sichern. beforeunload kommt früher und damit zuverlässiger an, auf Handys gibt es nur pagehide.
		const leave = () => {
			if (sent || area.value === kept) return;
			kept = area.value;
			if (running) running.abort();
			fetch(U.draft, { method: 'POST', headers, keepalive: true, credentials: 'same-origin', body: new URLSearchParams({ token: D.token, ...data() }) }).catch(() => { kept = null; });
		};
		addEventListener('beforeunload', leave);
		addEventListener('pagehide', leave);
		document.addEventListener('visibilitychange', () => { if (document.hidden) leave(); });
		addEventListener('pageshow', (e) => { if (e.persisted) sent = false; });

		if (draft.saved && draft.saved.message !== area.value) {
			const before = { message: area.value, subject: subject ? subject.value : '' };
			const use = () => { area.value = draft.saved.message; if (subject && draft.saved.subject) subject.value = draft.saved.subject; kept = area.value; restored(); };
			const drop = () => { area.value = before.message; if (subject) subject.value = before.subject; kept = area.value; soon.stop(); post(U.draft, { key: draft.key, message: '' }).catch(() => {}); say(); area.focus(); };
			const restored = () => say(L.DRAFT_RESTORED.replace('%s', draft.time) + ' ', button(L.DRAFT_DISCARD, drop));
			if (area.value.trim() === '') use();
			else say(L.DRAFT_FOUND.replace('%s', draft.time) + ' ', button(L.DRAFT_USE, use), ' ', button(L.DRAFT_DISCARD, () => { post(U.draft, { key: draft.key, message: '' }).catch(() => {}); say(); }));
		}
	}

	/* ---------- Ähnliche Themen ---------- */
	const similar = $('#mf-similar');
	if (similar && subject && U.similar) {
		let asked = '';
		const look = later(async () => {
			const q = subject.value.trim();
			if (q === asked) return;
			asked = q;
			const r = q.length < 4 ? { topics: [] } : await get(U.similar, { q }).catch(() => ({ topics: [] }));
			if (q !== asked) return;
			similar.hidden = !r.topics.length;
			similar.replaceChildren(el('p', {}, L.SIMILAR), el('ul', {}, ...r.topics.map((t) => el('li', {}, el('a', { href: t.url, target: '_blank', rel: 'noopener' }, t.title), t.solved && el('span', { className: 'mf-tag mf-tag-solved' }, L.SOLVED), el('small', {}, t.note)))));
		}, 450);
		subject.addEventListener('input', look);
		if (subject.value) look();
	}

	/* ---------- @Erwähnungen ---------- */
	if (area && U.users) {
		const box = el('ul', { className: 'mf-names', role: 'listbox', hidden: true });
		document.body.append(box);
		let names = [], at = 0, found = null, ask = 0;
		const rich = () => window.khEditor && window.khEditor.isVisual() ? window.khEditor.editor : null;
		const before = () => {
			const ed = rich();
			if (ed) {
				const s = ed.state.selection;
				if (!s.empty || ed.isActive('codeBlock') || ed.isActive('code')) return null;
				return s.$from.parent.textBetween(0, s.$from.parentOffset, '\n', '\0');
			}
			return area.selectionStart === area.selectionEnd ? area.value.slice(0, area.selectionStart) : null;
		};
		const caret = () => {
			const ed = rich();
			if (ed) { const c = ed.view.coordsAtPos(ed.state.selection.from); return { x: c.left, y: c.bottom }; }
			const r = area.getBoundingClientRect(), c = getComputedStyle(area);
			const m = el('div');
			['font', 'letterSpacing', 'padding', 'border', 'lineHeight', 'boxSizing', 'textIndent'].forEach((k) => { m.style[k] = c[k]; });
			m.style.cssText += `;position:absolute;visibility:hidden;white-space:pre-wrap;overflow-wrap:break-word;width:${r.width}px`;
			const mark = el('span', {}, '.');
			m.append(area.value.slice(0, area.selectionStart), mark);
			document.body.append(m);
			const p = { x: r.left + mark.offsetLeft, y: r.top + mark.offsetTop - area.scrollTop + mark.offsetHeight };
			m.remove();
			return p;
		};
		const hide = () => { box.hidden = true; names = []; ask++; };
		const mark = () => [...box.children].forEach((x, i) => x.setAttribute('aria-selected', i === at));
		const choose = (name) => {
			const text = (/^[\p{L}\p{N}_](?:[\p{L}\p{N}_.+-]*[\p{L}\p{N}_+-])?$/u.test(name) ? '@' + name : '@"' + name + '"') + ' ';
			const n = found.length, ed = rich();
			if (ed) {
				const to = ed.state.selection.from;
				ed.chain().focus().deleteRange({ from: to - n, to }).insertContent({ type: 'text', text }).run();
			} else {
				area.setRangeText(text, area.selectionStart - n, area.selectionStart, 'end');
				area.focus();
				area.dispatchEvent(new Event('input', { bubbles: true }));
			}
			hide();
		};
		const look = later(async () => {
			const text = before();
			const m = text === null ? null : /(?:^|[^\p{L}\p{N}_.@/-])(@"?([\p{L}\p{N}_.+-][\p{L}\p{N}_.+ -]{0,30})?)$/u.exec(text);
			if (!m || !m[2] || (/ /.test(m[2]) && m[1][1] !== '"' && m[2].split(' ').length > 2)) return hide();
			const id = ++ask;
			const r = await get(U.users, { q: m[2] }).catch(() => ({ users: [] }));
			if (id !== ask) return;
			if (!r.users.length) return hide();
			names = r.users; at = 0; found = m[1];
			box.replaceChildren(...names.map((n) => el('li', { role: 'option', onmousedown: (e) => { e.preventDefault(); choose(n); } }, n)));
			mark();
			const p = caret();
			box.hidden = false;
			box.style.left = Math.max(8, Math.min(p.x, innerWidth - box.offsetWidth - 8)) + scrollX + 'px';
			box.style.top = (p.y + box.offsetHeight + 12 > innerHeight ? p.y - box.offsetHeight - 30 : p.y + 6) + scrollY + 'px';
		}, 160);
		form.addEventListener('input', look);
		form.addEventListener('keydown', (e) => {
			if (box.hidden) return;
			if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { at = (at + (e.key === 'ArrowDown' ? 1 : -1) + names.length) % names.length; mark(); }
			else if ((e.key === 'Enter' || e.key === 'Tab') && !e.ctrlKey && !e.metaKey) choose(names[at]);
			else if (e.key === 'Escape') hide();
			else return;
			e.preventDefault();
			e.stopPropagation();
		}, true);
		form.addEventListener('focusout', () => setTimeout(hide, 150));
	}

	/* ---------- Vorschau beim Überfahren ---------- */
	if (U.preview && matchMedia('(hover: hover) and (pointer: fine)').matches) {
		const cache = new Map();
		let card = null, timer = 0, current = null;
		const close = () => { clearTimeout(timer); current = null; if (card) card.remove(); card = null; };
		const part = (p, label) => p && el('div', {}, el('p', { className: 'mf-preview-by' }, label && el('strong', {}, label), label ? ' ' : '', p.author + ', ' + p.time), el('p', {}, p.text));
		document.addEventListener('mouseover', (e) => {
			const a = e.target.closest('a.topictitle');
			if (!a || a === current) return;
			close();
			const m = /[?&]t=(\d+)/.exec(a.href) || /-t(\d+)(?:[?#]|$)/.exec(a.href);
			if (!m) return;
			current = a;
			timer = setTimeout(async () => {
				const r = cache.get(m[1]) || await get(U.preview, { topic: m[1] }).catch(() => null);
				if (!r || !r.first) return;
				cache.set(m[1], r);
				if (current !== a) return;
				card = el('div', { className: 'mf-preview' }, part(r.first), part(r.solved, L.SOLUTION) || part(r.last, L.LAST_REPLY));
				document.body.append(card);
				const b = a.getBoundingClientRect();
				card.style.left = Math.max(8, Math.min(b.left, innerWidth - card.offsetWidth - 16)) + scrollX + 'px';
				card.style.top = (b.bottom + card.offsetHeight + 16 > innerHeight && b.top > card.offsetHeight + 16 ? b.top - card.offsetHeight - 8 : b.bottom + 8) + scrollY + 'px';
			}, 450);
			a.addEventListener('mouseleave', close, { once: true });
		});
		addEventListener('scroll', () => { if (card) close(); }, { passive: true });
		document.addEventListener('click', close);
		document.addEventListener('keydown', close);
	}

	/* ---------- Sofortsuche ---------- */
	if (U.search) {
		let dialog = null, input, list, at = -1, control = null;
		const items = () => $$('a', list);
		const mark = (i) => { const all = items(); at = all.length ? (i + all.length) % all.length : -1; all.forEach((a, n) => a.toggleAttribute('data-on', n === at)); if (at >= 0) { all[at].scrollIntoView({ block: 'nearest' }); input.setAttribute('aria-activedescendant', all[at].id); } };
		const full = (q) => U.full + (U.full.includes('?') ? '&' : '?') + (D.find ? 'q=' : 'keywords=') + encodeURIComponent(q);
		const group = (name, rows) => rows.length ? [el('p', { className: 'mf-find-group' }, name), ...rows.map((r) => el('a', { href: r.url, tabIndex: -1 }, el('span', {}, r.title, r.solved ? el('span', { className: 'mf-tag mf-tag-solved' }, L.SOLVED) : ''), r.parts ? el('small', {}, ...r.parts.map(([t, hit]) => hit ? el('mark', {}, t) : t)) : r.note ? el('small', {}, r.note) : ''))] : [];
		const look = later(async () => {
			const q = input.value.trim();
			if (control) control.abort();
			if (q.length < 2) { list.replaceChildren(el('p', { className: 'mf-find-note' }, L.SEARCH_HINT)); at = -1; return; }
			control = new AbortController();
			try {
				const r = await get(U.search, { q }, control.signal);
				const hits = [...group(L.SEARCH_TOPICS, r.topics), ...group(L.SEARCH_POSTS, r.posts), ...group(L.SEARCH_FORUMS, r.forums), ...group(L.SEARCH_USERS, r.users)];
				list.replaceChildren(...(hits.length ? hits : [el('p', { className: 'mf-find-note' }, L.SEARCH_EMPTY)]), el('a', { href: full(q), className: 'mf-find-full', tabIndex: -1 }, L.SEARCH_FULL.replace('%s', q)));
				items().forEach((a, i) => { a.id = 'mf-hit-' + i; });
				mark(0);
			} catch (e) { if (e.name !== 'AbortError') list.replaceChildren(el('p', { className: 'mf-find-note' }, e.message)); }
		}, 130);
		const open = (text = '') => {
			if (!dialog) {
				input = el('input', { type: 'search', placeholder: L.SEARCH, 'aria-label': L.SEARCH, 'aria-controls': 'mf-hits', autocomplete: 'off', enterKeyHint: 'search' });
				list = el('div', { id: 'mf-hits', className: 'mf-find-list' });
				dialog = el('dialog', { className: 'mf-find', 'aria-label': L.SEARCH }, el('div', { className: 'mf-find-top' }, input, el('button', { type: 'button', className: 'mf-find-close', 'aria-label': L.CLOSE, onclick: () => dialog.close() }, '×')), list);
				input.addEventListener('input', look);
				dialog.addEventListener('keydown', (e) => {
					if (e.key === 'Escape') { e.preventDefault(); dialog.close(); }
					else if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); mark(at + (e.key === 'ArrowDown' ? 1 : -1)); }
					else if (e.key === 'Enter' && e.target === input) { e.preventDefault(); const a = items()[at]; if (a) { if (e.ctrlKey || e.metaKey) window.open(a.href); else location.href = a.href; } else if (input.value.trim()) location.href = full(input.value.trim()); }
				});
				list.addEventListener('mousemove', (e) => { const i = items().indexOf(e.target.closest('a')); if (i >= 0 && i !== at) mark(i); });
				dialog.addEventListener('click', (e) => { if (e.target === dialog || e.target.closest('a')) dialog.close(); });
				document.body.append(dialog);
			}
			if (dialog.open) return;
			input.value = text;
			dialog.showModal();
			input.select();
			look();
		};
		document.addEventListener('keydown', (e) => {
			if ((e.ctrlKey || e.metaKey) && !e.shiftKey && !e.altKey && e.key.toLowerCase() === 'k' && !e.target.closest('.ProseMirror')) { e.preventDefault(); open(); }
		});
		// Das Suchfeld im Kopf öffnet dieselbe Suche, der Knopf daneben weiterhin die klassische
		$$('#search input[type="search"], .search-header input[type="search"]').forEach((i) => {
			i.addEventListener('click', () => { i.blur(); open(i.value); });
			i.addEventListener('keydown', (e) => { if (e.key.length === 1 && !e.ctrlKey && !e.metaKey && !e.altKey) { e.preventDefault(); i.blur(); open(i.value + e.key); requestAnimationFrame(() => input.setSelectionRange(99, 99)); } });
		});
	}

	/* ---------- App und Push ---------- */
	if (U.sw && 'serviceWorker' in navigator && isSecureContext) {
		const reg = navigator.serviceWorker.register(U.sw, { scope: D.scope }).catch(() => null);
		let install = null;
		const ui = $('[data-mf-push]'), hint = $('[data-mf-hint]');
		addEventListener('beforeinstallprompt', (e) => { install = e; const b = $('[data-mf-install]'); if (b) { e.preventDefault(); b.hidden = false; b.onclick = () => { install.prompt(); b.hidden = true; }; } });

		const bytes = (s) => Uint8Array.from(atob(s.replace(/-/g, '+').replace(/_/g, '/')), (c) => c.charCodeAt(0));
		const text = (b) => btoa(String.fromCharCode(...new Uint8Array(b))).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
		const tell = (sub) => post(U.push, { endpoint: sub.endpoint, p256dh: text(sub.getKey('p256dh')), auth: text(sub.getKey('auth')) });
		const state = async () => {
			const r = await reg;
			const can = r && 'pushManager' in r && 'Notification' in window;
			const sub = can ? await r.pushManager.getSubscription() : null;
			if (hint) hint.hidden = !can || !!sub || Notification.permission === 'denied';
			if (!ui) return;
			const info = $('[data-mf-text]', ui), b = $('[data-mf-toggle]', ui);
			ui.hidden = false;
			b.hidden = false;
			if (!can) { info.textContent = /iPhone|iPad/.test(navigator.userAgent) ? L.PUSH_IOS : L.PUSH_UNSUPPORTED; b.hidden = true; return; }
			if (Notification.permission === 'denied') { info.textContent = L.PUSH_BLOCKED; b.hidden = true; return; }
			b.textContent = sub ? L.PUSH_OFF : L.PUSH_ON;
			if (sub) info.textContent = L.PUSH_ACTIVE;
			b.onclick = async () => {
				b.disabled = true;
				try {
					if (sub) { await post(U.push, { endpoint: sub.endpoint, off: 1 }); await sub.unsubscribe(); location.reload(); return; }
					if (await Notification.requestPermission() === 'granted') {
						await tell(await r.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: bytes(D.key) }));
						location.reload();
						return;
					}
				} catch (e) { toast(L.PUSH_FAILED); }
				b.disabled = false;
				state();
			};
		};
		if (U.push) {
			state();
			// Anderes Konto am selben Gerät: Nachrichten gehören dem, der gerade angemeldet ist
			reg.then(async (r) => {
				const sub = r && r.pushManager && await r.pushManager.getSubscription();
				const day = new Date().toISOString().slice(0, 10) + D.token.slice(0, 8);
				try { if (sub && localStorage.getItem('mf-push') !== day) { await tell(sub); localStorage.setItem('mf-push', day); } } catch (e) { /* privates Fenster */ }
			});
		}
	}
})();
