<?php

declare(strict_types=1);

return [
    'meta' => [
        'lang' => 'de',
    ],
    'layout' => [
        'skip_to_content' => 'Zum Inhalt springen',
        'account' => 'Konto',
        'log_out' => 'Abmelden',
    ],
    'form' => [
        'current_password' => 'Aktuelles Passwort',
        'password' => 'Neues Passwort',
        'password_hint' => 'Mindestens 12 Zeichen',
        'password_repeat' => 'Neues Passwort wiederholen',
        'error' => [
            'required' => 'Bitte füllen Sie dieses Feld aus.',
            'password_short' => 'Das Passwort braucht mindestens 12 Zeichen.',
            'password_long' => 'Das Passwort ist zu lang. Möglich sind 72 Byte, Umlaute und Sonderzeichen zählen mehrfach.',
            'password_characters' => 'Das Passwort enthält Zeichen, die nicht verarbeitet werden können.',
            'password_repeat' => 'Die beiden Passwörter stimmen nicht überein.',
            'language' => 'Bitte wählen Sie eine Sprache.',
            'timezone' => 'Bitte wählen Sie eine Zeitzone.',
        ],
    ],
    'login' => [
        'title' => 'Anmelden',
        'username' => 'Benutzername',
        'password' => 'Passwort',
        'submit' => 'Anmelden',
        'failed' => 'Benutzername oder Passwort ist falsch.',
        'locked' => 'Zu viele Fehlversuche. Der nächste Versuch ist in :minutes Min. möglich.',
        'captcha' => 'Oder warten Sie auf die folgende Prüfung und geben Sie Ihr Passwort dann erneut ein. Ihr Browser löst die Aufgabe selbst, das dauert einige Sekunden.',
    ],
    'format' => [
        'date_time' => 'd.m.Y, H:i',
    ],
    'profile' => [
        'title' => 'Profil',
        'email' => 'E-Mail',
        'local_time' => 'Ortszeit',
        'settings_title' => 'Sprache und Zeitzone',
        'language' => 'Sprache der Oberfläche',
        'timezone' => 'Zeitzone',
        'save' => 'Speichern',
        'password_title' => 'Passwort ändern',
        'password_text' => 'Alle anderen Browser werden dabei abgemeldet.',
        'change_password' => 'Passwort ändern',
        'saved' => [
            'settings' => 'Sprache und Zeitzone sind gespeichert.',
            'password' => 'Das Passwort ist geändert. Alle anderen Browser sind abgemeldet.',
        ],
        'error' => [
            'current_password' => 'Das ist nicht Ihr aktuelles Passwort.',
            'locked' => 'Zu viele Fehlversuche. Bitte versuchen Sie es in 15 Minuten noch einmal.',
        ],
    ],
    'update' => [
        'title' => 'Datenbank aktualisieren',
        'text' => 'Die hochgeladenen Dateien sind neuer als die Datenbank. Bis sie aktualisiert ist, sind alle anderen Seiten gesperrt.',
        'pending_title' => 'Offene Schritte',
        'backup' => 'Sichern Sie vorher die Datenbankdatei in storage/ und die Datei config/config.php, zum Beispiel per FTP.',
        'submit' => 'Jetzt aktualisieren',
        'failed' => 'Die Aktualisierung ist fehlgeschlagen. Der fehlerhafte Schritt wurde vollständig zurückgenommen. Den Grund finden Sie in der Protokolldatei in storage/logs/.',
        'done_title' => 'Datenbank ist aktuell',
        'done_text' => 'Es gibt nichts zu tun.',
        'busy' => [
            'title' => 'Aktualisierung läuft bereits',
            'text' => 'Eine andere Anfrage aktualisiert die Datenbank gerade. Warten Sie einen Moment und öffnen Sie dann die Startseite.',
        ],
    ],
    'home' => [
        'title' => 'Es läuft',
        'intro' => 'Das Grundgerüst von :name ist installiert. Überwacht wird noch nichts, das folgt in einer späteren Version.',
        'state_label' => 'Zustand',
        'state_up' => 'Erreichbar',
        'version_label' => 'Version',
    ],
    'install' => [
        'title' => 'Einrichtung',
        'intro' => ':name legt eine Datenbank und Ihr Administratorkonto an.',
        'language_switch' => 'Sprache dieser Seite',
        'blocked' => 'Die Einrichtung ist noch nicht möglich. Beheben Sie zuerst die unten markierten Fehler.',
        'failed' => 'Die Einrichtung ist fehlgeschlagen, es wurde nichts angelegt. Den Grund finden Sie in der Protokolldatei in storage/logs/.',
        'invalid' => 'Bitte prüfen Sie die markierten Felder. Das Passwort muss neu eingegeben werden.',
        'checks_title' => 'Ihr Hosting',
        'check_again' => 'Erneut prüfen',
        'form_title' => 'Administratorkonto',
        'submit' => 'Installieren',
        'status' => [
            'ok' => 'In Ordnung',
            'warning' => 'Hinweis',
            'error' => 'Fehler',
        ],
        'field' => [
            'username' => 'Benutzername',
            'username_hint' => '3 bis 64 Zeichen: Buchstaben ohne Umlaute, Ziffern und . _ @ -',
            'email' => 'E-Mail-Adresse',
            'password' => 'Passwort',
            'password_hint' => 'Mindestens 12 Zeichen',
            'password_repeat' => 'Passwort wiederholen',
            'language' => 'Sprache der Oberfläche',
        ],
        'language' => [
            'de' => 'Deutsch',
            'en' => 'English',
        ],
        'error' => [
            'username' => 'Dieser Benutzername ist zu kurz, zu lang oder enthält andere als die genannten Zeichen.',
            'email' => 'Das ist keine gültige E-Mail-Adresse.',
        ],
        'check' => [
            'php' => [
                'label' => 'PHP-Version',
                'ok' => 'PHP :version',
                'error' => 'Hier läuft PHP :version, benötigt wird 8.4 oder neuer. Wählen Sie in der Verwaltungsoberfläche Ihres Hosters eine neuere Version.',
            ],
            'extensions' => [
                'label' => 'PHP-Erweiterungen',
                'ok' => 'Alle benötigten Erweiterungen sind aktiv.',
                'error' => 'Es fehlt: :names. Aktivieren Sie die Erweiterungen in den PHP-Einstellungen Ihres Hosters oder fragen Sie den Support.',
            ],
            'config_writable' => [
                'label' => 'Verzeichnis config/',
                'ok' => 'Beschreibbar',
                'error' => 'PHP darf hier nicht schreiben. Ändern Sie die Rechte von config/ mit Ihrem FTP-Programm oder in der Dateiverwaltung des Hosters, meist auf 755 oder 775.',
            ],
            'storage_writable' => [
                'label' => 'Verzeichnis storage/',
                'ok' => 'Beschreibbar',
                'error' => 'PHP darf hier nicht schreiben. Ändern Sie die Rechte von storage/ mit Ihrem FTP-Programm oder in der Dateiverwaltung des Hosters, meist auf 755 oder 775.',
            ],
            'storage_protected' => [
                'label' => 'Schutz der Daten',
                'ok' => 'storage/ ist aus dem Internet nicht abrufbar.',
                'warning' => 'Ob storage/ aus dem Internet abrufbar ist, konnte nicht geprüft werden. Prüfen Sie es von Hand, bevor Sie fortfahren; die Installationsanleitung beschreibt, wie.',
                'error' => 'Dateien in storage/ sind aus dem Internet abrufbar, also auch die Datenbank. Legen Sie das Webroot der Domain auf das Verzeichnis public/. Geht das nicht, laden Sie alle Dateien namens .htaccess hoch und fragen Sie Ihren Hoster, ob er sie auswertet.',
            ],
            'outgoing' => [
                'label' => 'Ausgehende Verbindungen',
                'ok' => ':address wurde zum Test aufgerufen und hat geantwortet.',
                'warning' => ':address wurde zum Test aufgerufen und hat nicht geantwortet. Ohne ausgehende Verbindungen ist keine Überwachung möglich. Fragen Sie Ihren Hoster, ob er sie für PHP sperrt.',
            ],
            'pretty_urls' => [
                'label' => 'Kurze Adressen',
                'ok' => 'Adressen ohne index.php funktionieren und werden verwendet.',
                'fallback' => 'Adressen enthalten index.php, weil der Server keine kurzen unterstützt. Das ist kein Nachteil.',
            ],
        ],
        'done' => [
            'title' => 'Installation abgeschlossen',
            'text' => ':name ist eingerichtet, der Installer ist ab jetzt gesperrt.',
            'cron_title' => 'Cronjob für später',
            'cron_not_yet' => 'Bitte noch nicht eintragen: Die Skripte für die Überwachung folgen erst in einer späteren Version.',
            'cron_intro' => 'Die Überwachung braucht dann einen dieser beiden Wege, jede Minute ausgeführt.',
            'cron_command' => 'Als Befehl',
            'cron_command_hint' => 'Der Pfad zu PHP ist je nach Hoster verschieden, zum Beispiel /usr/bin/php8.4. Ihr Hoster nennt ihn in seiner Hilfe zu Cronjobs.',
            'cron_url' => 'Als Webadresse, falls Ihr Hoster keine Befehle erlaubt',
            'cron_url_hint' => 'Die Adresse enthält ein geheimes Token, geben Sie sie nicht weiter. Es steht auch als cron_token in config/config.php.',
            'continue' => 'Zur Startseite',
        ],
        'locked' => [
            'title' => 'Bereits installiert',
            'text' => 'Der Installer ist gesperrt, weil config/config.php vorhanden ist. Wie eine Neuinstallation abläuft, steht in der Installationsanleitung.',
        ],
        'busy' => [
            'title' => 'Installation läuft bereits',
            'text' => 'Eine andere Anfrage richtet die Anwendung gerade ein. Warten Sie einen Moment und öffnen Sie dann die Startseite.',
        ],
    ],
    'error' => [
        'code_label' => 'Fehler',
        'back_home' => 'Zur Startseite',
        '403' => [
            'title' => 'Anfrage abgelehnt',
            'text' => 'Das Formular ist abgelaufen oder Ihr Browser blockiert Cookies. Gehen Sie zurück, laden Sie die Seite neu und senden Sie das Formular noch einmal.',
        ],
        '404' => [
            'title' => 'Seite nicht gefunden',
            'text' => 'Unter dieser Adresse gibt es keine Seite. Vielleicht enthält sie einen Tippfehler.',
        ],
        '405' => [
            'title' => 'Aufruf nicht erlaubt',
            'text' => 'Diese Adresse kann auf diese Weise nicht aufgerufen werden.',
        ],
    ],
];
