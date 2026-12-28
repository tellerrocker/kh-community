// npm run build – erzeugt die Skripte der Erweiterung
import { build } from 'esbuild';
import fs from 'node:fs';
const out = '../ext/khcommunity/editor/styles/all/template/js';
const names = { bold: 'bold', italic: 'italic', underline: 'underline', strike: 'strikethrough', color: 'baseline', size: 'a-large-small', clear: 'remove-formatting', bullet: 'list', ordered: 'list-ordered', link: 'link', image: 'image', smiley: 'smile', quote: 'quote', code: 'code-xml', spoiler: 'eye-off', table: 'table', more: 'ellipsis', undo: 'undo-2', redo: 'redo-2', down: 'chevron-down', rowBefore: 'between-horizontal-end', rowAfter: 'between-horizontal-start', colBefore: 'between-vertical-end', colAfter: 'between-vertical-start', headerRow: 'panel-top', rowDelete: 'rows-3', colDelete: 'columns-3', tableDelete: 'trash-2' };
const icons = Object.fromEntries(Object.entries(names).map(([k, n]) => [k, fs.readFileSync(`node_modules/lucide-static/icons/${n}.svg`, 'utf8').replace(/<!--.*?-->/s, '').replace(/\s*class="[^"]*"/, '').replace(/\s+/g, ' ').trim()]));
fs.writeFileSync('src/icons.js', '// erzeugt von build.mjs aus Lucide (ISC)\nexport const icons = ' + JSON.stringify(icons, null, '\t') + ';\n');
await build({ entryPoints: { editor: 'src/index.js', view: 'src/view.js', highlight: 'src/highlight.js' }, bundle: true, minify: true, format: 'iife', target: 'es2020', legalComments: 'none', charset: 'utf8', outdir: out,
	banner: { js: '/* KeyHelp Community Editor, GPL-2.0. Enthält Tiptap und ProseMirror (MIT), highlight.js (BSD-3-Clause), Lucide (ISC). Quellen: editor-src/ */' } });
for (const f of fs.readdirSync(out)) console.log(f, Math.round(fs.statSync(out + '/' + f).size / 1024) + ' KB');
