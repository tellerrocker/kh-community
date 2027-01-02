/* Modern Forum: Kontoseite, Arbeitsliste, Bearbeitungsverlauf */
document.addEventListener('DOMContentLoaded', () => {
	'use strict';
	if (!window.mf) return;
	const { $, $$, el, post, toast, read, L } = window.mf;

	/* ---------- Passkey hinzufügen ---------- */
	const add = $('#mf-passkey-add'), urls = read('mf-register');
	if (add && urls) {
		const P = window.mf.passkey;
		add.hidden = !P.can;
		$('#mf-passkey-none').hidden = P.can;
		add.addEventListener('submit', async (e) => {
			e.preventDefault();
			const b = $('button', add);
			b.disabled = true;
			try {
				const o = await post(urls.options, {});
				const c = await navigator.credentials.create({ publicKey: {
					challenge: P.bytes(o.challenge), rp: o.rp, user: { id: P.bytes(o.user.id), name: o.user.name, displayName: o.user.name },
					pubKeyCredParams: [{ type: 'public-key', alg: -7 }, { type: 'public-key', alg: -257 }],
					authenticatorSelection: { residentKey: 'required', userVerification: 'required' }, timeout: 120000
				} });
				const r = await post(urls.register, { challenge: o.challenge, name: add.elements.name.value, id: P.text(c.rawId), client: P.text(c.response.clientDataJSON), data: P.text(c.response.getAuthenticatorData()), key: P.text(c.response.getPublicKey()) });
				if (!r.codes.length) { location.href = location.pathname; return; }
				// Ersatzcodes gibt es nur dieses eine Mal zu sehen
				const box = codesBox(r.codes);
				add.closest('.mf-page').querySelector('.mf-tabs').after(box);
				box.scrollIntoView({ block: 'start' });
				add.reset();
			} catch (x) { window.mf.quiet(x); }
			b.disabled = false;
		});
	}

	const all = () => $$('#mf-codes li').map((x) => x.textContent).join('\n');
	const copy = async (b, value) => { try { await navigator.clipboard.writeText(value); b.textContent = b.dataset.done; } catch (e) { toast(L.FAILED); } };
	function codesBox(codes) {
		const t = JSON.parse($('#mf-codes-text').textContent);
		return el('section', { className: 'mf-block mf-codes' }, el('h3', {}, t.title), el('p', {}, t.text), el('ul', { id: 'mf-codes' }, ...codes.map((c) => el('li', {}, c))),
			el('p', {}, el('button', { type: 'button', className: 'button2', 'data-mf-codes': 'copy', 'data-done': t.copied }, t.copy), ' ', el('button', { type: 'button', className: 'button2', 'data-mf-codes': 'save' }, t.save)));
	}
	document.addEventListener('click', (e) => {
		const b = e.target.closest('[data-mf-codes]');
		if (b && b.dataset.mfCodes === 'copy') copy(b, all());
		else if (b) { const a = el('a', { href: URL.createObjectURL(new Blob([location.host + '\n\n' + all() + '\n'], { type: 'text/plain' })), download: 'codes-' + location.hostname + '.txt' }); a.click(); setTimeout(() => URL.revokeObjectURL(a.href), 1000); }
		const c = e.target.closest('[data-mf-copy]');
		if (c) copy(c, c.dataset.mfCopy);
	});

	/* ---------- QR-Code ---------- */
	const qr = $('[data-mf-qr]');
	if (qr && window.qrcode) {
		const code = window.qrcode(0, 'M');
		code.addData(unescape(encodeURIComponent(qr.dataset.mfQr)));
		code.make();
		qr.innerHTML = code.createSvgTag({ cellSize: 4, margin: 16, scalable: true });
	}

	/* ---------- Arbeitsliste ---------- */
	const desk = read('mf-desk');
	if (desk) {
		document.addEventListener('click', async (e) => {
			const b = e.target.closest('[data-do]');
			if (!b) return;
			const card = b.closest('.mf-case');
			$$('button', card).forEach((x) => { x.disabled = true; });
			try {
				await post(desk.act, { post: card.dataset.post, do: b.dataset.do });
				const next = card.nextElementSibling;
				card.remove();
				if (next && next.matches('.mf-case')) next.focus({ preventScroll: true });
				$('#mf-desk-empty').hidden = !!$('.mf-case');
			} catch (x) { toast(x.message); $$('button', card).forEach((y) => { y.disabled = false; }); }
		});
	}

	/* ---------- Unterschiede zwischen zwei Fassungen ---------- */
	// Längste gemeinsame Folge über Wörter. Gleicher Anfang und gleiches Ende fallen vorher weg, das spart fast alles.
	const diff = (a, b) => {
		let s = 0, e = 0;
		while (s < a.length && s < b.length && a[s] === b[s]) s++;
		while (e < a.length - s && e < b.length - s && a[a.length - 1 - e] === b[b.length - 1 - e]) e++;
		const x = a.slice(s, a.length - e), y = b.slice(s, b.length - e), out = [[0, a.slice(0, s)]];
		if (x.length * y.length > 9e6) out.push([-1, x], [1, y]);
		else {
			const w = y.length + 1, t = new Uint32Array((x.length + 1) * w);
			for (let i = x.length - 1; i >= 0; i--) for (let j = y.length - 1; j >= 0; j--) t[i * w + j] = x[i] === y[j] ? t[(i + 1) * w + j + 1] + 1 : Math.max(t[(i + 1) * w + j], t[i * w + j + 1]);
			let i = 0, j = 0;
			while (i < x.length || j < y.length) {
				const k = i < x.length && j < y.length && x[i] === y[j] ? 0 : j >= y.length || (i < x.length && t[(i + 1) * w + j] >= t[i * w + j + 1]) ? -1 : 1;
				const word = k === 1 ? y[j] : x[i];
				if (k <= 0) i++;
				if (k >= 0) j++;
				if (out[out.length - 1][0] === k) out[out.length - 1][1].push(word); else out.push([k, [word]]);
			}
		}
		out.push([0, a.slice(a.length - e)]);
		return out;
	};
	$$('.mf-diff[data-before]').forEach((p) => {
		const words = (s) => s.match(/\s+|[^\s]+/g) || [];
		p.replaceChildren(...diff(words(p.dataset.before), words(p.textContent)).map(([k, w]) => k ? el(k > 0 ? 'ins' : 'del', {}, w.join('')) : w.join('')));
	});
});
