import hljs from 'highlight.js/lib/core';
import { grammars, labels } from './languages.js';
Object.entries(grammars).forEach(([name, g]) => hljs.registerLanguage(name, g));
document.querySelectorAll('pre code[class*="language-"]').forEach((code) => {
	const lang = (/language-([\w+-]+)/.exec(code.className) || [])[1];
	if (!hljs.getLanguage(lang) || code.closest('.khe')) return;
	code.innerHTML = hljs.highlight(code.textContent, { language: lang, ignoreIllegals: true }).value;
	const head = code.closest('.codebox') && code.closest('.codebox').querySelector('p');
	if (head && head.firstChild && head.firstChild.nodeType === 3) head.firstChild.textContent = (labels[lang] || lang) + ' ';
});
