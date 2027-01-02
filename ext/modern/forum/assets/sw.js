// Zeigt Push-Nachrichten an und hält ohne Verbindung eine verständliche Seite bereit. Forenseiten werden nicht zwischengespeichert.
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (e) => e.waitUntil(self.clients.claim()));

self.addEventListener('push', (e) => {
	let m = {};
	try { m = e.data.json(); } catch (x) { /* leere Nachricht */ }
	e.waitUntil(self.registration.showNotification(m.title || T.site, { body: m.body || '', icon: T.icon, tag: m.tag, renotify: !!m.tag, data: { url: m.url || T.home } }));
});

self.addEventListener('notificationclick', (e) => {
	e.notification.close();
	const url = new URL(e.notification.data.url, self.location.origin);
	if (url.origin !== self.location.origin) return;
	e.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((tabs) => {
		// Wer gerade schreibt, soll seinen Text nicht verlieren: nur ein Fenster mit genau dieser Seite wiederverwenden
		const open = tabs.find((t) => t.url.split('#')[0] === url.href.split('#')[0]);
		return open ? open.focus() : self.clients.openWindow(url.href);
	}));
});

const esc = (s) => s.replace(/[&<>"]/g, (c) => '&#' + c.charCodeAt(0) + ';');
self.addEventListener('fetch', (e) => {
	if (e.request.mode !== 'navigate' || e.request.method !== 'GET') return;
	e.respondWith(fetch(e.request).catch(() => new Response(
		'<!DOCTYPE html><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>' + esc(T.offline) + '</title>'
		+ '<style>:root{color-scheme:light dark}body{font:17px/1.5 system-ui,sans-serif;max-width:32rem;margin:20vh auto;padding:0 24px}h1{font-size:1.6rem;margin:0 0 .4em}button{font:inherit;padding:.6em 1.1em;margin-top:1em;border:1px solid;border-radius:6px;background:none;color:inherit;cursor:pointer}</style>'
		+ '<h1>' + esc(T.offline) + '</h1><p>' + esc(T.offlineText) + '</p><button onclick="location.reload()">' + esc(T.retry) + '</button>',
		{ status: 503, headers: { 'Content-Type': 'text/html; charset=utf-8' } })));
});
