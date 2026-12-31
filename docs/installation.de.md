# Installation

([English](installation.md))

Sie brauchen etwa zehn Minuten, ein FTP-Programm und Zugang zur Verwaltungsoberfläche Ihres Hosters. Kurz gefasst:

1. [ZIP-Datei entpacken und den Ordner hochladen](#1-hochladen)
2. [Die Domain auf dessen Ordner `public/` zeigen lassen](#2-webroot-festlegen), wenn Ihr Hoster das erlaubt
3. [Die Adresse öffnen und den Installer ausfüllen](#3-installer-ausführen), direkt nach dem Hochladen
4. [Zwei Adressen öffnen, um den Schutz zu prüfen](#4-schutz-prüfen)
5. [Den Cronjob einrichten](#5-cronjob-einrichten)

Wenn etwas nicht klappt, hilft die [Fehlersuche](troubleshooting.de.md).

## Voraussetzungen

- Webhosting mit PHP 8.4 oder neuer
- PHP-Erweiterungen `pdo_sqlite`, `curl`, `openssl`, `mbstring`
- Apache 2.4 (für nginx siehe [nginx.md](nginx.md), auf Englisch)

## 1. Hochladen

Laden Sie `plain-uptime-<Version>.zip` von den [Veröffentlichungen](https://github.com/timokox/plain-uptime/releases) herunter und entpacken Sie die Datei auf Ihrem Computer. Laden Sie den Ordner `plain-uptime` mit seinem ganzen Inhalt per FTP hoch. Wählen Sie einen Ort, den keine andere Website verwendet.

Achten Sie darauf, dass auch die versteckten Dateien mit dem Namen `.htaccess` übertragen werden; manche FTP-Programme zeigen sie nicht an. PHP muss in `config/` und `storage/` schreiben dürfen.

## 2. Webroot festlegen

**Empfohlen:** Lassen Sie Ihre Domain oder Subdomain auf das Verzeichnis `public/` zeigen. Alles andere ist dann über das Web nicht erreichbar.

**Alternative:** Wenn Sie das Webroot nicht ändern können, legen Sie den gesamten Projektordner hinein. Die `.htaccess`-Dateien leiten Anfragen dann nach `public/` um und sperren die übrigen Verzeichnisse. Dafür ist Apache 2.4 mit aktivierten `.htaccess`-Dateien nötig.

## 3. Installer ausführen

Rufen Sie die Adresse Ihrer Installation **unmittelbar nach dem Hochladen** im Browser auf und schließen Sie den Installer ab. Bis dahin gilt: **Wer die Seite zuerst öffnet, kann das Administratorkonto anlegen.** Verwenden Sie eine `https`-Adresse, wenn Sie eine haben.

Der Installer fragt nach Benutzername, E-Mail-Adresse, Passwort (mindestens 12 Zeichen, höchstens 72 Byte) und Sprache (Deutsch oder Englisch).

### Prüfungen

Die Seite prüft zuerst Ihr Hosting. Ein Fehler verhindert die Installation, eine Warnung nicht.

| Prüfung | Wenn sie fehlschlägt |
|---|---|
| PHP 8.4 oder neuer (Fehler) | Wählen Sie in der Verwaltungsoberfläche Ihres Hosters eine neuere PHP-Version. |
| Erweiterungen `pdo_sqlite`, `curl`, `openssl`, `mbstring` (Fehler) | Aktivieren Sie die fehlende Erweiterung in der Verwaltungsoberfläche oder fragen Sie Ihren Hoster. |
| `config/` und `storage/` beschreibbar (Fehler) | Ändern Sie mit Ihrem FTP-Programm oder in der Verwaltungsoberfläche die Rechte des Verzeichnisses, sodass PHP darin schreiben darf. |
| Ausgehendes HTTPS (Warnung) | Fragen Sie Ihren Hoster, ob PHP ausgehende Verbindungen aufbauen darf. Die Überwachung wird sie brauchen. |
| `storage/` nicht von außen erreichbar (Fehler) | Die Datenbank könnte von jedem heruntergeladen werden. Legen Sie das Webroot auf `public/`, oder stellen Sie sicher, dass die `.htaccess`-Dateien hochgeladen wurden und angewendet werden. |
| `storage/` konnte nicht geprüft werden (Warnung) | Prüfen Sie es von Hand, bevor Sie das Formular absenden, siehe unten. |
| Gleichzeitige Prüfungen (Warnung) | Ihr Hoster sperrt `curl_multi`. Die Monitore werden nacheinander geprüft, bei vielen Monitoren reicht die Zeit eines Laufs dann eventuell nicht. Fragen Sie Ihren Hoster, ob er die Funktion freigibt. |

Um ausgehendes HTTPS zu prüfen, sendet der Installer eine Anfrage an `https://example.com`. Außerdem ruft er seine eigene Adresse auf, um den Schutz von `storage/` zu prüfen und festzustellen, ob Adressen ohne `index.php` funktionieren; Letzteres wird automatisch eingestellt.

**`storage/` von Hand prüfen:** Laden Sie eine Textdatei namens `test.txt` nach `storage/` hoch und rufen Sie `/storage/test.txt` auf, relativ zur Adresse Ihrer Installation. Endet diese Adresse auf `/public`, probieren Sie es zusätzlich ohne `/public`. Sie müssen 403 (Zugriff verweigert) oder 404 (nicht gefunden) erhalten, niemals den Inhalt der Datei. Löschen Sie die Datei danach.

### Ergebnisseite

Nach erfolgreicher Installation zeigt die Seite zwei Wege, die Prüfungen per Cronjob auszuführen: eine Befehlszeile und eine Webadresse mit geheimem Token. Richten Sie einen davon ein, siehe [Schritt 5](#5-cronjob-einrichten).

Nach der Installation ist der Installer gesperrt und antwortet mit 403.

## 4. Schutz prüfen

Rufen Sie diese beiden Adressen im Browser auf, relativ zur Adresse Ihrer Installation:

- `/config/config.php`
- `/app/bootstrap.php`

| Webroot | Erwartete Antwort |
|---|---|
| Gesamter Projektordner | 403 (Zugriff verweigert) |
| `public/` | 403 oder 404 (nicht gefunden) |

Jede andere Antwort, auch eine leere Seite mit Status 200, bedeutet, dass die Dateien nicht geschützt sind. Verwenden Sie die Installation erst, wenn das behoben ist, etwa indem Sie das Webroot auf `public/` legen.

## 5. Cronjob einrichten

Kopieren Sie den Befehl oder die Webadresse von der Ergebnisseite in die Cronjobs Ihres Hosters und lassen Sie den Cronjob jede Minute laufen. Beides finden Sie später auch unter „Einstellungen“, „Cronjob“. [Cronjob einrichten](cron.de.md) beschreibt den Weg bei gängigen Hostern und was Sie tun können, wenn Ihr Hoster keine Cronjobs anbietet.

Legen Sie dann Ihren ersten Monitor an und unter „Einstellungen“, „Benachrichtigungen“ einen Kanal für die Nachrichten. Nach ein bis zwei Minuten zeigt die Übersicht das erste Ergebnis und keine Warnung zum Cronjob.

## Anmeldung

Jede Seite außer den öffentlichen Statusseiten erfordert eine Anmeldung. Eine Sitzung endet nach 12 Stunden ohne Anfrage, spätestens aber nach 7 Tagen.

Fehlgeschlagene Anmeldungen sind innerhalb von 15 Minuten begrenzt: 5 für denselben Benutzernamen von derselben Adresse und 20 von einer Adresse. Ein Browser, der schon einmal angemeldet war, hat einen eigenen Zähler. Greift eine Sperre, können Sie warten oder den Browser eine ALTCHA-Prüfung lösen lassen und Ihr Passwort dann erneut eingeben. Die Prüfung braucht JavaScript und HTTPS. Sie ist Teil der Anwendung; es wird nichts von anderen Servern geladen.

Unter Ihrem Benutzernamen oben können Sie Benutzername, E-Mail-Adresse und Passwort ändern sowie Sprache und Zeitzone einstellen. Für einen neuen Namen oder eine neue Adresse brauchen Sie Ihr aktuelles Passwort. Eine Passwortänderung meldet alle anderen Browser ab.

### Zwei-Faktor-Anmeldung

Unter „Mein Konto“ können Sie die Zwei-Faktor-Anmeldung einrichten. Zusätzlich zum Passwort ist dann bei jeder Anmeldung ein Code aus einer Authenticator-App nötig. Scannen Sie den QR-Code mit der App oder geben Sie den Schlüssel von Hand ein, und bestätigen Sie mit einem Code und Ihrem Passwort. Die Uhr des Telefons und die des Servers müssen richtig gehen.

Danach erscheinen einmalig zehn **Wiederherstellungscodes**. Jeder gilt für eine Anmeldung, falls das Telefon fehlt. Bewahren Sie sie getrennt vom Telefon auf. Auf derselben Seite können Sie neue erzeugen, die alten werden dann ungültig, oder die Zwei-Faktor-Anmeldung ausschalten.

Der Link aus „Passwort vergessen“ per E-Mail ändert nur das Passwort, der Code bleibt nötig. Fehlen Telefon und Wiederherstellungscodes, hilft der Weg [ohne E-Mail](#passwort-vergessen): Er setzt ein neues Passwort und schaltet die Zwei-Faktor-Anmeldung aus. Der Schlüssel der App ist mit dem `app_key` aus `config/config.php` verschlüsselt.

## Cronjob

Ohne Cronjob wird nichts automatisch geprüft. Beide Wege stehen fertig zum Kopieren unter „Einstellungen“, „Cronjob“; die Einrichtung bei gängigen Hostern beschreibt [Cronjob einrichten](cron.de.md). Führen Sie einen davon **jede Minute** aus:

- **Befehl** (empfohlen): `php /pfad/zu/plain-uptime/bin/cron.php`. Der Pfad zu PHP ist je nach Hoster verschieden. Der Befehl muss unter demselben Benutzer laufen wie die Website, weil nur dieser die Datenbank lesen darf. Auf Shared Hosting ist das normalerweise der Fall, auf einem eigenen Server nehmen Sie den Cronjob des Webserver-Benutzers, nicht den von root.
- **Webadresse** mit Token, falls Ihr Hoster keine Befehle erlaubt oder ein externer Dienst den Aufruf übernimmt. Ein Lauf dauert dann höchstens 25 Sekunden. Halten Sie die Adresse geheim.

Dort sehen Sie auch die letzten Läufe und das erkannte Intervall. Bleibt der Cronjob aus oder läuft er seltener als ein Monitor geprüft werden soll, erscheint dort und in der Übersicht eine Warnung. Was nicht in einen Lauf passt, kommt im nächsten zuerst an die Reihe. Während eines ausstehenden Datenbank-Updates wird nicht geprüft.

Die Anwendung kann ihren eigenen Ausfall nicht bemerken: Fällt Ihr Hoster aus, läuft auch der Cronjob nicht.

## Monitore

Die Übersicht zeigt zuerst laufende Ausfälle und darunter alle Monitore mit den letzten 24 Stunden in halben Stunden. Sie aktualisiert sich alle 30 Sekunden selbst. „Monitor anlegen“ fragt, was geprüft werden soll, alles andere ist voreingestellt. Monitore mit derselben Gruppe stehen zusammen. „Jetzt prüfen“ startet eine einzelne Prüfung und zeigt Ergebnis, Antwortzeit und gegebenenfalls die Fehlerursache an. Die Methode steht unter „Erweiterte Einstellungen“: Für eine normale Website bleibt es bei GET. HEAD ruft nur die Kopfdaten ab, POST sendet eine leere Anfrage.

Die Art der Prüfung wählen Sie beim Anlegen, später lässt sie sich nicht mehr ändern:

- **Website**: jede HTTP- oder HTTPS-Adresse. Es zählt der Statuscode.
- **Text auf einer Seite**: wie eine Website, zusätzlich muss ein Text im Quelltext der Seite vorkommen oder fehlen. Durchsucht wird nur das erste Megabyte.
- **TLS-Zertifikat**: ob das Zertifikat eines Servers vertrauenswürdig ist, zum Namen passt und nicht abgelaufen ist. Alles andere ist ein Ausfall. Eine einstellbare Zahl von Tagen vor dem Ablauf kommt je Zertifikat eine Warnung. Das geht mit allen Diensten, die von Anfang an verschlüsseln, zum Beispiel HTTPS, SMTPS und IMAPS, aber nicht mit STARTTLS.
- **Port**: ob ein TCP-Port Verbindungen annimmt. Gesendet wird nichts. Viele Hoster sperren ausgehende Verbindungen zu anderen Ports als 80 und 443, dann schlägt die Prüfung immer fehl.
- **DNS**: ob eine Domain die erwarteten Einträge der Art A, AAAA, CNAME, MX, NS oder TXT hat. Weitere Einträge stören nicht. DNS-Prüfungen laufen am Ende eines Laufs nacheinander, weil PHP nicht mehrere gleichzeitig abfragen kann. Sie brauchen die PHP-Funktion `dns_get_record`.
- **Heartbeat**: ob sich ein eigenes Skript, zum Beispiel ein Backup, regelmäßig meldet. Die Seite des Monitors zeigt eine Adresse, die das Skript nach jedem Durchlauf aufruft, mit GET, HEAD oder POST und ohne Anmeldung. Kommt innerhalb von Intervall und Toleranz kein Aufruf, meldet der nächste Lauf des Cronjobs sofort einen Ausfall, ohne Bestätigung. Die Überwachung beginnt mit dem ersten Aufruf, auch nach einer Pause. Je Intervall wird höchstens ein Aufruf als Prüfung gespeichert. Die Antwort ist `OK` oder der Status 503, solange die Datenbank gesperrt ist oder ein Update braucht; das Skript sollte es dann noch einmal versuchen. Wer die Adresse kennt, kann sich anstelle Ihres Skripts melden. Sie wird unverschlüsselt gespeichert und kann im Zugriffsprotokoll Ihres Webservers stehen.

Zugangsdaten und Header-Werte werden mit dem `app_key` aus `config/config.php` verschlüsselt gespeichert und nicht wieder angezeigt. Ohne diesen Schlüssel sind sie verloren. Tragen Sie geheime Tokens nicht in die Adresse ein: Sie wird unverschlüsselt gespeichert und angezeigt.

### Ausfälle

Ein einzelner Fehler ist noch kein Ausfall. Wenn die Zeit reicht, wird die Prüfung nach wenigen Sekunden wiederholt. Gelingt sie dann, wird der Fehler verworfen. Sonst folgt die nächste Prüfung nach höchstens einer Minute. Erst wenn so viele Prüfungen in Folge fehlgeschlagen sind, wie unter „Bestätigungen“ eingestellt ist, gilt der Monitor als ausgefallen. Bei 1 Bestätigung geschieht das sofort und ohne Wiederholung.

„Ausfälle“ listet alle mit Beginn, Ende, Dauer und Ursache auf, die Seite eines Monitors zeigt nur seine eigenen. Als Beginn zählt der erste Fehler, nicht die Bestätigung. Ein Ausfall endet auch, wenn Sie den Monitor pausieren oder seine Adresse ändern. „Jetzt prüfen“ ändert den Zustand nur, wenn der Monitor noch auf seine erste Prüfung wartet und das Ziel erreichbar ist.

### Verfügbarkeit und gespeicherte Daten

Die Seite eines Monitors zeigt für die letzten 24 Stunden, 7, 30 oder 90 Tage den Verlauf der Antwortzeit, die Ausfälle und die Verfügbarkeit: den Anteil der erfolgreichen Prüfungen, auf zwei Nachkommastellen abgerundet. Zeiträume beginnen mit einer vollen Stunde. Pausen zählen nicht mit.

Einzelne Prüfungen bleiben 14 Tage gespeichert, einstellbar unter „Einstellungen“, „Datenaufbewahrung“. Bevor sie gelöscht werden, fasst der Cronjob sie je Stunde und je Tag (UTC) zusammen. Stundenwerte bleiben 90 Tage, Tageswerte und Ausfälle dauerhaft erhalten. Bei 50 Monitoren mit Minutenintervall bleibt die Datenbank bei etwa 60 MB.

### Export und Import

Unter „Einstellungen“, „Export und Import“ laden Sie alle Monitore als JSON-Datei herunter und lesen sie in einer anderen Installation wieder ein. Ergebnisse, Ausfälle, Kanäle, Wartungsfenster und Statusseiten sind nicht enthalten; für eine vollständige Kopie siehe [Datensicherung](#datensicherung).

Die Datei enthält **keine Zugangsdaten**: weder Anmeldungen noch Header, und auch keine Adressen von Heartbeats. Die geprüften Adressen stehen lesbar darin.

Der Import zeigt zuerst eine Vorschau und legt erst nach Ihrer Bestätigung etwas an:

- Es gelten dieselben Regeln wie im Formular. Fehlerhafte Einträge werden mit dem Grund angezeigt und übersprungen.
- Vorhandene Monitore bleiben unverändert. Als vorhanden gilt ein Monitor mit derselben Art, demselben Namen und demselben Ziel, bei DNS auch derselben Art des Eintrags und bei Text auf einer Seite demselben Text und derselben Bedingung.
- Monitore, denen Zugangsdaten oder Header fehlen, werden pausiert angelegt. Tragen Sie die Daten ein und setzen Sie den Monitor fort.
- Heartbeats bekommen eine neue Adresse, die Sie in Ihrem Skript eintragen müssen.
- Neue Monitore verwenden die Kanäle, die im Formular vorausgewählt wären.

Eine Datei darf höchstens 1 MB groß sein und 500 Monitore enthalten.

### Interne Adressen prüfen

Adressen, die nicht öffentlich sind, zum Beispiel `127.0.0.1` oder `192.168.0.10`, sind gesperrt, auch als Ziel einer Weiterleitung. Betreiben Sie die Anwendung auf einem eigenen Server und möchten interne Dienste prüfen, ergänzen Sie in `config/config.php`:

```php
'allow_private_targets' => true,
```

Lassen Sie die Sperre auf Shared Hosting eingeschaltet. Monitore könnten sonst interne Dienste des Hosters erreichen.

## Benachrichtigungen

Unter „Einstellungen“, „Benachrichtigungen“ richten Sie Kanäle ein. Ein Kanal sendet eine Nachricht, sobald ein Ausfall bestätigt ist, und eine, wenn das Ziel wieder erreichbar ist. Neue Kanäle gelten für alle vorhandenen Monitore und sind bei neuen vorausgewählt; beides lässt sich im Formular ändern. „Testnachricht senden“ zeigt sofort, ob ein Kanal funktioniert.

Im Formular eines Monitors können Sie außerdem eine **Erinnerung bei anhaltendem Ausfall** einschalten, alle 15 Minuten bis alle 24 Stunden, gerechnet ab Beginn des Ausfalls. Solange eine frühere Nachricht zu diesem Ausfall noch auf den Versand wartet, kommt keine weitere hinzu.

Nachrichten werden am Ende eines Cron-Laufs gesendet, ein langsamer Mailserver hält deshalb keine Prüfung auf. Schlägt der Versand fehl, wird er nach 1, 5, 15 und 60 Minuten wiederholt. Nach fünf Fehlversuchen steht die Nachricht auf der Seite „Cronjob“ und lässt sich dort erneut senden. Bricht ein Lauf genau im Moment des Versands ab, kann eine Nachricht doppelt ankommen.

### E-Mail

Tragen Sie unter „Mail-Einstellungen“ die Absenderadresse und den SMTP-Server ein, sie gelten für alle E-Mail-Kanäle. Ohne Server wird die PHP-Funktion `mail()` verwendet, deren Nachrichten häufiger im Spam landen. Die Adresse dieser Installation wird für die Links in Nachrichten gebraucht.

### Telegram, Discord, Slack und ntfy

Tokens, Webhook-Adressen und ntfy-Themen werden verschlüsselt gespeichert und nicht wieder angezeigt.

| Dienst | Das brauchen Sie |
|---|---|
| Telegram | Legen Sie bei `@BotFather` einen Bot an und kopieren Sie sein Token. Schreiben Sie dem Bot eine Nachricht oder nehmen Sie ihn in eine Gruppe auf. Die Chat-ID steht danach als `chat.id` in der Antwort von `https://api.telegram.org/bot<Token>/getUpdates`. |
| Discord | Kanal bearbeiten → Integrationen → Webhooks. Kopieren Sie die Webhook-Adresse. |
| Slack | Eine Slack-App mit eingeschalteten „Incoming Webhooks“. Kopieren Sie die Adresse für den gewünschten Kanal. |
| ntfy | Die Adresse des Servers, zum Beispiel `https://ntfy.sh`, und ein Thema. Wer das Thema kennt, kann auf öffentlichen Servern mitlesen; wählen Sie also einen langen, zufälligen Namen. Ein Zugangstoken ist nur nötig, wenn der Server eine Anmeldung verlangt. |

### Eigene Texte

„Texte anpassen“ auf der Seite eines Kanals ändert Betreff und Text für Ausfall, Erinnerung, Erholung und bald ablaufende Zertifikate. Leere Felder verwenden den Standardtext. Platzhalter wie `:monitor` oder `:duration` werden ersetzt, die Seite listet alle auf.

### Webhook

Jede Nachricht ist eine POST-Anfrage mit JSON. Jeder Status von 200 bis 299 gilt als empfangen, Weiterleitungen werden nicht verfolgt.

```json
{
  "id": 42,
  "event": "monitor.down",
  "occurred_at": 1782900060,
  "subject": "Ausfall: Shop",
  "text": "Shop ist nicht erreichbar. …",
  "url": "https://status.example.org/monitors/7",
  "monitor": {"id": 7, "name": "Shop", "target": "https://shop.example.org/"},
  "incident": {"id": 12, "started_at": 1782900000, "ended_at": null, "cause": "status", "detail": "HTTP 503"},
  "expires_at": null
}
```

`event` ist `monitor.down`, `monitor.reminder`, `monitor.up`, `monitor.expiring` oder `channel.test`. Bei einem Test sind `id`, `monitor` und `incident` `null`, bei `monitor.expiring` nur `incident`. `expires_at` ist der Ablauf des Zertifikats und `null` bei Monitoren, die keines prüfen. Zeiten sind Unix-Sekunden in UTC. Eine doppelt zugestellte Nachricht hat dieselbe `id`.

Mit einem Schlüssel für die Signatur enthält der Header `X-Signature-256` den Wert `sha256=` und den HMAC-SHA256 des Inhalts als Hexadezimalzahl. Berechnen Sie ihn über den unveränderten Inhalt und vergleichen Sie beide in konstanter Zeit, in PHP mit `hash_equals()`.

## Wartungsfenster

Unter „Einstellungen“, „Wartung“ planen Sie Arbeiten: einmalig (höchstens 30 Tage) oder täglich, wöchentlich oder monatlich wiederkehrend (höchstens 24 Stunden). Ein Fenster gilt für einzelne Monitore und für Gruppen. Bei einer Gruppe zählen die Monitore, die zum Zeitpunkt der Wartung dazugehören. Benennen Sie eine Gruppe um, müssen Sie den neuen Namen auch im Fenster auswählen.

Während der Wartung laufen die Prüfungen weiter, aber Ausfälle lösen keine Nachricht aus und zählen nicht zur Verfügbarkeit. Dauert ein Ausfall über das Ende hinaus, wird er danach gemeldet. War ein Monitor schon vorher ausgefallen, bleibt er es; ist er während der Wartung wieder erreichbar, erhalten Sie die Entwarnung sofort. Ein Heartbeat, der in der Wartung ausbleibt, gilt als entschuldigt. Der nächste muss innerhalb von Intervall und Toleranz nach dem Ende kommen, deshalb kann ein Alarm bei täglichen Aufgaben rund einen Tag später kommen.

Fenster wirken nie rückwirkend: Anlegen, Ändern und Löschen gelten ab dem Speichern. Die Uhrzeit bezieht sich auf die Zeitzone des Fensters und bleibt bei der Zeitumstellung gleich.

## Statusseiten

Unter „Einstellungen“, „Statusseiten“ legen Sie öffentliche Seiten unter `/status/<name>` an. Sie zeigen den Gesamtstatus, die Verfügbarkeit jedes Monitors über 90 Tage (Tage in UTC) und die Ausfälle der letzten 30 Tage. Besucher brauchen keine Anmeldung und kein JavaScript, und Cookies gibt es nur bei Seiten mit Passwort.

Sie wählen die Monitore, ihre Reihenfolge und für jeden einen **öffentlichen Namen**. Nur dieser ist sichtbar: Adressen, Fehlerursachen und die internen Namen der Monitore erscheinen nie. Wählen Sie öffentliche Namen, die ebenfalls nichts verraten. Neue Seiten bitten Suchmaschinen, sie nicht aufzunehmen; im Formular können Sie das erlauben.

Ein Tag ist gelb, wenn mindestens eine Prüfung fehlgeschlagen ist, und rot, wenn weniger als 95 % der Prüfungen erfolgreich waren. Pausierte Monitore zählen nicht zum Gesamtstatus. Läuft der Cronjob nicht mehr, meldet die Seite einen unbekannten Status.

Die Seiten werden 30 Sekunden in `storage/cache/` zwischengespeichert, damit viele Besucher wenig Last erzeugen. Weil auch Browser sie 30 Sekunden behalten, kann ein neuer Ausfall bis zu einer Minute später erscheinen. Das Formular zeigt außerdem den Code für ein **Badge**, ein kleines Bild mit dem Gesamtstatus für Ihre Website.

**Wartung:** Während eines Wartungsfensters zeigt die Seite die betroffenen Dienste als „In Wartung“. Ist die Ankündigung im Fenster eingeschaltet, steht dort außerdem der Zeitraum, bis zu 7 Tage im Voraus. Die Bezeichnung des Fensters erscheint nie. Wenn Sie etwas erklären möchten, schreiben Sie eine Meldung.

**Meldungen:** Auf der Seite einer Statusseite schreiben Sie Meldungen, zum Beispiel zu einer Störung, die die Prüfungen nicht erkennen, und ergänzen sie um Aktualisierungen. Solange eine Meldung offen ist, meldet die Seite nicht, dass alles verfügbar ist. Der Stand „Behoben“ schließt sie, danach bleibt sie noch 30 Tage sichtbar. Veröffentlichte Texte lassen sich nicht ändern, nur mit der ganzen Meldung löschen.

**Passwort:** Mit Passwort fragt die Seite einmal danach und setzt dann ein Cookie, das 7 Tage gilt; ein neues Passwort macht es ungültig. Nach 10 falschen Versuchen von einer Adresse innerhalb von 15 Minuten werden weitere abgelehnt. Titel, Farbe und Logo sind ohne Passwort sichtbar. Solche Seiten haben kein Badge und werden nie von Suchmaschinen aufgenommen.

**Farbe und Logo:** Die Farbe gilt für den Kopf der Seite. Das Logo kann eine PNG-, JPEG- oder WebP-Datei mit höchstens 512 KB und 2000 × 2000 Pixeln sein; SVG ist nicht möglich, weil es Skripte enthalten kann. Angaben in der Datei, zum Beispiel der Aufnahmeort eines Fotos, werden nicht entfernt.

## System

„Einstellungen“, „System“ zeigt die Versionen von Anwendung, PHP und Bibliotheken, die Größe der Datenbank und die letzten Zeilen des Protokolls aus `storage/logs/`. „Hosting prüfen“ wiederholt die wichtigsten Prüfungen des Installers, zum Beispiel nach einem Umzug oder einer Änderung am Webroot. Dafür werden Ihre Website und `https://example.com` aufgerufen.

Das Protokoll kann Pfade und Adressen Ihrer Installation enthalten. Sehen Sie es durch, bevor Sie es weitergeben. Protokolle werden nach drei Monaten gelöscht.

## Hinter einem Proxy

Steht ein Reverse-Proxy oder ein CDN vor Ihrer Website, haben möglicherweise alle Besucher scheinbar dieselbe Adresse und teilen sich dann ein Limit. Tragen Sie in diesem Fall die Adressen des Proxys in `config/config.php` ein, zum Beispiel:

```php
'trusted_proxies' => ['192.0.2.10', '10.0.0.0/8'],
```

Tragen Sie nur Proxys ein, die Sie oder Ihr Hoster betreiben. Wer sich von einer eingetragenen Adresse aus verbindet, kann eine beliebige Besucheradresse angeben und so die Begrenzung umgehen.

## Passwort vergessen

Wählen Sie auf der Anmeldeseite „Passwort vergessen?“.

**Per E-Mail:** Sind die Mail-Einstellungen eingetragen, geben Sie die E-Mail-Adresse Ihres Kontos ein. Der Cronjob sendet dann einen Link. Er gilt 60 Minuten und nur einmal, und er wird ungültig, sobald das Passwort geändert wird. Ob es ein Konto mit der Adresse gibt, verrät die Seite nicht. Je E-Mail-Adresse sind 3 Anfragen in 15 Minuten möglich, von einem Netz aus 5.

**Ohne E-Mail:** Dieser Weg funktioniert immer und setzt ein neues Passwort für den Administrator. Eine Zwei-Faktor-Anmeldung wird dabei ausgeschaltet. Der Weg erscheint von selbst, wenn die Mail-Einstellungen fehlen oder ein Datenbank-Update aussteht.

1. Öffnen Sie die Adresse `/recover`, oder `index.php?r=/recover`, wenn die Adressen Ihrer Installation `index.php` enthalten.
2. Legen Sie eine Datei mit dem dort angezeigten Namen an oder laden Sie sie herunter, und laden Sie sie nach `storage/` hoch.
3. Kehren Sie innerhalb einer Stunde in denselben Browser zurück, klicken Sie auf „Weiter“ und legen Sie das neue Passwort fest.

## Aktualisieren

1. Sichern Sie die Datenbank und `config/config.php`, siehe [Datensicherung](#datensicherung).
2. Lesen Sie in [CHANGELOG.md](../CHANGELOG.md) (auf Englisch), ob die neue Version etwas Besonderes verlangt.
3. Entpacken Sie die neue ZIP-Datei und laden Sie ihre Dateien über die alten hoch. **Löschen Sie den alten Ordner nicht vorher**, und wählen Sie im FTP-Programm „Überschreiben“ oder „Zusammenführen“, nicht „Ordner ersetzen“: `config/config.php` und die Dateien in `storage/` müssen erhalten bleiben. Sie sind nicht in der ZIP-Datei.
4. Melden Sie sich an. Muss die Datenbank aktualisiert werden, erscheint die Seite „Datenbank aktualisieren“ von selbst; klicken Sie auf „Jetzt aktualisieren“. Bis dahin sind alle anderen Seiten gesperrt, und es wird nichts geprüft.
5. „Einstellungen“, „System“ zeigt die neue Version.

Während des Hochladens und bis zu einige Minuten danach kann die Website Fehler zeigen, weil viele Hoster PHP-Dateien eine Zeit lang im Speicher behalten. Bleiben die Fehler bestehen, fehlt eine Datei: Laden Sie alles noch einmal hoch. Dateien, die eine neue Version nicht mehr braucht, können liegen bleiben, sie schaden nicht.

Mit Zugriff auf die Befehlszeile können Sie statt Schritt 4 `php bin/migrate.php` ausführen.

**Zurück zur alten Version:** Eine ältere Version kann mit einer neueren Datenbank nicht arbeiten. Stellen Sie Dateien, Datenbank und `config/config.php` gemeinsam aus Ihrer Sicherung wieder her.

## Konfiguration

Der Installer schreibt `config/config.php`. Um eine Einstellung zu ändern, bearbeiten Sie diese Datei. Sie enthält nur Werte, die vom Standard abweichen, sowie geheime Schlüssel; `config/config.sample.php` erklärt die Einstellungen, die Sie ergänzen können. Ändern oder entfernen Sie den Namen der Datenbankdatei und die geheimen Schlüssel nicht.

## Datensicherung

Schalten Sie vorher den Cronjob aus und verwenden Sie die Anwendung während des Kopierens nicht, sonst kann die Kopie der Datenbank unbrauchbar sein. Schalten Sie den Cronjob danach wieder ein, bei einer Aktualisierung erst, wenn sie abgeschlossen ist.

Sichern Sie Folgendes:

- die Datenbankdatei in `storage/` (`plain-uptime-….sqlite`). Gibt es gleichnamige Dateien mit der Endung `-wal` oder `-shm`, kopieren Sie diese mit.
- den Ordner `storage/logos/`, falls Sie Logos auf Statusseiten verwenden.
- `config/config.php`. Die Datei enthält geheime Schlüssel; bewahren Sie die Kopie daher sicher auf.

In `storage/` liegen außerdem die Sitzungsdateien (`storage/sessions`) und zwischengespeicherte Statusseiten (`storage/cache`). Sie müssen nicht gesichert werden.

## Neu installieren

**Alle Daten gehen verloren.** Löschen Sie `config/config.php` und die Datenbankdatei in `storage/` (einschließlich der Dateien mit `-wal` und `-shm`, falls vorhanden). Rufen Sie dann die Seite auf und führen Sie den Installer erneut aus, und zwar sofort, wie in Schritt 3.

## Ohne mod_rewrite

Bietet Ihr Server kein `mod_rewrite`, rufen Sie `public/index.php` direkt auf (beziehungsweise `index.php`, wenn das Webroot `public/` ist). Seiten werden dann in der Form `index.php?r=/pfad` adressiert.
