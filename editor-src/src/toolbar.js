import { icons } from './icons.js';
import { safeUrl } from './bbcode.js';

const COLORS = ['#c0392b', '#d35400', '#b7791f', '#2e8b57', '#0e8a8a', '#2f6fde', '#6b4fbb', '#b83280', '#7f8c8d'];

const h = (tag, attrs = {}, ...kids) => {
	const e = document.createElement(tag);
	Object.entries(attrs).forEach(([k, v]) => {
		if (k === 'on') Object.entries(v).forEach(([n, f]) => e.addEventListener(n, f));
		else if (v === true) e.setAttribute(k, '');
		else if (v !== false && v != null) e.setAttribute(k, v);
	});
	e.append(...kids.filter((x) => x != null));
	return e;
};
const icon = (name) => {
	const s = h('span', { class: 'khe-icon', 'aria-hidden': 'true' });
	s.innerHTML = icons[name]; // feste SVGs aus dem Paket
	return s;
};
const mac = /Mac|iPhone|iPad/.test(navigator.platform);
const keys = (k) => (k ? ' (' + (mac ? '⌘' : 'Strg+').replace('Strg', document.documentElement.lang.startsWith('de') ? 'Strg' : 'Ctrl') + k + ')' : '');

export function createToolbar(editor, cfg, { onSource, pickFiles }) {
	const L = cfg.lang;
	const has = (...t) => t.every((x) => cfg.tags.includes(x));
	const watch = [];
	let openPop = null;

	const button = (name, label, run, { active, enabled, key, text } = {}) => {
		const b = h('button', { type: 'button', class: 'khe-btn', title: label + keys(key), 'aria-label': label, tabindex: '-1', on: {
			mousedown: (e) => e.preventDefault(),
			click: () => { if (b.getAttribute('aria-disabled') !== 'true') run(b); },
		} }, name ? icon(name) : null, text || null);
		watch.push(() => {
			if (active) b.setAttribute('aria-pressed', String(!!active()));
			if (enabled) b.setAttribute('aria-disabled', String(!enabled()));
		});
		return b;
	};
	// Tiptap setzt den Fokus erst im nächsten Bild, schnelle Eingaben gingen sonst verloren
	const chain = () => { editor.view.focus(); return editor.chain(); };
	const mark = (name, label, type, key) => button(name, label, () => chain().toggleMark(type).run(), { active: () => editor.isActive(type), enabled: () => !editor.isActive('codeBlock'), key });

	const close = (refocus) => {
		if (!openPop) return;
		const { pop, btn } = openPop;
		openPop = null;
		pop.remove();
		btn.setAttribute('aria-expanded', 'false');
		if (refocus) editor.view.focus();
	};
	const popover = (name, label, fill, opts = {}) => {
		const b = button(name, label, () => {
			if (openPop && openPop.btn === b) { close(true); return; }
			close();
			const pop = h('div', { class: 'khe-pop ' + (opts.cls || ''), role: 'dialog', 'aria-label': label });
			fill(pop);
			b.after(pop);
			b.setAttribute('aria-expanded', 'true');
			openPop = { pop, btn: b };
			// im Rahmen halten
			const over = pop.getBoundingClientRect().right - root.getBoundingClientRect().right + 8;
			if (over > 0) pop.style.marginLeft = -over + 'px';
			const left = root.getBoundingClientRect().left + 8 - pop.getBoundingClientRect().left;
			if (left > 0) pop.style.marginLeft = (parseFloat(pop.style.marginLeft) || 0) + left + 'px';
			const first = pop.querySelector('input, [aria-current], button');
			if (first) first.focus();
		}, { ...opts, active: null });
		b.setAttribute('aria-haspopup', 'dialog');
		b.setAttribute('aria-expanded', 'false');
		b.classList.add('khe-has-pop');
		if (opts.active) watch.push(() => b.classList.toggle('khe-on', !!opts.active()));
		return b;
	};
	const item = (label, run, current, style) => h('button', { type: 'button', class: 'khe-item', 'aria-current': current ? 'true' : null, style, on: { click: () => { close(); run(); } } }, label);
	const form = (pop, fields, submit, onSubmit, extra) => {
		// Kein <form>: Der Editor steckt schon im Formular des Forums
		const error = h('p', { class: 'khe-error', role: 'alert', hidden: true });
		const inputs = fields.map((f) => h('input', { type: 'text', value: f.value || null, id: 'khe-' + f.id, placeholder: f.placeholder, autocomplete: 'off', on: { keydown: (e) => { if (e.key === 'Enter') { e.preventDefault(); go(); } } } }));
		const go = () => {
			const msg = onSubmit(...inputs.map((i) => i.value.trim()));
			if (msg) { error.textContent = msg; error.hidden = false; inputs[0].setAttribute('aria-invalid', 'true'); inputs[0].focus(); } else close(true);
		};
		fields.forEach((f, i) => pop.append(h('label', { for: 'khe-' + f.id }, f.label), inputs[i]));
		pop.append(error, h('div', { class: 'khe-actions' }, h('button', { type: 'button', class: 'khe-submit', on: { click: go } }, submit), ...(extra || [])));
	};

	/* ---- Knöpfe ---- */
	const groups = [];
	const style = () => (editor.isActive('heading', { level: 2 }) ? 'h2' : editor.isActive('heading', { level: 3 }) ? 'h3' : 'paragraph');
	if (has('h2') || has('h3')) {
		const label = h('span', { class: 'khe-style-label' }, L.paragraph);
		const b = popover(null, L.style, (pop) => {
			pop.append(item(L.paragraph, () => chain().setParagraph().run(), style() === 'paragraph'));
			[2, 3].forEach((level) => has('h' + level) && pop.append(item(L['h' + level], () => chain().setHeading({ level }).run(), style() === 'h' + level, level === 2 ? 'font-size:1.3em;font-weight:700' : 'font-size:1.1em;font-weight:700')));
		}, { text: label, enabled: () => !editor.isActive('codeBlock') });
		b.append(icon('down'));
		watch.push(() => { label.textContent = L[style()]; });
		groups.push([b]);
	}
	const sizes = [50, 85, 100, 150, 200].filter((s) => s <= 100 || !cfg.maxSize || s <= cfg.maxSize);
	groups.push([
		mark('bold', L.bold, 'bold', 'B'), mark('italic', L.italic, 'italic', 'I'), mark('underline', L.underline, 'underline', 'U'),
		has('s') ? mark('strike', L.strike, 'strike') : null,
		popover('color', L.color, (pop) => {
			const now = editor.getAttributes('khColor').color;
			const set = (color) => chain().setMark('khColor', { color }).run();
			const own = h('input', { type: 'color', value: /^#[0-9a-f]{6}$/i.test(now || '') ? now : '#2f6fde', 'aria-label': L.ownColor, title: L.ownColor, on: { change: () => { set(own.value); close(true); } } });
			pop.append(h('div', { class: 'khe-swatches' }, ...COLORS.map((c) => h('button', { type: 'button', style: 'background:' + c, title: c, 'aria-label': c, 'aria-current': c === now ? 'true' : null, on: { click: () => { close(); set(c); } } })), own),
				item(L.noColor, () => chain().unsetMark('khColor').run()));
		}, { active: () => editor.isActive('khColor'), enabled: () => !editor.isActive('codeBlock') }),
		popover('size', L.size, (pop) => {
			const now = editor.getAttributes('khSize').size || 100;
			sizes.forEach((s) => pop.append(item(L['size' + s], () => (s === 100 ? chain().unsetMark('khSize') : chain().setMark('khSize', { size: s })).run(), s === now, 'font-size:' + Math.min(s, 160) + '%')));
		}, { active: () => editor.isActive('khSize'), enabled: () => !editor.isActive('codeBlock') }),
		button('clear', L.clear, () => chain().unsetAllMarks().run()),
	]);
	groups.push([
		button('bullet', L.bullet, () => chain().toggleBulletList().run(), { active: () => editor.isActive('bulletList') }),
		button('ordered', L.ordered, () => chain().toggleOrderedList().run(), { active: () => editor.isActive('orderedList') }),
	]);
	groups.push([
		has('url') ? popover('link', L.link, (pop) => {
			const { href } = editor.getAttributes('link');
			if (href) editor.commands.extendMarkRange('link');
			const { from, to, empty } = editor.state.selection;
			const text = editor.state.doc.textBetween(from, to, ' ');
			const fields = [{ id: 'url', label: L.linkUrl, value: (href || (/^https?:\/\/\S+$/.test(text) ? text : '')).replace(/^mailto:/, ''), placeholder: 'https://' }];
			if (empty) fields.push({ id: 'text', label: L.linkText });
			form(pop, fields, href ? L.apply : L.insert, (url, label) => {
				if (/^[^\s@/:]+@[^\s@/]+\.[^\s@/]+$/.test(url)) url = 'mailto:' + url;
				else if (/^www\.\S+$/i.test(url)) url = 'https://' + url;
				if (!safeUrl(url, [...cfg.schemes, 'mailto'])) return L.linkInvalid;
				if (empty) chain().insertContent({ type: 'text', text: label || url.replace(/^mailto:/, ''), marks: [{ type: 'link', attrs: { href: url } }] }).unsetMark('link').run();
				else chain().setMark('link', { href: url }).run();
				return null;
			}, href ? [h('button', { type: 'button', class: 'khe-plain', on: { click: () => { close(); chain().extendMarkRange('link').unsetMark('link').run(); } } }, L.linkRemove)] : []);
		}, { active: () => editor.isActive('link'), enabled: () => !editor.isActive('codeBlock') }) : null,
		has('img') ? popover('image', L.image, (pop) => {
			form(pop, [{ id: 'img', label: L.imageUrl, placeholder: 'https://' }], L.insert, (src) => {
				if (!safeUrl(src, ['http', 'https'])) return L.imageInvalid;
				chain().insertContent({ type: 'khImage', attrs: { src } }).run();
				return null;
			});
			if (pickFiles()) pop.append(h('p', { class: 'khe-hint' }, L.imageHint));
		}, { enabled: () => !editor.isActive('codeBlock') }) : null,
		cfg.smilies.length ? popover('smiley', L.smiley, (pop) => {
			const seen = new Set();
			cfg.smilies.forEach((s) => {
				if (seen.has(s.src)) return;
				seen.add(s.src);
				pop.append(h('button', { type: 'button', title: s.title + ' ' + s.code, 'aria-label': s.title, on: { click: () => { close(); chain().insertContent([{ type: 'khSmiley', attrs: { code: s.code } }, { type: 'text', text: ' ' }]).run(); } } }, h('img', { src: s.src, width: s.w, height: s.h, alt: '' })));
			});
		}, { cls: 'khe-smilies', enabled: () => !editor.isActive('codeBlock') }) : null,
	]);
	groups.push([
		has('quote') ? button('quote', L.quote, () => chain().toggleBlockquote().run(), { active: () => editor.isActive('blockquote') }) : null,
		has('code') ? button('code', L.code, () => chain().toggleCodeBlock().run(), { active: () => editor.isActive('codeBlock') }) : null,
		has('spoiler') ? button('spoiler', L.spoiler, () => chain().toggleSpoiler().run(), { active: () => editor.isActive('khSpoiler') }) : null,
		has('table', 'tr', 'td') ? button('table', L.table, () => chain().insertTable({ rows: 3, cols: 3, withHeaderRow: has('th') }).run(), { enabled: () => !editor.isActive('table') && !editor.isActive('codeBlock') }) : null,
		cfg.custom.length ? popover('more', L.more, (pop) => {
			cfg.custom.forEach((c) => pop.append(h('button', { type: 'button', class: 'khe-item', title: c.help, on: { click: () => {
				close();
				const { from, to } = editor.state.selection;
				const open = '[' + c.tag + ']';
				const tr = editor.state.tr;
				if (c.close) tr.insertText('[/' + c.tag.replace(/=$/, '') + ']', to);
				tr.insertText(open, from);
				editor.view.dispatch(tr);
				chain().setTextSelection({ from: from + open.length, to: to + open.length }).run();
			} } }, h('b', {}, c.tag.replace(/=$/, '')), c.help ? h('small', {}, c.help) : null)));
		}, { cls: 'khe-custom', enabled: () => !editor.isActive('codeBlock') }) : null,
	]);
	groups.push([
		button('undo', L.undo, () => chain().undo().run(), { enabled: () => editor.can().undo(), key: 'Z' }),
		button('redo', L.redo, () => chain().redo().run(), { enabled: () => editor.can().redo(), key: 'Y' }),
	]);

	const source = h('button', { type: 'button', class: 'khe-switch', title: L.sourceTip, tabindex: '-1', on: { click: onSource } }, L.source);
	const bar = h('div', { class: 'khe-bar', role: 'toolbar', 'aria-label': L.toolbar }, ...groups.map((g) => h('div', { class: 'khe-group' }, ...g)), source);

	const act = (name, label, cmd, danger) => {
		const b = button(name, label, () => chain()[cmd]().run(), { enabled: () => editor.can()[cmd]() });
		if (danger) b.classList.add('khe-danger');
		return b;
	};
	const tools = h('div', { class: 'khe-bar khe-table-tools', role: 'toolbar', 'aria-label': L.table, hidden: true },
		h('div', { class: 'khe-group' }, act('rowBefore', L.rowBefore, 'addRowBefore'), act('rowAfter', L.rowAfter, 'addRowAfter'), act('colBefore', L.colBefore, 'addColumnBefore'), act('colAfter', L.colAfter, 'addColumnAfter')),
		h('div', { class: 'khe-group' }, has('th') ? act('headerRow', L.headerRow, 'toggleHeaderRow') : null, act('rowDelete', L.rowDelete, 'deleteRow', true), act('colDelete', L.colDelete, 'deleteColumn', true), act('tableDelete', L.tableDelete, 'deleteTable', true)));
	watch.push(() => { tools.hidden = !editor.isActive('table'); });

	const root = h('div', { class: 'khe-bars' }, bar, tools);

	/* ---- Tastatur: ein Tab-Stopp je Leiste, Pfeile wandern ---- */
	[bar, tools].forEach((b) => {
		const list = () => [...b.querySelectorAll('.khe-btn, .khe-switch')];
		list()[0].tabIndex = 0;
		b.addEventListener('keydown', (e) => {
			if (e.target.closest('.khe-pop')) return;
			const all = list();
			const i = all.indexOf(e.target);
			const to = { ArrowRight: i + 1, ArrowLeft: i - 1, Home: 0, End: all.length - 1 }[e.key];
			if (i < 0 || to === undefined) return;
			e.preventDefault();
			const next = all[(to + all.length) % all.length];
			all.forEach((x) => { x.tabIndex = x === next ? 0 : -1; });
			next.focus();
		});
	});
	root.addEventListener('keydown', (e) => {
		if (!openPop) return;
		if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); const { btn } = openPop; close(); btn.focus(); }
		if ((e.key === 'ArrowDown' || e.key === 'ArrowUp') && e.target.matches('.khe-item')) {
			e.preventDefault();
			const all = [...openPop.pop.querySelectorAll('.khe-item')];
			all[(all.indexOf(e.target) + (e.key === 'ArrowDown' ? 1 : -1) + all.length) % all.length].focus();
		}
	});
	document.addEventListener('mousedown', (e) => { if (openPop && !openPop.pop.contains(e.target) && !openPop.btn.contains(e.target)) close(); });

	const refresh = () => watch.forEach((f) => f());
	editor.on('transaction', refresh);
	refresh();
	return { root, close };
}
