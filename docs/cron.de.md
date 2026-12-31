# Cronjob einrichten

([English](cron.md))

Der Cronjob startet die Prüfungen. Ohne ihn wird nichts überwacht. Er sollte **jede Minute** laufen; alle 5 Minuten reichen auch, wenn kein Monitor häufiger geprüft werden soll.

Es gibt zwei Wege. Beide stehen in Plain Uptime fertig zum Kopieren unter „Einstellungen“, „Cronjob“:

| Weg | Wann |
|---|---|
| **Befehl**, zum Beispiel `php /pfad/zu/plain-uptime/bin/cron.php` | Ihr Hoster lässt Sie Befehle eintragen. Das ist der bessere Weg: Er hat mehr Zeit und hängt nicht vom Webserver ab. |
| **Webadresse**, zum Beispiel `https://uptime.example.org/cron.php?token=…` | Ihr Hoster ruft nur Adressen auf, oder ein externer Dienst übernimmt das. |

Die Seite zeigt die Zeile mit `* * * * *` am Anfang. Das bedeutet „jede Minute“ und gilt nur für Hoster, bei denen Sie die Crontab als Text bearbeiten. Gibt es eigene Felder für die Zeit, tragen Sie nur den Teil dahinter ein und wählen „jede Minute“ oder in jedem Feld `*`.

## Hoster

Stand Dezember 2026, nach den Hilfeseiten der Hoster. Menüs und Tarife ändern sich, fragen Sie im Zweifel Ihren Hoster.

| Hoster | Weg | Hinweise |
|---|---|---|
| ALL-INKL | Webadresse | Im KAS unter „Tools“, „Cronjobs“. Es lassen sich nur Adressen aufrufen. Nicht jeder Tarif enthält Cronjobs. |
| Hetzner (Webhosting) | Befehl | Unter „Cronjobs“. Wählen Sie als Interpreter die in konsoleH eingestellte PHP-Version (`/usr/bin/php`) und geben Sie den vollständigen Pfad zu `bin/cron.php` an. Jede Minute ist möglich, der Cronjob muss dann aber exklusiv laufen. |
| IONOS | Externer Dienst | Cronjobs im IONOS-Konto laufen höchstens einmal am Tag, das reicht nicht. Mit SSH-Zugang können Sie stattdessen den Befehl in die Crontab eintragen, mit `/usr/bin/php8.4`; `/usr/bin/php` allein ist eine sehr alte Version. IONOS empfiehlt dort Abstände von mindestens 5 Minuten. |
| netcup (Webhosting) | Befehl | Öffnen Sie im Customer Control Panel das Webhosting und wählen Sie die geplanten Aufgaben („Planned Task“), das führt zu Plesk. Weiter wie bei Plesk. |
| STRATO | Externer Dienst | Cronjobs gibt es nur in einigen älteren Tarifen. Sie laufen höchstens einmal am Tag und können sich um Stunden verspäten. |
| Hoster mit Plesk | Beide | „Geplante Aufgaben“. „PHP-Skript ausführen“ mit dem Pfad zu `bin/cron.php` und PHP 8.4 oder neuer, oder „URL abrufen“ mit der Webadresse. |
| Hoster mit cPanel | Befehl | „Cron-Jobs“. Der Befehl `php` ist oft eine ältere Version als die der Website. Verwenden Sie zum Beispiel `/usr/bin/ea-php84`, gefolgt vom Pfad. |

## Ohne Cronjob beim Hoster

Ein externer Dienst kann die Webadresse aufrufen. Es genügt jeder Dienst, der eine Adresse jede Minute aufruft, oder ein Cronjob auf einem anderen Rechner, der immer läuft:

```
* * * * * curl -fsS -m 60 "https://uptime.example.org/cron.php?token=…" >/dev/null
```

Ein kostenloser Dienst ist [cron-job.org](https://cron-job.org/). Legen Sie dort einen Job mit der Webadresse und dem Intervall „jede Minute“ an. Der Dienst wartet 30 Sekunden auf eine Antwort, ein Lauf über die Webadresse endet nach etwa 25 Sekunden. Nach mehr als 25 Fehlschlägen in Folge schaltet er den Job ab. Sehen Sie also dort nach, wenn die Überwachung stehen geblieben ist.

Der Dienst erfährt das geheime Token. Wer es kennt, kann Prüfungen starten, aber nichts lesen oder ändern. Um es zu ersetzen, tragen Sie in `config/config.php` bei `cron_token` einen anderen langen, zufälligen Wert ein und danach die neue Adresse beim Dienst.

## Läuft er?

„Einstellungen“, „Cronjob“ zeigt den letzten Lauf und das erkannte Intervall. Erscheint nach einigen Minuten nichts, hilft die [Fehlersuche](troubleshooting.de.md#der-cronjob-läuft-nicht).
