# Fehlersuche

([English](troubleshooting.md))

Die Ursache eines Fehlers steht meist im Protokoll: `storage/logs/app-<Jahr>-<Monat>.log`, per FTP oder unter „Einstellungen“, „System“. Steht dort nichts, sehen Sie im Fehlerprotokoll in der Verwaltungsoberfläche Ihres Hosters nach. „Hosting prüfen“ auf derselben Seite wiederholt die wichtigsten Prüfungen des Installers.

## Die Website öffnet sich nicht

| Das sehen Sie | Ursache und Abhilfe |
|---|---|
| „Benötigt wird PHP 8.4 oder neuer“ | Wählen Sie für diese Domain in der Verwaltungsoberfläche Ihres Hosters eine neuere PHP-Version. |
| Fehler 500 vom Webserver direkt nach dem Hochladen | Oft enthält eine `.htaccess`-Datei Anweisungen, die Ihr Hoster nicht erlaubt. Das Fehlerprotokoll nennt die Zeile. Lassen Sie das Webroot auf `public/` zeigen. Bleibt der Fehler, fragen Sie Ihren Hoster, ob `mod_rewrite` in `.htaccess` erlaubt ist. |
| „Error 500“ mit dem Hinweis auf die Protokolldatei | Das Protokoll nennt die Ursache. Nach einem Update fehlen meist Dateien: Laden Sie alle noch einmal hoch. |
| Fehler 403 auf der Startseite | Das Webroot zeigt vermutlich auf einen Ordner ohne `index.php`, zum Beispiel den über `plain-uptime`. Lassen Sie es auf `public/` zeigen, oder öffnen Sie die Adresse mit dem Ordner `plain-uptime`. Bleibt der Fehler, sehen Sie im Fehlerprotokoll Ihres Hosters nach. |
| Eine Dateiliste oder der Quelltext einer PHP-Datei | PHP ist für diese Domain nicht aktiv, oder das Webroot ist falsch. Nehmen Sie die Website vom Netz, bis das behoben ist. |
| „Nicht gefunden“ bei `/login` oder auf allen Seiten außer der Startseite | Das Umschreiben von Adressen funktioniert nicht mehr, zum Beispiel nach einem Umzug. Setzen Sie in `config/config.php` `'pretty_urls' => false`. |
| Die Seite erscheint ohne Gestaltung | Der Ordner `public/assets/` ist unvollständig. Laden Sie ihn noch einmal hoch. |

## Der Installer verweigert die Installation

| Meldung | Abhilfe |
|---|---|
| `config/` oder `storage/` nicht beschreibbar | Setzen Sie die Rechte beider Ordner mit Ihrem FTP-Programm auf 755. Reicht das nicht, versuchen Sie 775. |
| `storage/` ist aus dem Internet erreichbar | Die `.htaccess`-Dateien wurden nicht hochgeladen oder werden nicht angewendet. Lassen Sie das Webroot auf `public/` zeigen. |
| „Bereits installiert“, aber Sie haben kein Konto | Jemand war schneller. Löschen Sie `config/config.php` und die Datenbank in `storage/`, und führen Sie den Installer sofort noch einmal aus. |

## Der Cronjob läuft nicht

Öffnen Sie die Webadresse aus „Einstellungen“, „Cronjob“ im Browser. Die Antwort zeigt, woran es liegt:

| Antwort | Bedeutung |
|---|---|
| `OK 3/3` | Die Anwendung funktioniert, drei von drei fälligen Monitoren wurden geprüft. Das Problem liegt in der Einrichtung beim Hoster. |
| `Busy` | Ein anderer Lauf ist noch nicht fertig. Das ist harmlos, solange es nicht so bleibt. |
| `Forbidden` | Das Token ist falsch oder wurde beim Kopieren abgeschnitten. |
| `The database needs an update…` | Melden Sie sich an und aktualisieren Sie die Datenbank. |

Verwenden Sie den Befehl, lassen Sie sich seine Ausgabe vom Hoster per E-Mail senden oder sehen Sie sie in der Verwaltungsoberfläche an:

