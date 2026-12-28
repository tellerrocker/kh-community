# KeyHelp Community Editor

Erweiterung für phpBB 3.3. Ersetzt den BBCode-Editor durch einen WYSIWYG-Editor auf Basis von
[Tiptap](https://tiptap.dev) (MIT). Gespeichert wird weiterhin BBCode: Alte Beiträge, Suche, Zitate und
Benachrichtigungen funktionieren unverändert.

Aktiv ist er beim Schreiben und Bearbeiten von Beiträgen, in der Schnellantwort, in privaten Nachrichten,
Entwürfen und der Signatur. Er läuft mit dem KeyHelp-Style und mit prosilver.

## Installation

1. Den Ordner `ext/khcommunity` in den Ordner `ext/` des Forums hochladen, sodass `ext/khcommunity/editor/ext.php` existiert.
2. Im Administrationsbereich **Anpassen → Erweiterungen verwalten** „KeyHelp Community Editor“ aktivieren.

## Neue BBCodes

`[s]`, `[h2]`, `[h3]`, `[spoiler]` / `[spoiler=Titel]` und `[table]` mit `[tr]`, `[th]`, `[td]`. Gibt es eines dieser Tags im
Forum schon, bleibt es unangetastet. `[code=bash]` kennt phpBB bereits; die Erweiterung zeigt die Sprache an und hebt den Code hervor.

- **Deaktivieren:** Die BBCodes bleiben, Beiträge sehen weiter richtig aus.
  Beim Deaktivieren über die Kommandozeile kann das Forum einige Sekunden lang einen Template-Fehler zeigen, bis der
  PHP-Zwischenspeicher abläuft. Über den Administrationsbereich passiert das nicht.
- **Arbeitsdaten löschen:** Entfernt die BBCodes. Ihre Tags stehen dann als Text in neuen und neu bearbeiteten Beiträgen;
  in älteren verlieren sie ihre Darstellung. Eine Datensicherung vorher ist ratsam.

## Verhalten

- Der Knopf **BBCode** wechselt zum Quelltext. Die Wahl merkt sich der Browser.
- Text, den der Editor nicht sicher darstellen kann (etwa ein nicht geschlossenes Tag), öffnet er im Quelltext.
- Wer einen Beitrag öffnet und ohne Änderung speichert, verändert kein Zeichen.
- Eigene BBCodes des Forums stehen unter **Weitere BBCodes** und erscheinen im Editor als Tags.
- Bilder aus der Zwischenablage oder per Ziehen werden normale phpBB-Anhänge. Es gelten die Rechte und Größen des Forums.
- Was ein Forum nicht erlaubt (Bilder, Links, Smileys), bietet der Editor nicht an.
- Ohne JavaScript erscheint phpBBs Editor.

## Entwicklung

Quellen des Skripts: `editor-src/` im Repository. `styles/all/template/js/*.js` ist erzeugt.

```bash
npm ci && npm run build && npm test
```

`test/browser.mjs` prüft den Editor in einem laufenden Testforum.

Lizenz: GPL-2.0. Enthaltene Bibliotheken: siehe `THIRD-PARTY.txt`.
