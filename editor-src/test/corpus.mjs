export const smilies = [{ code: ':)' }, { code: ':D' }, { code: ':-)' }, { code: ':?' }, { code: ':?:' }];
export const corpus = [
 'Hallo Welt', 'a\nb\n\nc', '[b]fett[/b] und [i]kursiv[/i]', '[b]a\nb[/b]\nc', '[b]a[i]b[/b]c[/i]', '[b][i][u][s]alle[/s][/u][/i][/b]',
 '[color=#ff0000]rot[/color] [size=150]groß[/size]', '[color=red]a [color=blue]b[/color] c[/color]',
 '[url]https://keyhelp.de[/url]', '[url=https://keyhelp.de/a?b=1&c=2]Text [b]fett[/b][/url]', '[url=https://a.de]a\nb[/url]', '[email]a@b.de[/email]', '[email=a@b.de]Mail[/email]',
 '[url=javascript:alert(1)]x[/url]', '[url]nix[/url]',
 '[img]https://keyhelp.de/x.png[/img] daneben', 'Text\n[quote]foo[/quote]\nText', 'Text\n\n[quote=admin post_id=34 time=1766932390 user_id=2]\nZeile 1\n\nZeile 2\n[/quote]\n\nAntwort',
 '[quote="Max Muster" user_id=3][quote=anna]innen[/quote]\naußen[/quote]', "[quote=O'Neil]x[/quote]",
 '[code]a [b]b[/b] :)\n\n  c[/code]', 'vor\n[code=php]<?php echo 1;[/code]\nnach', '[code]\nx\n[/code]',
 '[list][*]eins[*]zwei[/list]', '[list=1]\n[*]eins\n[*]zwei\n[list=a]\n[*]innen\n[/list]\n[*]drei\n[/list]\ndanach', '[list]\n[*]a\nb\n[*][quote]q[/quote]\n[/list]', '[b][list][*]eins[/list][/b]',
 'Smiley :) und :D und a:) und :)a', ':)', '[b]:)[/b]', 'Frage :?: ok',
 '[attachment=0]bild.png[/attachment]\nText', '[spoiler]geheim[/spoiler]', '[spoiler=Titel mit "x"]a\nb[/spoiler]', '[spoiler="Mein Titel"]a[/spoiler]',
 '[h2]Titel[/h2]\nText\n[h3]Unter [i]x[/i][/h3]', '[table]\n[tr][th]A[/th][th]B[/th][/tr]\n[tr][td]1[/td][td][b]2[/b]\n3[/td][/tr]\n[/table]\nEnde',
 '[unbekannt]x[/unbekannt] [foo=bar]', 'Log: [Mon Dec 28] [error] [client 1.2.3.4] x', 'array[0] = [1,2]; [*] kein', 'https://keyhelp.de und www.x.de', '[/b] allein', 'Ende[quote]a[/quote]weiter', '<b>&amp; "x"</b>', '  eingerückt  text',
 '[quote]a[/quote][quote]b[/quote]', '[size=85][color=#00aa00]klein grün[/color][/size]',
];
export const lossy = ['[b]offen', '[quote]offen', '[list]Text[*]a[/list]', '[list][b][*]a[*]b[/b][/list]', '[code]offen', '[b][quote]a[/b][/quote]', '[table]x[/table]', '[td]x[/td]', '[quote][b]a[/quote]b[/b]'];