| Ausgabe | Abhilfe |
|---|---|
| `Could not open input file` | Der Pfad ist falsch. Kopieren Sie ihn aus „Einstellungen“, „Cronjob“. Bei manchen Hostern gilt für Cronjobs ein anderer Pfad als für die Website. |
| `PHP 8.4 or newer is required, this is PHP …` | Die Befehlszeile verwendet eine andere Version als die Website. Geben Sie den vollständigen Pfad zu PHP 8.4 an, siehe [Cronjob einrichten](cron.de.md#hoster). |
| `The cron job has to run as the same user as the website…` | Richten Sie den Cronjob für den Benutzer ein, dem die Dateien in `storage/` gehören, nicht für root. |
| Gar nichts | Das ist richtig: Ein erfolgreicher Lauf gibt nichts aus. |

## Monitore melden falsche Ausfälle

- **Alle Monitore schlagen gleichzeitig fehl:** Vermutlich sperrt Ihr Hoster ausgehende Verbindungen. „Einstellungen“, „System“, „Hosting prüfen“ zeigt es.
- **Eine Website schlägt mit Status 403, 429 oder 503 fehl, öffnet sich aber im Browser:** Sie hat einen Schutz gegen automatische Zugriffe. Erlauben Sie dort die Adresse Ihres Servers, oder prüfen Sie eine Seite ohne diesen Schutz.
- **„Port“ schlägt immer fehl:** Viele Hoster erlauben ausgehende Verbindungen nur zu den Ports 80 und 443.
- **Interne Adresse gesperrt:** Siehe [Interne Adressen prüfen](installation.de.md#interne-adressen-prüfen).
- **Zeitlimit überschritten:** Erhöhen Sie das Zeitlimit in den erweiterten Einstellungen des Monitors, möglich sind bis zu 20 Sekunden.
- **Zugangsdaten lassen sich nicht entschlüsseln:** `app_key` in `config/config.php` hat sich geändert. Stellen Sie den alten Wert aus Ihrer Sicherung wieder her oder geben Sie die Zugangsdaten neu ein.

## Keine Benachrichtigungen

1. Wählen Sie den Kanal unter „Einstellungen“, „Benachrichtigungen“ und klicken Sie auf „Testnachricht senden“. Der Fehler erscheint sofort.
2. Öffnen Sie den Monitor: Unter „Wer wird benachrichtigt“ muss der Kanal stehen.
3. Nicht zugestellte Nachrichten stehen mit ihrem Fehler unter „Einstellungen“, „Cronjob“. Läuft der Cronjob nicht, wird auch nichts gesendet.
4. Landen E-Mails im Spam, tragen Sie unter „Mail-Einstellungen“ einen SMTP-Server ein, mit einer Absenderadresse, die dazu passt.

Führen Links in Nachrichten nach einem Umzug zur falschen Adresse? Ändern Sie unter „Mail-Einstellungen“ die Adresse dieser Installation.

## Anmeldung

- **Passwort vergessen, oder Telefon und Wiederherstellungscodes fehlen:** Siehe [Passwort vergessen](installation.de.md#passwort-vergessen).
- **Der Code der Zwei-Faktor-Anmeldung ist immer falsch:** Die Uhr des Telefons oder des Servers geht falsch. Stellen Sie das Telefon auf automatische Uhrzeit.
- **Ein Formular wird abgelehnt, weil es abgelaufen ist:** Gehen Sie zurück, laden Sie die Seite neu und senden Sie es noch einmal. Cookies müssen erlaubt sein.

## Die Datenbank ist gesperrt

Steht „database is locked“ ab und zu im Protokoll, ist das harmlos. Erscheint es ständig, liegt `storage/` vermutlich auf einem Netzlaufwerk, auf dem SQLite nicht zuverlässig arbeitet. Fragen Sie Ihren Hoster nach lokalem Speicherplatz.

## Ein Problem melden

Nennen Sie bitte die Version von Plain Uptime und von PHP („Einstellungen“, „System“), Ihren Hoster und die Schritte, die zum Problem führen. Sehen Sie Protokolleinträge durch, bevor Sie sie weitergeben, und entfernen Sie Adressen, Tokens und Namen. Sicherheitsprobleme melden Sie bitte vertraulich, siehe [SECURITY.md](../SECURITY.md).
