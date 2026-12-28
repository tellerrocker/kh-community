// Lädt die Hervorhebung nur auf Seiten, die Code mit Sprachangabe zeigen
(() => {
	if (!document.querySelector('pre code[class*="language-"]')) return;
	const own = document.currentScript && document.currentScript.src;
	if (!own) return;
	const s = document.createElement('script');
	s.src = own.replace('view.js', 'highlight.js');
	document.head.append(s);
})();
