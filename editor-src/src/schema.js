import { Extension, InputRule, Mark, Node, mergeAttributes } from '@tiptap/core';
import { Plugin } from '@tiptap/pm/state';
import { Slice } from '@tiptap/pm/model';
import { Decoration, DecorationSet } from '@tiptap/pm/view';
import StarterKit from '@tiptap/starter-kit';
import { BulletList, OrderedList } from '@tiptap/extension-list';
import { TableKit } from '@tiptap/extension-table';
import { CodeBlockLowlight } from '@tiptap/extension-code-block-lowlight';
import Blockquote from '@tiptap/extension-blockquote';
import { createLowlight } from 'lowlight';
import { grammars, labels } from './languages.js';
import { parse, quoteAuthor, safeUrl } from './bbcode.js';

const el = (tag, cls, text) => {
	const e = document.createElement(tag);
	if (cls) e.className = cls;
	if (text) e.textContent = text;
	return e;
};

const Color = Mark.create({
	name: 'khColor',
	addAttributes: () => ({ color: { default: null, parseHTML: (e) => e.getAttribute('data-kh-color'), renderHTML: (a) => ({ 'data-kh-color': a.color, style: 'color: ' + a.color }) } }),
	parseHTML: () => [{ tag: 'span[data-kh-color]' }],
	renderHTML: ({ HTMLAttributes }) => ['span', HTMLAttributes, 0],
});

const Size = Mark.create({
	name: 'khSize',
	addAttributes: () => ({ size: { default: 100, parseHTML: (e) => +e.getAttribute('data-kh-size'), renderHTML: (a) => ({ 'data-kh-size': a.size, style: 'font-size: ' + a.size + '%' }) } }),
	parseHTML: () => [{ tag: 'span[data-kh-size]' }],
	renderHTML: ({ HTMLAttributes }) => ['span', HTMLAttributes, 0],
});

const Smiley = (cfg) => Node.create({
	name: 'khSmiley',
	group: 'inline',
	inline: true,
	atom: true,
	addAttributes: () => ({ code: { default: '', parseHTML: (e) => e.getAttribute('data-kh-smiley'), renderHTML: (a) => ({ 'data-kh-smiley': a.code }) } }),
	parseHTML: () => [{ tag: 'img[data-kh-smiley]', priority: 60 }],
	renderHTML({ node, HTMLAttributes }) {
		const s = cfg.smilies.find((x) => x.code === node.attrs.code) || {};
		return ['img', mergeAttributes(HTMLAttributes, { class: 'smilies', src: s.src, width: s.w, height: s.h, alt: node.attrs.code, title: s.title })];
	},
	renderText: ({ node }) => node.attrs.code,
	addInputRules() {
		if (!cfg.smilies.length) return [];
		const codes = [...cfg.smilies].map((s) => s.code).sort((a, b) => b.length - a.length).map((c) => c.replace(/[.*+?^${}()|[\]\\/-]/g, '\\$&'));
		return [new InputRule({
			find: new RegExp('(?:^|[ .\\]])(' + codes.join('|') + ')\\s$'),
			handler: ({ state, range, match }) => {
				const from = range.from + match[0].indexOf(match[1]);
				state.tr.replaceWith(from, range.to, [this.type.create({ code: match[1] }), state.schema.text(' ')]);
			},
		})];
	},
});

const Img = Node.create({
	name: 'khImage',
	group: 'inline',
	inline: true,
	atom: true,
	addAttributes: () => ({ src: { default: null } }),
	parseHTML: () => [{ tag: 'img[src]', getAttrs: (e) => (safeUrl(e.getAttribute('src') || '', ['http', 'https']) ? null : false) }],
	renderHTML: ({ HTMLAttributes }) => ['img', mergeAttributes(HTMLAttributes, { class: 'postimage', alt: '' })],
});

