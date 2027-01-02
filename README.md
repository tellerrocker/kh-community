# KeyHelp – phpBB-Style für die KeyHelp Community

Style für phpBB 3.3 (entwickelt und getestet mit 3.3.20), hell und dunkel, erbt von prosilver.

Das Gestaltungsprinzip kommt aus dem KeyHelp-Logo: ein offener Rahmen, an dem unten ein Zahnrad andockt.
Karten, Avatare und Forensymbole haben diese Rahmenform. Das rote Zahnrad bedeutet immer dasselbe: Hier gibt es Ungelesenes.

Zum Repository gehört auch die Erweiterung **KeyHelp Community Editor**, die den BBCode-Editor durch einen
WYSIWYG-Editor ersetzt: [Anleitung](ext/khcommunity/editor/README.md), Paket `dist/khcommunity-editor-1.0.0.zip`.
Style und Erweiterung funktionieren auch einzeln.

Die Erweiterung **Modern Admin** gestaltet den Administrationsbereich neu, ohne KeyHelp-Bezug und für jedes phpBB-3.3-Forum:
[Anleitung](ext/modern/acp/README.md), Paket `dist/modern-acp-1.0.1.zip`.

Die Erweiterung **Modern Forum** rüstet phpBB mit Reaktionen, Erwähnungen, Lösungen, Live-Ansicht, Entwürfen, Sofortsuche,
App und Push, Linkvorschau, Spamschutz und Bildverkleinerung nach. Seit 2.0.0 kommen Passkeys und zweiter Schritt,
gestaltete E-Mails, Moderationswerkzeuge, Schlagwörter und Merkliste, Datenschutz und eine Schnittstelle dazu, ebenfalls für jedes phpBB-3.3-Forum:
[Anleitung](ext/modern/forum/README.md), Paket `dist/modern-forum-2.0.0.zip`.

## Installation

1. `dist/keyhelp-1.0.1.zip` entpacken und den Ordner `keyhelp` nach `styles/` des Forums hochladen.
2. Im Administrationsbereich **Anpassen → Styles installieren** öffnen und „KeyHelp“ installieren.
3. Den Style zuerst nur im eigenen Profil einstellen und testen, danach als Standard-Style setzen.
4. Nach jeder Änderung an Template-Dateien **Allgemein → Cache leeren**.

prosilver muss installiert bleiben (`styles/prosilver`), darf aber deaktiviert sein.

## Anpassen

| Was | Wo |
| --- | --- |
| Symbol je Forum | `template/kh_forum_icons.html` (Foren-ID → Symbol). Ein im Administrationsbereich hinterlegtes Forenbild hat Vorrang. |
| Keyweb-Banner: Text, Preis, Ziel | `template/kh_banner.html`; Datei leeren, um den Banner abzuschalten |
| Links im Fuß | `template/kh_footer_links.html` |
| Logo | `template/kh_logo.html` (SVG, Farben über `--logo-*`) |
| Farben, Schrift, Eckenform | `theme/kh-tokens.css`; Dunkelmodus unter `[data-theme="dark"]` |
| Schriftart DIN W01 der KeyHelp-Website | Lizenzierte Dateien in `theme/fonts/` legen und in `kh-tokens.css` einbinden. Ausgeliefert wird die freie DINish. |

Gruppenfarben kommen aus dem Administrationsbereich. Das phpBB-Grün der globalen Moderatoren (`#00AA00`) ist auf
hellem Grund kontrastarm; `#007A33` ist besser lesbar. Im Dunkelmodus hellt der Style Gruppenfarben auf.

## Erweiterungen

Die überschriebenen Templates enthalten alle Template-Events von prosilver 3.3.20. Erweiterungen, die eigene Dateien nur
unter `styles/prosilver` mitbringen, funktionieren über die Vererbung. Der Zusatz `[GELÖST]` hinter Thementiteln wird
als grünes Etikett dargestellt.

## Aufbau

- `theme/stylesheet.css` lädt die Struktur von prosilver in eine CSS-Ebene (`@layer`), ohne deren Farben.
  Die `kh-*.css` liegen außerhalb und gewinnen immer.
- `kh-icons.css` und `kh-reset.css` sind erzeugt, bitte nicht von Hand ändern.
- Keine externen Dateien: Schriften und Symbole liegen im Style.
- Browser: CSS-Ebenen brauchen Chrome/Edge ab 99, Firefox ab 97, Safari ab 15.4.

## Neue phpBB-Version

```bash
python3 scripts/build.py check --prosilver /pfad/zu/phpBB/styles/prosilver/template
```

meldet Events, die in neuen Templates dazugekommen sind. Danach mit `python3 scripts/build.py zip` neu packen.

## Lizenzen

Templates und CSS: GPL-2.0 (abgeleitet von prosilver). Schrift DINish: SIL OFL 1.1. Symbole: Lucide, ISC.
KeyHelp- und Keyweb-Logo sind Kennzeichen der Keyweb AG und nicht Teil der freien Lizenzen.
