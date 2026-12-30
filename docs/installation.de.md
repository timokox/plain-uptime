# Installation

Plain Uptime befindet sich in einem frühen Entwicklungsstadium. Diese Schritte installieren nur das Grundgerüst der Anwendung; überwacht wird noch nichts. Ein Installer im Browser und die Einrichtung eines Cronjobs folgen später.

## Voraussetzungen

- Webhosting mit PHP 8.4 oder neuer
- PHP-Erweiterungen `pdo_sqlite`, `curl`, `openssl`, `mbstring`
- Apache 2.4 (für nginx siehe [nginx.md](nginx.md), auf Englisch)

## 1. Hochladen

Laden Sie das Projekt per FTP hoch. Achten Sie darauf, dass auch die versteckten Dateien mit dem Namen `.htaccess` übertragen werden; manche FTP-Programme zeigen sie nicht an. PHP muss in `storage/` schreiben dürfen.

## 2. Webroot festlegen

**Empfohlen:** Lassen Sie Ihre Domain oder Subdomain auf das Verzeichnis `public/` zeigen. Alles andere ist dann über das Web nicht erreichbar.

**Alternative:** Wenn Sie das Webroot nicht ändern können, legen Sie den gesamten Projektordner hinein. Die `.htaccess`-Dateien leiten Anfragen dann nach `public/` um und sperren die übrigen Verzeichnisse. Dafür ist Apache 2.4 mit aktivierten `.htaccess`-Dateien nötig.

## 3. Konfigurieren (optional)

Ohne Konfigurationsdatei gelten die Standardwerte. Um sie zu ändern, kopieren Sie `config/config.sample.php` nach `config/config.php` und bearbeiten die Kopie.

## 4. Schutz prüfen

Rufen Sie diese beiden Adressen im Browser auf, relativ zur Adresse Ihrer Installation:

- `/config/config.php`
- `/app/bootstrap.php`

| Webroot | Erwartete Antwort |
|---|---|
| Gesamter Projektordner | 403 (Zugriff verweigert) |
| `public/` | 403 oder 404 (nicht gefunden) |

Jede andere Antwort, auch eine leere Seite mit Status 200, bedeutet, dass die Dateien nicht geschützt sind. Verwenden Sie die Installation erst, wenn das behoben ist, etwa indem Sie das Webroot auf `public/` legen.

## Ohne mod_rewrite

Bietet Ihr Server kein `mod_rewrite`, rufen Sie `public/index.php` direkt auf (beziehungsweise `index.php`, wenn das Webroot `public/` ist). Seiten werden dann in der Form `index.php?r=/pfad` adressiert. Das ist die Standardform der Links; lassen Sie `pretty_urls` ausgeschaltet.
