# Installation

Plain Uptime befindet sich in einem frühen Entwicklungsstadium. Mit diesen Schritten laden Sie die Anwendung hoch und richten Datenbank und Administratorkonto ein. Eine Anmeldung und eine Überwachung gibt es noch nicht.

## Voraussetzungen

- Webhosting mit PHP 8.4 oder neuer
- PHP-Erweiterungen `pdo_sqlite`, `curl`, `openssl`, `mbstring`
- Apache 2.4 (für nginx siehe [nginx.md](nginx.md), auf Englisch)

## 1. Hochladen

Laden Sie das Projekt per FTP hoch. Achten Sie darauf, dass auch die versteckten Dateien mit dem Namen `.htaccess` übertragen werden; manche FTP-Programme zeigen sie nicht an. PHP muss in `config/` und `storage/` schreiben dürfen.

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

Um ausgehendes HTTPS zu prüfen, sendet der Installer eine Anfrage an `https://example.com`. Außerdem ruft er seine eigene Adresse auf, um den Schutz von `storage/` zu prüfen und festzustellen, ob Adressen ohne `index.php` funktionieren; Letzteres wird automatisch eingestellt.

**`storage/` von Hand prüfen:** Laden Sie eine Textdatei namens `test.txt` nach `storage/` hoch und rufen Sie `/storage/test.txt` auf, relativ zur Adresse Ihrer Installation. Endet diese Adresse auf `/public`, probieren Sie es zusätzlich ohne `/public`. Sie müssen 403 (Zugriff verweigert) oder 404 (nicht gefunden) erhalten, niemals den Inhalt der Datei. Löschen Sie die Datei danach.

### Ergebnisseite

Nach erfolgreicher Installation zeigt die Seite zwei Wege, die Prüfungen per Cronjob auszuführen: eine Befehlszeile und eine Webadresse mit geheimem Token. **Richten Sie noch keinen davon ein.** Die aufgerufenen Skripte folgen in einer späteren Version.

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

## Konfiguration

Der Installer schreibt `config/config.php`. Um eine Einstellung zu ändern, bearbeiten Sie diese Datei. Sie enthält nur Werte, die vom Standard abweichen, sowie geheime Schlüssel; `config/config.sample.php` erklärt die Einstellungen, die Sie ergänzen können. Ändern oder entfernen Sie den Namen der Datenbankdatei und die geheimen Schlüssel nicht.

## Datensicherung

Sichern Sie beides:

- die Datenbankdatei in `storage/` (`plain-uptime-….sqlite`). Gibt es gleichnamige Dateien mit der Endung `-wal` oder `-shm`, kopieren Sie diese mit.
- `config/config.php`. Die Datei enthält geheime Schlüssel; bewahren Sie die Kopie daher sicher auf.

## Neu installieren

**Alle Daten gehen verloren.** Löschen Sie `config/config.php` und die Datenbankdatei in `storage/` (einschließlich der Dateien mit `-wal` und `-shm`, falls vorhanden). Rufen Sie dann die Seite auf und führen Sie den Installer erneut aus, und zwar sofort, wie in Schritt 3.

## Ohne mod_rewrite

Bietet Ihr Server kein `mod_rewrite`, rufen Sie `public/index.php` direkt auf (beziehungsweise `index.php`, wenn das Webroot `public/` ist). Seiten werden dann in der Form `index.php?r=/pfad` adressiert.