/** Dateiname und, falls schon hochgeladen, eine Vorschau aus phpBBs Anhangsliste */
const Attachment = (cfg) => Node.create({
	name: 'khAttachment',
	group: 'inline',
	inline: true,
	atom: true,
	addAttributes: () => ({ index: { default: 0, parseHTML: (e) => +e.getAttribute('data-index') }, filename: { default: '', parseHTML: (e) => e.getAttribute('data-filename') } }),
	parseHTML: () => [{ tag: 'span[data-kh-attachment]' }],
	renderHTML: ({ node }) => ['span', { 'data-kh-attachment': '', 'data-index': node.attrs.index, 'data-filename': node.attrs.filename }, node.attrs.filename],
	addNodeView: () => ({ node }) => {
		const dom = el('span', 'khe-attachment');
		dom.title = cfg.lang.attachment + ': ' + node.attrs.filename;
		dom.append(el('span', '', node.attrs.filename));
		// phpBB ordnet seine Anhangsliste erst nach dem Text neu
		if (/\.(png|jpe?g|gif|webp)$/i.test(node.attrs.filename)) setTimeout(() => {
			const up = window.phpbb && window.phpbb.plupload;
			const id = up && up.ids && up.ids[node.attrs.index];
			const link = id && document.querySelector(`#file-list [data-attach-id="${id}"] .file-name a`);
			if (!link) return;
			const img = el('img');
			img.src = link.href;
			img.alt = '';
			dom.prepend(img);
		}, 50);
		return { dom, ignoreMutation: () => true };
	},
});

const Quote = (cfg) => Blockquote.extend({
	addAttributes: () => ({ raw: { default: '', parseHTML: (e) => e.getAttribute('data-kh-raw') || '', renderHTML: () => ({}) } }),
	parseHTML: () => [{ tag: 'blockquote', contentElement: (e) => e.querySelector(':scope > .khe-quote-body') || e }],
	renderHTML({ node }) {
		const author = quoteAuthor(node.attrs.raw);
		const body = ['div', { class: 'khe-quote-body' }, 0];
		const attrs = { class: 'khe-quote', 'data-kh-raw': node.attrs.raw };
		return author ? ['blockquote', attrs, ['cite', { contenteditable: 'false' }, cfg.lang.wrote.replace('{name}', author)], body] : ['blockquote', attrs, body];
	},
});

const Spoiler = (cfg) => Node.create({
	name: 'khSpoiler',
	group: 'block',
	content: 'block+',
	defining: true,
	addAttributes: () => ({ title: { default: '', parseHTML: (e) => e.getAttribute('data-title') || '' } }),
	parseHTML: () => [{ tag: 'div[data-kh-spoiler]', contentElement: '.khe-spoiler-body' }],
	renderHTML: ({ node }) => ['div', { 'data-kh-spoiler': '', 'data-title': node.attrs.title }, ['div', { class: 'khe-spoiler-body' }, 0]],
	addCommands: () => ({ toggleSpoiler: () => ({ commands }) => commands.toggleWrap('khSpoiler') }),
	addNodeView: () => ({ node, editor, getPos }) => {
		const dom = el('div', 'khe-spoiler-edit');
		const input = el('input');
		input.type = 'text';
		input.maxLength = 100;
		input.placeholder = cfg.lang.spoiler;
		input.setAttribute('aria-label', cfg.lang.spoilerTitle);
		input.value = node.attrs.title;
		const set = () => editor.view.dispatch(editor.state.tr.setNodeAttribute(getPos(), 'title', input.value.replace(/[\r\n]/g, ' ')));
		input.addEventListener('input', set);
		input.addEventListener('keydown', (e) => {
			if (e.key === 'Enter' || e.key === 'ArrowDown') {
				e.preventDefault();
				editor.chain().focus(getPos() + 2).run();
			}
		});
		const contentDOM = el('div', 'khe-spoiler-body');
		dom.append(input, contentDOM);
		return {
			dom,
			contentDOM,
			update(n) {
				if (n.type !== node.type) return false;
				node = n;
				if (input.value !== n.attrs.title) input.value = n.attrs.title;
				return true;
			},
			stopEvent: (e) => e.target === input,
			ignoreMutation: (m) => !contentDOM.contains(m.target),
		};
	},
});

