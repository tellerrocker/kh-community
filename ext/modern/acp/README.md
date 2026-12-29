# Modern Admin

Erweiterung für phpBB 3.3, die den Administrationsbereich neu gestaltet. Unabhängig vom Style des Forums.
phpBBs Dateien werden nicht verändert; nach dem Deaktivieren ist sofort der gewohnte Bereich wieder da.

- **Eine Seitenleiste** statt Reitern und Linkliste, auf dem Handy als Schublade
- **Suche** (Strg K) über alle Seiten und die Einstellungen von phpBB, mit Sprung zum Feld; öffnet auch Benutzer
- **Startseite** mit offenen Aufgaben, Kennzahlen, letzten Aktionen und Systemdaten
- **Formulare** mit Schaltern, Speicherleiste und Warnung vor dem Verlassen
- **Listen** per Ziehen, Pfeiltasten oder Menü sortieren; Aktionen sind beschriftet
- **Hell und dunkel** (je Browser), **Akzentfarbe** unter Allgemein → Board-Einstellungen

## Installation

1. Den Ordner `modern` nach `ext/` hochladen, sodass `ext/modern/acp/ext.php` existiert.
2. **Anpassen → Erweiterungen verwalten → Modern Admin → Aktivieren**.

Lässt sich der Admin-Bereich einmal nicht bedienen, schaltet die Kommandozeile die Erweiterung ab:

```bash
php bin/phpbbcli.php extension:disable modern/acp
```

## Technik

- Ersetzt werden nur fünf Vorlagen (`adm/modern/`): Kopf, Fuß, Kopf der Popups, Startseite und ein gemeinsamer Kopfteil.
  Alle Template-Events sind erhalten. Nach größeren phpBB-Updates diese Vorlagen mit `adm/style/` vergleichen.
- phpBBs `admin.css` bleibt als unterste CSS-Ebene aktiv, damit Seiten anderer Erweiterungen funktionieren.
- Die Suche liest die Einstellungen aus `acp_board.php` und `acp_attachments.php`. Einzelne Einstellungen anderer Erweiterungen
  findet sie nicht, deren Seiten schon.
- Browser: aktuelle Versionen von Chrome, Edge, Firefox und Safari.

Prüfung in einem Testforum: `tests/admin.mjs` im Repository.

Lizenz: GPL-2.0. Schrift: Schibsted Grotesk, SIL Open Font License (`adm/style/grotesk-LICENSE.txt`).
