# Modern Forum

Eine Erweiterung für phpBB 3.3, die fehlende Funktionen nachrüstet: vom zweiten Schritt bei der Anmeldung bis zur Schnittstelle für eigene Programme. Jede lässt sich einzeln ein- und ausschalten. Sie passt sich Farben und Dunkelmodus des verwendeten Styles an.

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

Seit Version 2.0.0:

| Bereich | Was dazukommt |
| --- | --- |
| Konto | Passkeys (Fingerabdruck, Gesicht, PIN), Code aus einer App als zweiter Schritt, Ersatzcodes, auf Wunsch Pflicht fürs Team. Geräteliste mit Abmelden aus der Ferne, E-Mail bei neuem Gerät. Anmelden mit GitHub, Microsoft und Apple. |
| E-Mail | Gestaltete E-Mails mit Textfassung, Abbestellen mit einem Klick, Zusammenfassung täglich oder wöchentlich, Antworten per E-Mail. |
| Moderation | Arbeitsliste für Meldungen und wartende Beiträge, Textbausteine, Bearbeitungsverlauf mit Wiederherstellen, Bremse für neue Mitglieder, Aufstieg bewährter Mitglieder in eine Gruppe. |
| Themen | Schlagwörter, Merkliste mit Notiz und Erinnerung, Stummschalten, später veröffentlichen, persönliche Startseite. |
| Datenschutz | Eigene Daten herunterladen, Konto selbst löschen mit Wartezeit, Löschfristen für IP-Adressen, Protokolle und Verlauf. |
| Schnittstelle | REST-Schnittstelle mit persönlichen Schlüsseln und OpenAPI-Beschreibung, Webhooks für eigene Dienste, Discord und Slack. |

Seit Version 2.1.0:

| Bereich | Was dazukommt |
| --- | --- |
| Unterhaltungen | Ein durchgehender Verlauf je Person oder Runde statt einzelner Privater Nachrichten: live, mit Bildern, Lesebestätigung, Stummschalten, Bearbeiten und Zurückziehen, solange niemand gelesen hat. Alle bisherigen Nachrichten stehen darin. |
| Suche | Sucht im Text aller Beiträge, verzeiht Tippfehler, zeigt die Fundstelle und filtert nach Forum, Schlagwort, Zeitraum und Stand. Auch mit Strg + K. |
| Team-Seite | Große Porträts mit Name, Rolle, grober Angabe zur letzten Aktivität und Nachricht-Knopf. |

## Voraussetzungen

phpBB 3.3.6 oder neuer, PHP 7.4 oder neuer mit `gd` (samt FreeType und WebP), `openssl` und `curl`. App, Push und Passkeys brauchen HTTPS.

## Installieren

1. Vorher Datenbank und Dateien sichern.
2. Das Paket nach `ext/` entpacken, sodass es `ext/modern/forum/composer.json` gibt.
3. Administration, Anpassen, Erweiterungen verwalten: „Modern Forum“ aktivieren.
4. Administration, Erweiterungen, Modern Forum: unter „Foren mit Fragen“ die Foren wählen, in denen es Lösungen geben soll.

Ab Werk ausgeschaltet ist, was Zugangsdaten braucht oder spürbar eingreift: Spamschutz (er ersetzt die bisher gewählte Aufgabe), lesbare Adressen, Pflicht zum zweiten Schritt, Antworten per E-Mail, Bremse für neue Mitglieder, Konto selbst löschen, alle Löschfristen, Schnittstelle und Webhooks.

Bei Verwendung von Modern Admin wird dessen Version 1.0.1 oder neuer gebraucht.

## Von 1.0.0 oder 2.0.0 aktualisieren

1. Datenbank und Dateien sichern.
2. Modern Forum **deaktivieren**, dabei **nicht** „Daten löschen“ wählen.
3. Den Ordner `ext/modern/forum` löschen und durch den neuen ersetzen.
4. Modern Forum wieder aktivieren. Einstellungen, Reaktionen und Lösungen bleiben.

Mit 2.1.0 sind Unterhaltungen, Suche und Team-Seite sofort eingeschaltet. Abschalten lassen sie sich unter Modern Forum, „Nachrichten, Suche, Team“.

## Unterhaltungen

Sie nutzen phpBBs Private Nachrichten. Nach dem Abschalten ist der alte Bereich mit allen Nachrichten wieder da, nur Titel und Teilnehmerlisten der Runden zeigt er nicht. Zwei Dinge sind zu beachten:

- Für Bilder schaltet die Erweiterung Dateianhänge in Privaten Nachrichten ein und erlaubt dort die Dateigruppen mit Bildern. Wer das nicht möchte, schaltet „Bilder in Unterhaltungen“ aus. Der vorherige Zustand kommt dann zurück.
- Der alte Bereich begrenzt die Nachrichten je Ordner und kann überzählige löschen. Vor dem Abschalten deshalb die Höchstzahl in den Einstellungen für Private Nachrichten heraufsetzen.

Wer einer Runde beitritt, sieht nur, was danach geschrieben wird. Ordner und Filterregeln gibt es in den Unterhaltungen nicht.

## Suche

Nach dem Einschalten nimmt die Erweiterung alle Beiträge in ein eigenes Verzeichnis auf, die neuesten zuerst, im Hintergrund bei Seitenaufrufen. Bis das fertig ist, sucht das Forum wie bisher. Schneller geht es auf dem Server:

```bash
php bin/phpbbcli.php modern-forum:index
```

Das Verzeichnis braucht etwa das Fünffache des Platzes der Beiträge in der Datenbank. Die in phpBB eingestellte Suche bleibt für die erweiterte Suche und die Suche nach Verfassern zuständig.

