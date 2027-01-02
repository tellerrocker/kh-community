# Modern Forum

Eine Erweiterung für phpBB 3.3, die zwölf fehlende Funktionen nachrüstet. Jede lässt sich einzeln ein- und ausschalten. Sie passt sich Farben und Dunkelmodus des verwendeten Styles an.

## Funktionen

| Bereich | Was dazukommt |
| --- | --- |
| Reaktionen | Sechs Reaktionen pro Beitrag mit Zähler und Namen, eine je Mitglied. Der Verfasser wird gesammelt benachrichtigt. |
| Erwähnungen | `@Name` oder `@"Name mit Leerzeichen"`, mit Vorschlägen beim Tippen. Benachrichtigt werden nur Mitglieder, die den Beitrag lesen dürfen. |
| Lösungen | In ausgewählten Foren markieren Verfasser oder Moderatoren eine Antwort als Lösung. Sie steht dann direkt unter der Frage, das Thema trägt „Gelöst“. |
| Live-Ansicht | Neue Antworten erscheinen ohne Neuladen. |
| Entwürfe | Texte werden beim Tippen gespeichert und beim nächsten Öffnen wiederhergestellt, auch auf einem anderen Gerät. |
| Vorschau | Beim Überfahren eines Themas: erster Beitrag und Lösung oder letzte Antwort. |
| Sofortsuche | Strg + K oder Klick ins Suchfeld: Themen, Foren und Mitglieder. |
| Ähnliche Themen | Vorschläge beim Eröffnen eines Themas. |
| App und Push | Als App installierbar, Nachrichten auf Handy und Rechner. Ohne fremde Bibliothek und ohne Anmeldung bei einem Dienst. |
| Suchmaschinen | Linkvorschau mit Bild, Sitemap, strukturierte Daten, auf Wunsch lesbare Adressen. |
| Spamschutz | Unsichtbare Rechenaufgabe statt Bilderrätsel, ohne Datenübertragung an Dritte. |
| Bilder | Fotos werden beim Hochladen gedreht, verkleinert und als WebP gespeichert. Aufnahmeort und Kameradaten werden entfernt. |

## Voraussetzungen

phpBB 3.3.6 oder neuer, PHP 7.4 oder neuer mit `gd` (samt FreeType und WebP), `openssl` und `curl`. App und Push brauchen HTTPS.

## Installieren

1. Vorher Datenbank und Dateien sichern.
2. Das Paket nach `ext/` entpacken, sodass es `ext/modern/forum/composer.json` gibt.
3. Administration, Anpassen, Erweiterungen verwalten: „Modern Forum“ aktivieren.
4. Administration, Erweiterungen, Modern Forum: unter „Foren mit Fragen“ die Foren wählen, in denen es Lösungen geben soll.

Ab Werk ausgeschaltet sind nur **Spamschutz** (er ersetzt die bisher gewählte Aufgabe) und **lesbare Adressen**.

Bei Verwendung von Modern Admin wird dessen Version 1.0.1 oder neuer gebraucht.

## Lesbare Adressen

Die Einstellungsseite zeigt die nötige Regel für `.htaccess` und prüft, ob sie aktiv ist. Sie gehört direkt unter `RewriteEngine on`. Erst danach einschalten. Ein Update von phpBB überschreibt `.htaccess`, dann die Regel erneut eintragen. Alte Adressen funktionieren weiter.

Für nginx:

```nginx
rewrite ^/[^/]+-t([0-9]+)$ /viewtopic.php?t=$1 last;
rewrite ^/[^/]+-f([0-9]+)$ /viewforum.php?f=$1 last;
```

## Push

Jedes Mitglied schaltet Nachrichten selbst ein: Persönlicher Bereich, Einstellungen, Benachrichtigungen. Auf iPhone und iPad muss das Forum dafür zuerst zum Home-Bildschirm hinzugefügt werden. Der Server muss ausgehende HTTPS-Verbindungen zu den Push-Diensten von Google, Mozilla, Apple und Microsoft aufbauen dürfen.

Der Text ist verschlüsselt und nur auf dem Gerät lesbar. Der jeweilige Dienst sieht, dass und wann eine Nachricht an ein Gerät geht. Das gehört in die Datenschutzerklärung.

## Gespeicherte Daten

Reaktionen, nicht abgeschickte Entwürfe (60 Tage) und die Push-Adressen der angemeldeten Geräte. Beim Löschen eines Mitglieds werden sie mitgelöscht. „Daten löschen“ in der Erweiterungsverwaltung entfernt alles. Bereits nach WebP umgewandelte Bilder und die Dateiendung `webp` bleiben.

## Testen

`tests/forum.mjs` im Hauptordner des Repositorys prüft alle Funktionen in einem laufenden Testforum. Nicht gegen ein echtes Forum laufen lassen, es legt Themen an.

Lizenz: GPL-2.0-only. Die Schrift im Vorschaubild ist Schibsted Grotesk (SIL OFL 1.1).
