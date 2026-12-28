import { Editor } from '@tiptap/core';
import { Slice } from '@tiptap/pm/model';
import { Selection } from '@tiptap/pm/state';
import { parse, serialize } from './bbcode.js';
import { extensions } from './schema.js';
import { createToolbar } from './toolbar.js';

const STORE = 'khe-mode';
const stored = () => { try { return localStorage.getItem(STORE); } catch (e) { return null; } };
const store = (v) => { try { localStorage.setItem(STORE, v); } catch (e) { /* privates Fenster */ } };

function start(holder) {
	const cfg = { ...JSON.parse(holder.querySelector('[data-khe="data"]').textContent), ...JSON.parse(holder.querySelector('[data-khe="flags"]').textContent) };
	const form = holder.closest('form');
	const textarea = form && form.querySelector('textarea[name="message"], textarea[name="signature"]');
	if (!textarea) return;

	// Was das Forum hier nicht erlaubt, bietet der Editor nicht an und lässt es als Text stehen
	const off = [['url', cfg.url], ['email', cfg.url], ['img', cfg.img], ['quote', cfg.quote]].filter((x) => !x[1]).map((x) => x[0]);
	cfg.tags = ['b', 'i', 'u', 'color', 'size', 'url', 'email', 'img', 'quote', 'code', 'list', 'attachment', ...cfg.tags].filter((t) => !off.includes(t));
	if (!cfg.smilies_on) cfg.smilies = [];
	const L = cfg.lang;

	const box = textarea.closest('.message-box') || textarea.parentNode;
	const native = Object.getOwnPropertyDescriptor(HTMLTextAreaElement.prototype, 'value');
	const raw = { get: () => native.get.call(textarea), set: (v) => native.set.call(textarea, v) };

	const root = document.createElement('div');
	root.className = 'khe';
	const mount = document.createElement('div');
	mount.className = 'khe-mount';
	const note = document.createElement('p');
	note.className = 'khe-note';
	note.setAttribute('role', 'status');
	note.hidden = true;
	const back = document.createElement('button');
	back.type = 'button';
	back.className = 'khe-switch khe-back';
	back.textContent = L.visual;
	back.title = L.visualTip;
	box.before(root);
	box.append(back);
	box.after(note);
	box.classList.add('khe-source-box');

	let visual = false;
	let baseline = '';  // Text und zugehörige Fassung des Editors beim Laden
	let loaded = '';
	let timer = 0;
	let bookmark = null;

	const editor = new Editor({
		element: mount,
		extensions: extensions(cfg),
		editorProps: {
			attributes: { class: 'khe-content content', role: 'textbox', 'aria-multiline': 'true', 'aria-label': L.editor, tabindex: String(textarea.tabIndex > 0 ? textarea.tabIndex : 0) },
			handleKeyDown: (view, e) => {
				if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) {
					const submit = form.querySelector('[name="post"], [name="submit"]');
					if (submit) { flush(); submit.click(); return true; }
				}
				return false;
			},
			handlePaste: (view, e) => {
				const files = [...(e.clipboardData ? e.clipboardData.files : [])];
				// Office legt neben dem Text auch ein Bild ab: Text hat Vorrang
				if (!files.length || e.clipboardData.types.includes('text/html') || e.clipboardData.types.includes('text/plain')) return false;
				return upload(files);
			},
			handleDrop: (view, e, slice, moved) => {
				const files = [...(e.dataTransfer ? e.dataTransfer.files : [])];
				if (moved || !files.length) return false;
				const at = view.posAtCoords({ left: e.clientX, top: e.clientY });
				if (at) editor.commands.setTextSelection(at.pos);
				e.preventDefault();
				upload(files);
				return true;
			},
		},
		onUpdate: () => { clearTimeout(timer); timer = setTimeout(flush, 150); },
	});

	/** Schreibt den Stand des Editors ins Textfeld. Unveränderter Text bleibt Zeichen für Zeichen, wie er war. */
	function flush() {
		clearTimeout(timer);
		if (!visual) return;
		const text = serialize(editor.getJSON());
		const next = text === baseline ? loaded : text;
		if (next !== raw.get()) {
			raw.set(next);
			textarea.dispatchEvent(new Event('input', { bubbles: true }));
		}
	}

	function load(text) {
		const { doc, lossy } = parse(text, cfg);
		if (lossy) return false;
		editor.commands.setContent(doc, { emitUpdate: false });
		loaded = text;
		baseline = serialize(editor.getJSON());
		return true;
	}

	/** Von außen gesetzter Text (Anhang gelöscht, Entwurf, andere Erweiterungen) */
	function setValue(text) {
		raw.set(text);
		if (!visual) return;
		const at = editor.state.selection.from;
		if (load(raw.get())) editor.commands.setTextSelection(Math.min(at, editor.state.doc.content.size));
		else show(false, true);
	}

	function show(on, lossy) {
		if (on && !load(raw.get())) { on = false; lossy = true; }
		if (!on) flush();
		visual = on;
		root.hidden = !on;
		document.documentElement.classList.toggle('khe-on', on);
		box.classList.toggle('khe-hidden', on);
		note.hidden = !lossy;
		note.textContent = lossy ? L.lossy : '';
		return on;
	}

	/** BBCode an der Schreibmarke einsetzen */
	function insert(text) {
		const { doc } = parse(text, cfg);
		const node = editor.schema.nodeFromJSON(doc);
		const inline = node.childCount === 1 && node.firstChild.type.name === 'paragraph';
		if (inline) {
			editor.view.dispatch(editor.state.tr.replaceSelection(new Slice(node.content, 1, 1)).scrollIntoView());
		} else {
			const endsInBlock = node.lastChild.type.name !== 'paragraph';
			const tr = editor.state.tr.replaceSelection(Slice.maxOpen(node.content, false));
			if (endsInBlock) {
				// weiterschreiben hinter dem Block
				let end = tr.selection.$from;
				const after = end.depth ? end.after(1) : end.pos;
				if (!tr.doc.nodeAt(after)) tr.insert(after, editor.schema.nodes.paragraph.create());
				tr.setSelection(Selection.near(tr.doc.resolve(Math.min(after + 1, tr.doc.content.size))));
			}
			editor.view.dispatch(tr.scrollIntoView());
		}
		editor.view.focus();
		// Sprungmarken wie href="#postingbox" nehmen den Fokus gleich wieder weg
		requestAnimationFrame(() => { if (document.activeElement === document.body) editor.view.focus(); });
	}

	/* ---- Hochladen über phpBBs eigene Anhänge ---- */
	const uploader = () => {
		const p = window.phpbb && window.phpbb.plupload;
		return p && p.uploader && p.uploader.addFile && document.getElementById('attach-panel') ? p : null;
	};
	const waiting = new Set();
	let bound = false;
	function upload(files) {
		const p = uploader();
		if (!p) return false;
		if (!bound) {
			bound = true;
			p.uploader.bind('FileUploaded', (up, file) => {
				const mine = file.getNative && waiting.delete(file.name);
				if (!mine || !visual) return;
				const before = [...file.kheIds];
				// phpBB ordnet die Anhänge im eigenen Handler neu, danach steht der Index fest
				setTimeout(() => {
					const index = p.ids.findIndex((id) => !before.includes(id));
					if (index < 0) return;
					insert('[attachment=' + index + ']' + p.data[index].real_filename + '[/attachment]');
				}, 0);
			});
			p.uploader.bind('BeforeUpload', (up, file) => { file.kheIds = [...(p.ids || [])]; });
		}
		files.forEach((f, i) => {
			const name = f.name && f.name !== 'image.png' ? f.name : 'bild-' + Date.now() + (i || '') + '.png';
			waiting.add(name);
			p.uploader.addFile(f, name);
		});
		return true;
	}

	const bar = createToolbar(editor, cfg, {
		onSource: () => { store('source'); show(false); textarea.focus(); },
		pickFiles: () => !!uploader(),
	});
	root.append(bar.root, mount);
	back.addEventListener('click', () => { store('visual'); if (show(true)) editor.commands.focus('end'); });

	/* ---- Andere Skripte arbeiten weiter mit dem Textfeld ---- */
	Object.defineProperty(textarea, 'value', { configurable: true, get: () => { flush(); return raw.get(); }, set: setValue });
	form.addEventListener('submit', flush, true);
	form.addEventListener('formdata', flush);
	const focus = textarea.focus.bind(textarea);
	textarea.focus = (o) => (visual ? editor.view.focus() : focus(o));

	if (window.insert_text) {
		const original = window.insert_text;
		window.insert_text = function (text, spaces, popup) {
			if (visual && !popup) insert(spaces ? ' ' + text + ' ' : text);
			else original.apply(this, arguments);
		};
	}
	if (window.bbfontstyle) {
		const original = window.bbfontstyle;
		window.bbfontstyle = function (open, close) {
			if (visual) insert(open + editor.state.doc.textBetween(editor.state.selection.from, editor.state.selection.to, '\n') + close);
			else original.apply(this, arguments);
		};
	}
	if (window.addquote) {
		const original = window.addquote;
		window.addquote = function () {
			// Eine Auswahl im Editor ist nicht der Text, der zitiert werden soll
			const sel = window.getSelection();
			if (sel.anchorNode && root.contains(sel.anchorNode)) sel.removeAllRanges();
			return original.apply(this, arguments);
		};
	}

	/* ---- „BBCode ausschalten“: dann gilt der Text, wie er dasteht ---- */
	const disable = form.querySelector('input[name="disable_bbcode"][type="checkbox"], input[name="disable_bbcode"][type="hidden"]');
	const allowed = () => !disable || (disable.type === 'checkbox' && !disable.checked);
	const sync = () => {
		back.hidden = !allowed();
		if (!allowed() && visual) show(false);
	};
	if (disable) disable.addEventListener('change', sync);
	sync();
	if (allowed() && stored() !== 'source') show(true);
	else show(false);

	window.khEditor = { editor, insert, isVisual: () => visual };
}

document.querySelectorAll('.khe-config').forEach((holder) => {
	// Geht etwas schief, bleibt phpBBs Editor stehen
	try { start(holder); } catch (e) {
		document.documentElement.classList.remove('khe-on');
		document.querySelectorAll('.khe').forEach((x) => x.remove());
		document.querySelectorAll('.khe-hidden').forEach((x) => x.classList.remove('khe-hidden'));
		console.error(e);
	}
});