## Team-Seite

Gruppen und Reihenfolge kommen aus „Gruppenpositionen verwalten“. Die Rolle ist der Rang des Mitglieds, ohne Rang steht nur die Gruppe darüber. Wer seinen Onlinestatus verbirgt, bleibt ohne Angabe zur Aktivität. Scharfe Porträts brauchen Avatare ab 400 Pixeln, ab Werk erlaubt phpBB nur 90.

## Anmeldung und zweiter Schritt

Mitglieder richten alles unter „Konto und Sicherheit“ im Menü hinter ihrem Namen ein. Passkeys gelten für die Adresse des Forums. Nach einem Umzug auf eine andere Domain müssen sie neu angelegt werden.

Gerät und Ersatzcodes verloren: Administration, Modern Forum, Anmeldung, „Zweiten Schritt zurücksetzen“. Ist das eigene Konto betroffen, hilft auf dem Server

```bash
php bin/phpbbcli.php modern-forum:reset-login NAME
```

oder ohne Konsole vorübergehend diese Zeile in `config.php`:

```php
define('MODERN_FORUM_NO_2FA', true);
```

Solange die Erweiterung deaktiviert ist, reicht für **alle** Konten wieder das Kennwort.

GitHub, Microsoft und Apple erscheinen in phpBBs eigener Anmeldung über fremde Konten (Allgemein, Authentifizierung, „Oauth“). Die Zugangsdaten stellt der jeweilige Anbieter aus. Bei Apple gehört in das Feld „Secret“ `TEAM-ID:SCHLÜSSEL-ID:INHALT`, wobei INHALT der Text der `.p8`-Datei ohne die Zeilen BEGIN und END ist (phpBB speichert hier höchstens 255 Zeichen).

## Antworten per E-Mail

Das Forum braucht ein eigenes, sonst ungenutztes Postfach mit IMAP. Der Anbieter muss Adressen mit Pluszeichen zustellen. Jede Mail trägt eine eigene Antwortadresse. Angenommen wird eine Antwort nur, wenn auch der Absender zum Mitglied passt, und sie läuft durch dieselben Rechte wie ein Beitrag im Forum. Die letzte Frage, ob ein Absender echt ist, entscheidet der Mailserver: Er sollte SPF, DKIM und DMARC prüfen.

Anbieter, die nur OAuth für IMAP zulassen, etwa Microsoft 365, funktionieren nicht.

## Zeitgesteuertes

Geplante Themen, Erinnerungen, Zusammenfassungen, Postfach und Webhooks laufen über phpBBs Hintergrundaufgaben. Ohne Besucher passiert nichts. Wer es pünktlich braucht, richtet einen Cronjob im Abstand von höchstens fünf Minuten für `php bin/phpbbcli.php cron:run` ein und stellt phpBB unter „Servereinstellungen“ darauf um.

## Schnittstelle

Nach dem Einschalten legt jeder Berechtigte unter „Konto und Sicherheit“, Reiter „Schnittstelle“, einen Schlüssel an. Ein Schlüssel darf genau, was sein Konto darf.

```bash
curl -H "Authorization: Bearer mf_…" https://forum.example/app.php/api/v1/topics
```

Entfernt der Server diese Kopfzeile, geht auch `X-Api-Key: mf_…`. Alle Aufrufe beschreibt `/app.php/api/v1/openapi.json`.

Webhooks tragen die Kopfzeile `X-Forum-Signature: sha256=…`, das HMAC-SHA256 des unveränderten Inhalts mit dem beim Anlegen angezeigten Geheimnis. Bei Fehlern folgen bis zu vier weitere Versuche. Empfänger ohne den Haken „intern“ erfahren nur, was Gäste lesen dürfen.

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

Reaktionen, Unterhaltungen (Titel, Teilnehmer, zuletzt geöffnet), das Wortverzeichnis der Suche, nicht abgeschickte Entwürfe (60 Tage), Push-Adressen, angemeldete Geräte mit IP-Adresse, Passkeys (nur der öffentliche Teil), der Schlüssel der Authenticator-App, Schlagwörter, Merkliste, geplante Themen, frühere Fassungen bearbeiteter Beiträge und Schlüssel der Schnittstelle (nur als Prüfsumme). Beim Löschen eines Mitglieds wird gelöscht, was zu ihm gehört. Beiträge bleiben stehen, beim selbst gelöschten Konto ohne Namen und IP-Adresse. Wer im Text eines Beitrags genannt ist, bleibt dort genannt. „Daten löschen“ in der Erweiterungsverwaltung entfernt alles. Bereits nach WebP umgewandelte Bilder und die Dateiendung `webp` bleiben.

Das Kennwort des Postfachs liegt unverschlüsselt in der Datenbank, genau wie phpBBs Kennwort für den Versand. Dasselbe gilt für den Schlüssel der Authenticator-App: Wer die Datenbank lesen kann, kann damit Codes erzeugen. Passkeys haben diese Schwäche nicht.

## Testen

`tests/forum.mjs` und `tests/forum2.mjs` im Hauptordner des Repositorys prüfen alle Funktionen in einem laufenden Testforum, `tests/anbieter.php` die fremden Anmeldungen mit nachgestellten Antworten. Nicht gegen ein echtes Forum laufen lassen, sie legen Themen an und löschen Daten.

Lizenz: GPL-2.0-only. Die Schrift im Vorschaubild ist Schibsted Grotesk (SIL OFL 1.1). Den QR-Code zeichnet qrcode-generator von Kazuhiko Arase (MIT).
