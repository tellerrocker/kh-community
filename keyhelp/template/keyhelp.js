/* KeyHelp-Style: Farbmodus, mobile Navigation, Kopieren von Codeblöcken, Gelöst-Marke */
(function () {
	'use strict';

	var root = document.documentElement;
	var german = /^de/.test(root.lang);

	document.querySelectorAll('.kh-theme').forEach(function (button) {
		button.addEventListener('click', function () {
			var mode = root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
			root.setAttribute('data-theme', mode);
			try { localStorage.setItem('kh-theme', mode); } catch (e) {}
		});
	});

	// Reiter und Fußleiste dürfen umbrechen, statt von phpBB in ein Menü geklappt zu werden
	document.querySelectorAll('#tabs, #minitabs, .page-footer .linklist').forEach(function (el) {
		el.setAttribute('data-skip-responsive', 'true');
	});

	var burger = document.querySelector('.kh-burger');
	var bar = document.querySelector('.kh-bar');
	if (burger && bar) {
		var setOpen = function (open) {
			bar.classList.toggle('kh-open', open);
			burger.setAttribute('aria-expanded', open);
		};
		burger.addEventListener('click', function () {
			setOpen(!bar.classList.contains('kh-open'));
		});
		document.addEventListener('keydown', function (e) {
			if (e.key === 'Escape' && bar.classList.contains('kh-open')) {
				setOpen(false);
				burger.focus();
			}
		});
	}

	// phpBB markiert den Code per selectCode(); hier landet er zusätzlich in der Zwischenablage
	document.addEventListener('click', function (e) {
		var link = e.target.closest && e.target.closest('.codebox > p a');
		if (!link || !navigator.clipboard) {
			return;
		}
		var label = link.textContent;
		navigator.clipboard.writeText(link.closest('.codebox').querySelector('code').innerText).then(function () {
			link.textContent = german ? 'Kopiert' : 'Copied';
			setTimeout(function () { link.textContent = label; }, 1600);
		}, function () {});
	});

	// Die Erweiterung „Topic Solved“ gibt [GELÖST] als zweiten Titellink aus
	document.querySelectorAll('.topictitle + .topictitle, .topic-title a + a').forEach(function (a) {
		var m = /^\s*\[(.+)\]\s*$/.exec(a.textContent);
		if (m) {
			a.textContent = m[1].charAt(0) + m[1].slice(1).toLowerCase();
			a.classList.add('kh-solved');
		}
	});
})();
