<?php

declare(strict_types=1);

// Older versions cannot even read the other files. So that this message appears instead of an
// empty page, this file only uses syntax that PHP 7 understands.
if (PHP_VERSION_ID < 80400) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    exit('PHP 8.4 or newer is required, this website runs PHP ' . PHP_VERSION . '. '
        . "Please choose a newer version in the control panel of your host.\n\n"
        . 'Benötigt wird PHP 8.4 oder neuer, diese Website läuft mit PHP ' . PHP_VERSION . '. '
        . "Bitte wählen Sie in der Verwaltungsoberfläche Ihres Hosters eine neuere Version.\n");
}

require dirname(__DIR__) . '/app/bootstrap.php';

require dirname(__DIR__) . '/app/web.php';
