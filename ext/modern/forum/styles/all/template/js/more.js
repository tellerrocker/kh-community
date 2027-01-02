/* Modern Forum: Anmelden mit Passkey, Merken, Stummschalten, Schlagwörter, Planen, Textbausteine */
(() => {
	'use strict';
	if (!window.mf) return;
	const { $, $$, el, get, post, later, toast, read, L } = window.mf;

	/* ---------- Passkeys ---------- */
	const bytes = (s) => Uint8Array.from(atob(s.replace(/-/g, '+').replace(/_/g, '/')), (c) => c.charCodeAt(0));
	const text = (b) => { let s = ''; for (const x of new Uint8Array(b)) s += String.fromCharCode(x); return btoa(s).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, ''); };
	window.mf.passkey = { bytes, text, can: isSecureContext && 'PublicKeyCredential' in window };
	// Abgebrochene Abfragen sind kein Fehler, den man melden müsste
	window.mf.quiet = (e) => { if (!['NotAllowedError', 'AbortError'].includes(e.name)) toast(e.message); };

	const key = read('mf-passkey');
	const button = $('[data-mf-passkey]');
	if (key && button && window.mf.passkey.can) {
		const row = button.closest('.mf-passkey-login');
		if (row) row.hidden = false;
		button.addEventListener('click', async () => {
			button.disabled = true;
			try {
				const pending = key.pending || '';
				const o = await post(key.options, { pending });
				const c = await navigator.credentials.get({ publicKey: { challenge: bytes(o.challenge), rpId: o.rpId, userVerification: 'required', timeout: 120000 } });
				const auto = $('#autologin');
				const r = await post(key.login, { pending, challenge: o.challenge, id: text(c.rawId), client: text(c.response.clientDataJSON), data: text(c.response.authenticatorData), signature: text(c.response.signature), autologin: auto && auto.checked ? 1 : 0, redirect: key.redirect || '' });
				location.href = r.url;
				return;
			} catch (e) { window.mf.quiet(e); }
			button.disabled = false;
		});
	}

	/* ---------- Fenster am Knopf ---------- */
	let pop = null;
	const close = (focus) => { if (!pop) return; const b = pop.button; pop.remove(); pop = null; if (focus) b.focus(); };
	const open = (b, ...content) => {
		close();
		pop = el('div', { className: 'mf-pop', role: 'dialog', 'aria-label': b.title }, ...content);
		pop.button = b;
		document.body.append(pop);
		const r = b.getBoundingClientRect();
		pop.style.left = Math.max(8, Math.min(r.right - pop.offsetWidth, innerWidth - pop.offsetWidth - 8)) + scrollX + 'px';
		pop.style.top = (r.bottom + pop.offsetHeight + 10 > innerHeight && r.top > pop.offsetHeight + 10 ? r.top - pop.offsetHeight - 6 : r.bottom + 6) + scrollY + 'px';
	};
	document.addEventListener('click', (e) => { if (pop && !pop.contains(e.target) && !pop.button.contains(e.target)) close(); });
	document.addEventListener('keydown', (e) => { if (e.key === 'Escape') close(true); });

	const T = read('mf-tools');

	/* ---------- Merken ---------- */
	if (T && T.save) {
		const show = (b, on) => {
			const label = T.lang[on ? 'SAVED' : 'SAVE'];
			b.setAttribute('aria-pressed', on);
			b.title = label;
			$('.sr-only', b).textContent = label;
			$('.icon', b).className = 'icon fa-bookmark' + (on ? '' : '-o') + ' fa-fw';
		};
		document.addEventListener('click', async (e) => {
			const b = e.target.closest('.mf-save');
			if (!b) return;
			if (pop && pop.button === b) return close();
			const id = b.dataset.post;
			const fresh = b.getAttribute('aria-pressed') !== 'true';
			try {
				if (fresh) { await post(T.save, { post: id }); show(b, true); }
				const note = el('input', { type: 'text', className: 'inputbox', maxLength: 200, 'aria-label': T.lang.SAVE_NOTE, placeholder: T.lang.SAVE_NOTE });
				const days = el('select', { 'aria-label': T.lang.SAVE_REMIND }, ...[[0, 'NEVER'], [1, 'TOMORROW'], [7, 'WEEK'], [30, 'MONTH']].map(([v, n]) => el('option', { value: v }, T.lang['SAVE_' + n])));
				const form = el('form', {}, el('p', {}, el('a', { href: T.list }, T.lang.SAVED)), note, el('label', {}, T.lang.SAVE_REMIND, days),
					el('p', { className: 'mf-actions' }, el('button', { className: 'button1' }, T.lang.SAVE_DONE), el('button', { type: 'button', className: 'mf-link', onclick: async () => { try { await post(T.save, { post: id, off: 1 }); show(b, false); close(true); } catch (x) { toast(x.message); } } }, T.lang.SAVE_REMOVE)));
				form.addEventListener('submit', async (x) => {
					x.preventDefault();
					try { if (fresh || note.value || +days.value) await post(T.save, { post: id, note: note.value, days: days.value }); close(true); } catch (y) { toast(y.message); }
				});
				open(b, form);
				note.focus();
			} catch (x) { toast(x.message); }
		});
	}

	/* ---------- Stummschalten ---------- */
	if (T && T.mute) {
		document.addEventListener('click', async (e) => {
			const b = e.target.closest('.mf-mute');
			if (!b || b.disabled) return;
			b.disabled = true;
			try {
				const r = await post(T.mute, { topic: b.dataset.topic, off: b.getAttribute('aria-pressed') === 'true' ? 1 : 0 });
				b.setAttribute('aria-pressed', r.muted);
				b.textContent = T.lang[r.muted ? 'UNMUTE' : 'MUTE'];
			} catch (x) { toast(x.message); }
			b.disabled = false;
		});
	}

	/* ---------- Schlagwörter vorschlagen ---------- */
	const tags = $('#mf_tags');
	if (tags) {
		const box = el('ul', { className: 'mf-names', role: 'listbox', hidden: true });
		document.body.append(box);
		let at = -1, names = [], ask = 0;
		const hide = () => { box.hidden = true; names = []; at = -1; ask++; };
		const mark = () => [...box.children].forEach((x, i) => x.setAttribute('aria-selected', i === at));
		const choose = (name) => {
			const done = tags.value.split(',').slice(0, -1).map((x) => x.trim()).filter(Boolean);
			tags.value = [...done, name].join(', ') + (done.length + 1 < +tags.dataset.max ? ', ' : '');
			hide();
			tags.focus();
		};
		const look = later(async () => {
			const parts = tags.value.split(','), q = parts.pop().trim(), used = parts.map((x) => x.trim().toLowerCase());
			const id = ++ask;
			const r = q ? await get(tags.dataset.url, { q }).catch(() => ({ tags: [] })) : { tags: [] };
			if (id !== ask) return;
			names = r.tags.filter((t) => !used.includes(t.name.toLowerCase()));
			if (!names.length || (names.length === 1 && names[0].name.toLowerCase() === q.toLowerCase())) return hide();
			at = -1;
			box.replaceChildren(...names.map((t) => el('li', { role: 'option', onmousedown: (e) => { e.preventDefault(); choose(t.name); } }, t.name, ' ', el('small', {}, t.number))));
			const b = tags.getBoundingClientRect();
			box.hidden = false;
			box.style.left = b.left + scrollX + 'px';
			box.style.top = b.bottom + 4 + scrollY + 'px';
		}, 160);
		tags.addEventListener('input', look);
		tags.addEventListener('blur', () => setTimeout(hide, 150));
		tags.addEventListener('keydown', (e) => {
			if (box.hidden) return;
			if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { at = e.key === 'ArrowDown' ? (at + 1) % names.length : (at <= 0 ? names.length : at) - 1; mark(); }
			else if (e.key === 'Enter' && at >= 0) choose(names[at].name);
			else if (e.key === 'Escape') hide();
			else return;
			e.preventDefault();
			e.stopPropagation();
		});
	}

	/* ---------- Später veröffentlichen ---------- */
	const when = $('#mf_publish');
	if (when) {
		const go = $('#postform input[name="post"]');
		const usual = go && go.value;
		const show = () => { if (go) go.value = when.value ? when.dataset.button : usual; };
		when.addEventListener('input', show);
		show();
	}

	/* ---------- Textbausteine ---------- */
	const snippet = $('#mf_snippet');
	if (snippet) {
		snippet.addEventListener('change', () => {
			const area = $('#postform textarea[name="message"]');
			if (!snippet.value || !area) return;
			if (window.khEditor && window.khEditor.isVisual()) window.khEditor.insert(snippet.value);
			else { area.setRangeText(snippet.value, area.selectionStart, area.selectionEnd, 'end'); area.focus(); area.dispatchEvent(new Event('input', { bubbles: true })); }
			snippet.value = '';
		});
	}

	/* ---------- Rückfrage vor endgültigen Schritten ---------- */
	document.addEventListener('click', (e) => {
		const b = e.target.closest('[data-mf-ask]');
		if (b && !confirm(b.dataset.mfAsk)) { e.preventDefault(); e.stopImmediatePropagation(); }
	}, true);
})();
