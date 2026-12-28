/**
 * BBCode <-> Dokument (ProseMirror-JSON). Reine Funktionen ohne DOM.
 *
 * Grundsatz: Nichts geht verloren. Was der Editor nicht sicher darstellen kann, bleibt als
 * Text stehen (unbekannte BBCodes) oder setzt `lossy`; dann öffnet der Editor den Quelltext.
 *
 * Eine Zeile ist ein Absatz. Nach und vor Blöcken gehört je ein Zeilenumbruch zum Block.
 */

const TAG = /\[(\/?)(\*|[a-z][a-z0-9_-]*)((?:[= ](?:"(?:[^"\\]|\\.)*"|'(?:[^'\\]|\\.)*'|[^\]"'])*)|[= ][^\]]*)?\]/gi;
const SIMPLE = { b: 'bold', i: 'italic', u: 'underline', s: 'strike' };
const BLOCKS = new Set(['quote', 'list', 'spoiler', 'table', 'tr', 'td', 'th', 'h2', 'h3']);
const MARK_ORDER = ['link', 'khColor', 'khSize', 'bold', 'italic', 'underline', 'strike'];
const COLOR = /^(#[0-9a-f]{3}|#[0-9a-f]{6}|[a-z]{3,30}|rgba?\([\d\s.,%]+\))$/i;

export const ORDERED = ['1', 'a', 'A', 'i', 'I'];

export function unquote(value) {
	const m = /^\s*(["'])([\s\S]*)\1\s*$/.exec(value);
	return m ? m[2].replace(/\\(.)/g, '$1') : value.trim();
}

/** Wie formatAttributeValue() in phpBBs editor.js */
export function quoteValue(str) {
	if (str && !/[ "'\\\]]/.test(str)) return str;
	return '"' + str.replace(/[\\"]/g, '\\$&') + '"';
}

export function quoteAuthor(raw) {
	const m = /^=((?:"(?:[^"\\]|\\.)*")|(?:'(?:[^'\\]|\\.)*')|.*?)(?=\s+[a-z_]+=|$)/i.exec(raw || '');
	if (!m) return '';
	const link = /^\[url(?:=[^\]]*)?\](.*)\[\/url\]$/i.exec(unquote(m[1]));
	return link ? link[1] : unquote(m[1]);
}

export function safeUrl(url, schemes) {
	const m = /^([a-z][a-z0-9+.-]*):/i.exec(url);
	return !!m && !/[\s<>"]/.test(url) && schemes.includes(m[1].toLowerCase()) && (/^mailto$/i.test(m[1]) || /^[a-z0-9+.-]+:\/\/./i.test(url));
}

function options(o = {}) {
	return {
		tags: new Set(o.tags || ['b', 'i', 'u', 's', 'color', 'size', 'url', 'email', 'img', 'quote', 'code', 'list', 'attachment', 'spoiler', 'table', 'tr', 'td', 'th', 'h2', 'h3']),
		schemes: o.schemes || ['http', 'https', 'ftp'],
		smilies: [...(o.smilies || [])].sort((a, b) => b.code.length - a.code.length),
		langs: o.langs || null,
	};
}

/* ---------------------------------------------------------------- Zerlegen */

function tokenize(text, o, state) {
	const out = [];
	const push = (t) => out.push(t);
	const lit = (s) => {
		const last = out[out.length - 1];
		if (last && last.t === 'text') last.v += s;
		else if (s) push({ t: 'text', v: s });
	};
	const re = new RegExp(TAG.source, 'gi');
	let pos = 0;
	let m;
	const until = (name, from) => {
		const r = new RegExp('\\[/' + name + '\\]', 'gi');
		r.lastIndex = from;
		return r.exec(text);
	};

	while ((m = re.exec(text))) {
		lit(text.slice(pos, m.index));
		pos = re.lastIndex;
		const [src, slash, tag, attr = ''] = m;
		const name = tag.toLowerCase();
		const known = name === '*' ? o.tags.has('list') : o.tags.has(name);

		if (!known) { lit(src); continue; }
		if (slash) {
			if (['code', 'img', 'attachment'].includes(name)) lit(src);
			else push({ t: 'close', name, src });
			continue;
		}

		if (name === 'code' || name === 'img' || name === 'attachment' || ((name === 'url' || name === 'email') && !attr)) {
			const end = until(name, pos);
			const body = end && text.slice(pos, end.index);
			let node = null;
			if (end && name === 'code') {
				const lang = /^(?:=| lang=)"?([a-z0-9_+-]+)"?$/i.exec(attr);
				if (!attr || lang) node = { t: 'code', lang: lang ? lang[1] : null, v: body.replace(/^\n/, '').replace(/\n$/, '') };
			} else if (end && name === 'img') {
				if (!attr && safeUrl(body.trim(), ['http', 'https'])) node = { t: 'atom', node: { type: 'khImage', attrs: { src: body.trim() } } };
			} else if (end && name === 'attachment') {
				const n = /^=(\d+)$/.exec(attr);
				if (n && !/\n/.test(body)) node = { t: 'atom', node: { type: 'khAttachment', attrs: { index: +n[1], filename: body } } };
			} else if (end && name === 'url') {
				if (safeUrl(body.trim(), o.schemes)) node = { t: 'link', href: body.trim(), v: body.trim() };
			} else if (end && name === 'email') {
				if (/^[^\s@[\]]+@[^\s@[\]]+$/.test(body)) node = { t: 'link', href: 'mailto:' + body, v: body };
			}
			if (node) {
				push(node);
				pos = re.lastIndex = end.index + end[0].length;
			} else if (end && name !== 'code') {
				// Ungültig: phpBB zeigt es als Text, wir auch
				lit(text.slice(m.index, end.index + end[0].length));
				pos = re.lastIndex = end.index + end[0].length;
			} else {
				if (name === 'code') state.lossy = true;
				lit(src);
			}
			continue;
		}

		const value = attr[0] === '=' ? unquote(attr.slice(1)) : '';
		let mark = null;
		if (SIMPLE[name]) {
			if (!attr) mark = { type: SIMPLE[name] };
		} else if (name === 'color') {
			if (COLOR.test(value)) mark = { type: 'khColor', attrs: { color: value } };
		} else if (name === 'size') {
			if (/^\d{1,3}$/.test(value)) mark = { type: 'khSize', attrs: { size: +value } };
		} else if (name === 'url') {
			if (safeUrl(value, o.schemes)) mark = { type: 'link', attrs: { href: value } };
		} else if (name === 'email') {
			if (/^[^\s@[\]]+@[^\s@[\]]+$/.test(value)) mark = { type: 'link', attrs: { href: 'mailto:' + value } };
		} else if (name === '*') {
			push({ t: 'item', src });
			continue;
		} else if (BLOCKS.has(name)) {
			if (attr && !['quote', 'list', 'spoiler'].includes(name)) { state.lossy = true; lit(src); continue; }
			push({ t: 'open', name, block: true, attr, value, src });
			continue;
		}
		if (mark) push({ t: 'open', name, mark, src });
		else lit(src);
	}
	lit(text.slice(pos));
	return out;
}

/** Ordnet öffnende und schließende Tags einander zu; Übriggebliebenes wird Text. */
function match(tokens, state) {
	const stack = [];
	const toText = (tok) => { tok.t = 'text'; tok.v = tok.src; };
	tokens.forEach((tok, i) => {
		if (tok.t === 'open') stack.push(i);
		if (tok.t !== 'close') return;
		if (tok.name === '*') { tok.t = 'skip'; return; }
		const isBlock = BLOCKS.has(tok.name);
		let k = stack.length - 1;
		while (k >= 0 && tokens[stack[k]].name !== tok.name) {
			if (!isBlock && tokens[stack[k]].block) { k = -1; break; }
			k--;
		}
		if (k < 0) {
			if (stack.some((s) => tokens[s].name === tok.name)) state.lossy = true;
			toText(tok);
			return;
		}
		const open = stack[k];
		if (isBlock) {
			// Innerhalb des Blocks nicht geschlossene Tags
			stack.splice(k).slice(1).forEach((s) => { state.lossy = true; toText(tokens[s]); });
		} else {
			stack.splice(k, 1);
		}
		tokens[open].end = i;
		tok.start = open;
	});
	stack.forEach((s) => { state.lossy = true; toText(tokens[s]); });
}

/* ---------------------------------------------------------------- Aufbauen */

const ordered = (marks) => marks.sort((a, b) => MARK_ORDER.indexOf(a.type) - MARK_ORDER.indexOf(b.type));
const sameMark = (a, b) => a.type === b.type && JSON.stringify(a.attrs || null) === JSON.stringify(b.attrs || null);

function textNodes(str, marks, o, prev) {
	const out = [];
	const add = (s) => { if (s) out.push(marks.length ? { type: 'text', text: s, marks } : { type: 'text', text: s }); };
	if (!o.smilies.length) { add(str); return out; }
	let from = 0;
	for (let i = 0; i < str.length; i++) {
		const before = i ? str[i - 1] : prev;
		if (before && !/[\n .\]]/.test(before)) continue;
		const s = o.smilies.find((x) => str.startsWith(x.code, i) && !/^\w/.test(str.slice(i + x.code.length)));
		if (!s) continue;
		add(str.slice(from, i));
		out.push({ type: 'khSmiley', attrs: { code: s.code }, ...(marks.length ? { marks } : {}) });
		from = i + s.code.length;
		i = from - 1;
	}
	add(str.slice(from));
	return out;
}

function build(tokens, from, to, marks, o, state) {
	const blocks = [];
	let buf = [];
	let pending = false;
	marks = [...marks];
	const commit = () => {
		blocks.push(buf.length ? { type: 'paragraph', content: buf } : { type: 'paragraph' });
		buf = [];
	};
	const inline = (nodes) => { if (nodes.length) { pending = true; buf.push(...nodes); } };
	const block = (node) => {
		if (pending && buf.length) commit();
		pending = false;
		if (node) blocks.push(node);
	};
	const kids = (tok, i) => build(tokens, i + 1, tok.end, marks, o, state);

	for (let i = from; i < to; i++) {
		const tok = tokens[i];
		if (tok.t === 'text') {
			const lines = tok.v.split('\n');
			lines.forEach((line, k) => {
				if (k) {
					if (pending) commit();
					pending = true;
				}
				inline(textNodes(line, [...marks], o, k ? '\n' : (i > 0 ? ']' : '')));
			});
		} else if (tok.t === 'atom') {
			inline([marks.length ? { ...tok.node, marks: [...marks] } : tok.node]);
		} else if (tok.t === 'link') {
			inline([{ type: 'text', text: tok.v, marks: ordered([...marks.filter((x) => x.type !== 'link'), { type: 'link', attrs: { href: tok.href } }]) }]);
		} else if (tok.t === 'code') {
			block({ type: 'codeBlock', attrs: { language: tok.lang }, ...(tok.v ? { content: [{ type: 'text', text: tok.v }] } : {}) });
		} else if (tok.t === 'item') {
			// [*] außerhalb einer Liste zeigt phpBB als Text
			inline(textNodes(tok.src, [...marks], o, ']'));
		} else if (tok.t === 'open' && tok.mark) {
			tok.applied = tok.mark;
			tok.shadow = marks.filter((x) => x.type === tok.mark.type);
			marks = ordered([...marks.filter((x) => x.type !== tok.mark.type), tok.mark]);
		} else if (tok.t === 'close') {
			const open = tokens[tok.start];
			marks = ordered([...marks.filter((x) => x.type !== open.applied.type), ...open.shadow]);
		} else if (tok.t === 'open') {
			let node;
			if (tok.name === 'quote') {
				node = { type: 'blockquote', attrs: { raw: tok.attr }, content: kids(tok, i) };
			} else if (tok.name === 'spoiler') {
				node = { type: 'khSpoiler', attrs: { title: tok.value }, content: kids(tok, i) };
				if (tok.attr && tok.attr[0] !== '=') state.lossy = true;
			} else if (tok.name === 'h2' || tok.name === 'h3') {
				const content = [];
				kids(tok, i).forEach((p, k) => {
					if (p.type !== 'paragraph') { state.lossy = true; return; }
					if (k) content.push({ type: 'hardBreak' });
					content.push(...(p.content || []));
				});
				node = { type: 'heading', attrs: { level: +tok.name[1] }, ...(content.length ? { content } : {}) };
			} else if (tok.name === 'list') {
				node = buildList(tokens, i, marks, o, state);
			} else if (tok.name === 'table') {
				node = buildTable(tokens, i, marks, o, state);
			} else {
				// tr/td/th außerhalb einer Tabelle
				state.lossy = true;
			}
			block(node);
			i = tok.end;
		}
	}
	if (pending && buf.length) commit();
	return blocks.length ? blocks : [{ type: 'paragraph' }];
}

function buildList(tokens, i, marks, o, state) {
	const tok = tokens[i];
	const starts = [];
	for (let k = i + 1; k < tok.end; k++) {
		const t = tokens[k];
		if (t.t === 'open' && t.block) { if (!starts.length) state.lossy = true; k = t.end; continue; }
		if (t.t === 'item') starts.push(k);
		else if (!starts.length && !(t.t === 'text' && !t.v.trim())) state.lossy = true;
	}
	if (!starts.length) { state.lossy = true; return null; }
	// Auszeichnung über Punktgrenzen hinweg lässt sich nicht zuordnen
	for (let k = i + 1; k < tok.end; k++) {
		const t = tokens[k];
		if (t.t === 'open' && t.mark && starts.some((s) => s > k && s < t.end)) { state.lossy = true; return null; }
	}
	const content = starts.map((s, n) => {
		const c = build(tokens, s + 1, starts[n + 1] || tok.end, marks, o, state);
		if (c[0].type !== 'paragraph') c.unshift({ type: 'paragraph' });
		return { type: 'listItem', content: c };
	});
	if (ORDERED.includes(tok.value)) return { type: 'orderedList', attrs: { type: tok.value }, content };
	return { type: 'bulletList', attrs: { kind: tok.value || null }, content };
}

function buildTable(tokens, i, marks, o, state) {
	const children = (a, names) => {
		const out = [];
		for (let k = a + 1; k < tokens[a].end; k++) {
			const t = tokens[k];
			if (t.t === 'open' && names.includes(t.name)) { out.push(k); k = t.end; } else if (!(t.t === 'text' && !t.v.trim())) state.lossy = true;
		}
		return out;
	};
	const rows = children(i, ['tr']).map((r) => children(r, ['td', 'th']).map((c) => ({
		type: tokens[c].name === 'th' ? 'tableHeader' : 'tableCell',
		content: build(tokens, c + 1, tokens[c].end, marks, o, state),
	})));
	const width = Math.max(0, ...rows.map((r) => r.length));
	if (!width) { state.lossy = true; return null; }
	rows.forEach((r) => { while (r.length < width) r.push({ type: 'tableCell', content: [{ type: 'paragraph' }] }); });
	return { type: 'table', content: rows.map((r) => ({ type: 'tableRow', content: r })) };
}

export function parse(text, opts) {
	const o = options(opts);
	const state = { lossy: false };
	const tokens = tokenize(String(text).replace(/\r\n?/g, '\n'), o, state);
	match(tokens, state);
	return { doc: { type: 'doc', content: build(tokens, 0, tokens.length, [], o, state) }, lossy: state.lossy };
}

/* ---------------------------------------------------------------- Schreiben */

function openTag(mark) {
	const a = mark.attrs || {};
	switch (mark.type) {
		case 'bold': return '[b]';
		case 'italic': return '[i]';
		case 'underline': return '[u]';
		case 'strike': return '[s]';
		case 'khColor': return '[color=' + a.color + ']';
		case 'khSize': return '[size=' + a.size + ']';
		case 'link': {
			if (/^mailto:/i.test(a.href)) return '[email=' + a.href.slice(7) + ']';
			return '[url=' + quoteValue(a.href.replace(/\[/g, '%5B').replace(/\]/g, '%5D').replace(/ /g, '%20')) + ']';
		}
	}
	return '';
}
function closeTag(mark) {
	if (mark.type === 'link') return /^mailto:/i.test(mark.attrs.href) ? '[/email]' : '[/url]';
	return openTag(mark).replace(/^\[([a-z]+).*$/, '[/$1]');
}

const usable = (m) => MARK_ORDER.includes(m.type);
const bare = (m) => (m.type === 'link' ? { type: 'link', attrs: { href: m.attrs.href } } : m);

/** Schreibt aufeinanderfolgende Zeilen als einen Strom, damit Auszeichnungen über Umbrüche offen bleiben. */
function inlineRun(lines) {
	const items = [];
	lines.forEach((nodes, i) => {
		if (i) items.push({ nl: true });
		(nodes || []).forEach((n) => items.push(n.type === 'hardBreak' ? { nl: true } : { n, marks: (n.marks || []).filter(usable).map(bare) }));
	});
	items.forEach((it, i) => {
		if (!it.nl) return;
		let b = i;
		while (b < items.length && items[b].nl) b++;
		const prev = i ? items[i - 1].marks : [];
		it.marks = b < items.length ? prev.filter((m) => items[b].marks.some((x) => sameMark(x, m))) : [];
	});

	let out = '';
	let open = [];
	const closeTo = (n) => { while (open.length > n) out += closeTag(open.pop()); };
	items.forEach((it, i) => {
		const link = it.marks.find((m) => m.type === 'link');
		const same = (x) => x && x.marks.some((m) => link && sameMark(m, link));
		// Reine Adresse: [url]…[/url]
		const raw = link && it.n && it.n.type === 'text' && !same(items[i - 1]) && !same(items[i + 1])
			&& (it.n.text === link.attrs.href || 'mailto:' + it.n.text === link.attrs.href) && !/[[\]]/.test(it.n.text);
		const want = raw ? it.marks.filter((m) => m !== link) : it.marks;
		let keep = 0;
		while (keep < open.length && want.some((m) => sameMark(m, open[keep]))) keep++;
		closeTo(keep);
		want.filter((m) => !open.some((x) => sameMark(x, m)))
			.sort((a, b) => MARK_ORDER.indexOf(a.type) - MARK_ORDER.indexOf(b.type))
			.forEach((m) => { out += openTag(m); open.push(m); });

		if (it.nl) out += '\n';
		else if (raw) out += /^mailto:/i.test(link.attrs.href) ? `[email]${it.n.text}[/email]` : `[url]${it.n.text}[/url]`;
		else if (it.n.type === 'text') out += (it.after && /^\w/.test(it.n.text) ? ' ' : '') + it.n.text;
		else if (it.n.type === 'khSmiley') {
			// phpBB erkennt Smileys nur nach Leerzeichen, Umbruch, Punkt oder ]
			if (out && !/[\n .\]]$/.test(out)) out += ' ';
			out += it.n.attrs.code;
			if (items[i + 1]) items[i + 1].after = true;
		} else if (it.n.type === 'khImage') out += '[img]' + it.n.attrs.src.replace(/\[/g, '%5B').replace(/\]/g, '%5D') + '[/img]';
		else if (it.n.type === 'khAttachment') out += '[attachment=' + it.n.attrs.index + ']' + it.n.attrs.filename + '[/attachment]';
	});
	closeTo(0);
	return out;
}

const isEmptyP = (n) => n && n.type === 'paragraph' && !(n.content && n.content.length);

function blocksToText(nodes) {
	const parts = [];
	for (let i = 0; i < nodes.length; i++) {
		if (nodes[i].type === 'paragraph') {
			const run = [];
			while (i < nodes.length && nodes[i].type === 'paragraph') run.push(nodes[i++].content);
			i--;
			parts.push(inlineRun(run));
		} else parts.push(blockToText(nodes[i]));
	}
	return parts.join('\n');
}

const wrap = (open, inner, close) => (inner.length > 60 || inner.includes('\n') ? `${open}\n${inner}\n${close}` : open + inner + close);

function blockToText(n) {
	const c = n.content || [];
	switch (n.type) {
		case 'blockquote': return wrap('[quote' + (n.attrs.raw || '') + ']', blocksToText(c), '[/quote]');
		case 'khSpoiler': return wrap('[spoiler' + (n.attrs.title ? '=' + quoteValue(n.attrs.title) : '') + ']', blocksToText(c), '[/spoiler]');
		case 'codeBlock': return '[code' + (n.attrs.language ? '=' + n.attrs.language : '') + ']' + c.map((t) => t.text).join('') + '[/code]';
		case 'heading': return `[h${n.attrs.level}]${inlineRun([c])}[/h${n.attrs.level}]`;
		case 'bulletList':
		case 'orderedList': {
			const type = n.type === 'orderedList' ? (n.attrs.type || '1') : n.attrs.kind;
			const items = c.map((li) => {
				const kids = li.content.length > 1 && isEmptyP(li.content[0]) ? li.content.slice(1) : li.content;
				return '[*]' + blocksToText(kids);
			});
			return `[list${type ? '=' + type : ''}]\n${items.join('\n')}\n[/list]`;
		}
		case 'table': return '[table]\n' + c.map((r) => '[tr]' + (r.content || []).map((d) => {
			const t = d.type === 'tableHeader' ? 'th' : 'td';
			return `[${t}]${blocksToText(d.content || [])}[/${t}]`;
		}).join('') + '[/tr]').join('\n') + '\n[/table]';
	}
	return blocksToText(c);
}

export function serialize(doc) {
	const nodes = [...(doc.content || [])];
	while (nodes.length && isEmptyP(nodes[nodes.length - 1])) nodes.pop();
	return blocksToText(nodes);
}
