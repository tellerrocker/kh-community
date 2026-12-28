import test from 'node:test';
import assert from 'node:assert/strict';
import { parse, serialize, quoteAuthor } from '../src/bbcode.js';
import { corpus, lossy, smilies } from './corpus.mjs';
const o = { smilies };
for (const s of corpus) test('Rundreise: ' + JSON.stringify(s).slice(0, 60), () => {
	const a = parse(s, o);
	assert.equal(a.lossy, false);
	const t = serialize(a.doc);
	assert.deepEqual(parse(t, o).doc, a.doc);
	assert.equal(serialize(parse(t, o).doc), t);
	// kein Zeichen außerhalb von Tags und Leerraum geht verloren
	const plain = (x) => x.replace(/\[\/?(b|i|u|s|color|size|url|email|quote|list|\*|spoiler|h2|h3|table|tr|td|th|code)[^\]]*\]/g, '').replace(/\s+/g, '');
	assert.equal(plain(t), plain(s));
});
for (const s of lossy) test('nicht darstellbar: ' + s, () => assert.equal(parse(s, o).lossy, true));
test('Autor', () => {
	assert.equal(quoteAuthor('=admin post_id=3 time=1'), 'admin');
	assert.equal(quoteAuthor('="Max Muster" user_id=3'), 'Max Muster');
	assert.equal(quoteAuthor(''), '');
});
test('Smiley bekommt nötigen Abstand', () => {
	const doc = { content: [{ type: 'paragraph', content: [{ type: 'text', text: 'Hallo' }, { type: 'khSmiley', attrs: { code: ':)' } }, { type: 'text', text: 'du' }] }] };
	assert.equal(serialize(doc), 'Hallo :) du');
});
test('abgeschaltete BBCodes bleiben Text', () => {
	const t = '[spoiler]x[/spoiler]';
	assert.equal(serialize(parse(t, { tags: ['b'] }).doc), t);
});