const lowlight = createLowlight(grammars);
const Code = (cfg) => CodeBlockLowlight.extend({
	addNodeView: () => ({ node, editor, getPos }) => {
		const dom = el('div', 'khe-code');
		const select = el('select');
		select.setAttribute('aria-label', cfg.lang.codeLang);
		const fill = (value) => {
			select.replaceChildren(new Option(cfg.lang.plain, ''));
			Object.entries(labels).forEach(([v, t]) => select.add(new Option(t, v)));
			if (value && !labels[value]) select.add(new Option(value, value));
			select.value = value || '';
		};
		fill(node.attrs.language);
		select.addEventListener('change', () => {
			editor.view.dispatch(editor.state.tr.setNodeAttribute(getPos(), 'language', select.value || null));
			editor.view.focus();
		});
		const pre = el('pre');
		const contentDOM = el('code');
		pre.append(contentDOM);
		dom.append(select, pre);
		return {
			dom,
			contentDOM,
			update(n) {
				if (n.type !== node.type) return false;
				if (n.attrs.language !== node.attrs.language) fill(n.attrs.language);
				node = n;
				return true;
			},
			stopEvent: (e) => e.target === select,
			ignoreMutation: (m) => !contentDOM.contains(m.target),
		};
	},
}).configure({ lowlight, defaultLanguage: null, enableTabIndentation: true, tabSize: 4 });

const Bullets = BulletList.extend({
	addAttributes: () => ({ kind: { default: null, parseHTML: (e) => e.getAttribute('data-kind'), renderHTML: (a) => (a.kind ? { 'data-kind': a.kind } : {}) } }),
});
const Numbers = OrderedList.extend({
	addAttributes: () => ({ type: { default: '1', parseHTML: (e) => e.getAttribute('type') || '1' } }),
});

/** Einfügen aus der Zwischenablage, Umschalt+Enter, Markierung eigener BBCodes */
const Behaviour = (cfg) => Extension.create({
	name: 'khBehaviour',
	priority: 1000,
	addKeyboardShortcuts() {
		return {
			// Eine Zeile ist ein Absatz: Umschalt+Enter bleibt im Listenpunkt, Enter beginnt den nächsten
			'Shift-Enter': () => !this.editor.isActive('codeBlock') && !this.editor.isActive('heading') && this.editor.commands.splitBlock(),
		};
	},
	addProseMirrorPlugins() {
		const names = cfg.custom.map((c) => c.tag.replace(/=$/, '').replace(/[^\w-]/g, ''));
		const tag = names.length ? new RegExp('\\[/?(?:' + names.join('|') + ')(?:[= ][^\\]]*)?\\]', 'gi') : null;
		return [new Plugin({
			props: {
				clipboardTextParser: (text, $context) => {
					if ($context.parent.type.spec.code) return null;
					const { doc } = parse(text, cfg);
					return Slice.maxOpen(this.editor.schema.nodeFromJSON(doc).content);
				},
				decorations(state) {
					if (!tag) return null;
					const found = [];
					state.doc.descendants((node, pos, parent) => {
						if (!node.isText || parent.type.spec.code) return;
						for (const m of node.text.matchAll(tag)) found.push(Decoration.inline(pos + m.index, pos + m.index + m[0].length, { class: 'khe-tag' }));
					});
					return DecorationSet.create(state.doc, found);
				},
			},
		})];
	},
});

export function extensions(cfg) {
	const has = (...t) => t.every((x) => cfg.tags.includes(x));
	const levels = [2, 3].filter((l) => has('h' + l));
	const list = [
		StarterKit.configure({
			blockquote: false,
			bulletList: false,
			orderedList: false,
			code: false,
			codeBlock: false,
			horizontalRule: false,
			heading: levels.length ? { levels } : false,
			strike: has('s') ? {} : false,
			link: has('url') ? {
				openOnClick: false,
				autolink: false,
				linkOnPaste: true,
				isAllowedUri: (url) => safeUrl(url, [...cfg.schemes, 'mailto']),
				HTMLAttributes: { class: 'postlink', target: null, rel: null },
			} : false,
			dropcursor: { class: 'khe-drop', width: 2 },
		}),
		Color, Size, Bullets, Numbers, Code(cfg), Attachment(cfg), Behaviour(cfg),
	];
	if (has('quote')) list.push(Quote(cfg));
	if (has('img')) list.push(Img);
	if (cfg.smilies.length) list.push(Smiley(cfg));
	if (has('spoiler')) list.push(Spoiler(cfg));
	if (has('table', 'tr', 'td')) list.push(TableKit.configure({ table: { resizable: false } }));
	return list;
}
