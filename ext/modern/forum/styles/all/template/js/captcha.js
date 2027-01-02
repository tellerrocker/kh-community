// Löst die Rechenaufgabe im Hintergrund, während das Formular ausgefüllt wird
(() => {
	'use strict';
	// SHA-256 für einen einzelnen Block (Text bis 55 Zeichen); gebraucht wird nur das erste Wort
	const solver = () => {
		const K = [], H = [];
		for (let n = 2; K.length < 64; n++) {
			let prime = true;
			for (let i = 2; i * i <= n; i++) if (n % i === 0) { prime = false; break; }
			if (!prime) continue;
			const frac = (x) => ((x - Math.floor(x)) * 4294967296) | 0;
			if (H.length < 8) H.push(frac(Math.sqrt(n)));
			K.push(frac(Math.cbrt(n)));
		}
		const W = new Int32Array(64);
		const first = (text) => {
			W.fill(0);
			for (let i = 0; i < text.length; i++) W[i >> 2] |= text.charCodeAt(i) << (24 - (i & 3) * 8);
			W[text.length >> 2] |= 0x80 << (24 - (text.length & 3) * 8);
			W[15] = text.length * 8;
			for (let i = 16; i < 64; i++) {
				const x = W[i - 15], y = W[i - 2];
				W[i] = (((x >>> 7 | x << 25) ^ (x >>> 18 | x << 14) ^ (x >>> 3)) + W[i - 7] + ((y >>> 17 | y << 15) ^ (y >>> 19 | y << 13) ^ (y >>> 10)) + W[i - 16]) | 0;
			}
			let [a, b, c, d, e, f, g, h] = H;
			for (let i = 0; i < 64; i++) {
				const t1 = (h + ((e >>> 6 | e << 26) ^ (e >>> 11 | e << 21) ^ (e >>> 25 | e << 7)) + ((e & f) ^ (~e & g)) + K[i] + W[i]) | 0;
				const t2 = (((a >>> 2 | a << 30) ^ (a >>> 13 | a << 19) ^ (a >>> 22 | a << 10)) + ((a & b) ^ (a & c) ^ (b & c))) | 0;
				h = g; g = f; f = e; e = (d + t1) | 0; d = c; c = b; b = a; a = (t1 + t2) | 0;
			}
			return (H[0] + a) >>> 0;
		};
		return (challenge, bits, from, to) => {
			for (let n = from; n < to; n++) if (first(challenge + ':' + n) >>> (32 - bits) === 0) return n;
			return -1;
		};
	};

	const solve = (challenge, bits) => new Promise((done) => {
		const slow = () => {
			const s = solver();
			let n = 0;
			const step = () => { const r = s(challenge, bits, n, n += 4000); if (r >= 0) done(r); else setTimeout(step); };
			step();
		};
		try {
			const url = URL.createObjectURL(new Blob(['const s=(' + solver + ')();onmessage=(e)=>postMessage(s(e.data[0],e.data[1],0,1e11))'], { type: 'text/javascript' }));
			const w = new Worker(url);
			w.onmessage = (e) => { done(e.data); w.terminate(); URL.revokeObjectURL(url); };
			w.onerror = () => { w.terminate(); slow(); };
			w.postMessage([challenge, bits]);
		} catch (e) { slow(); }
	});

	document.querySelectorAll('.mf-captcha').forEach((box) => {
		const form = box.closest('form');
		const code = box.querySelector('[name="confirm_code"]');
		const note = box.querySelector('.mf-captcha-note');
		if (!form) return;
		const ready = Promise.all([
			solve(box.dataset.challenge, +box.dataset.bits).then((n) => { code.value = n; }),
			new Promise((r) => setTimeout(r, box.dataset.wait * 1000)),
		]).then(() => { box.dataset.ready = '1'; });
		form.addEventListener('submit', (e) => {
			if (box.dataset.ready) return;
			e.preventDefault();
			e.stopImmediatePropagation();
			if (note.textContent) return;
			note.textContent = box.dataset.busy;
			const button = e.submitter;
			ready.then(() => { note.textContent = ''; if (button) button.click(); else HTMLFormElement.prototype.requestSubmit.call(form); });
		}, true);
	});
})();
