<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Config;
use App\Core\LogFiles;
use App\Core\View;
use App\Install\SystemCheck;
use App\Repos\DatabaseRepo;

/** Shows what the application runs on, for the operator and for questions to the support. */
final readonly class InfoController
{
    private const int LOG_LINES = 100;

    /** @param string $databaseFile full path */
    public function __construct(
        private View $view,
        private DatabaseRepo $database,
        private string $databaseFile,
        private LogFiles $logs,
        private SystemCheck $checks,
        private string $serverSoftware,
    ) {}

    /** @param array<string, string> $params */
    public function show(array $params): string
    {
        // Only on request, because the check calls other servers and may take some seconds.
        $isChecking = ($_GET['check'] ?? null) === '1';

        return $this->view->render('info', [
            'versions' => array_filter([
                Config::get('name') => Config::get('version'),
                'PHP' => PHP_VERSION,
                'SQLite' => $this->database->version(),
                'curl' => curl_version()['version'],
                'OpenSSL' => OPENSSL_VERSION_TEXT,
                t('info.server') => $this->serverSoftware,
            ]),
            'databaseBytes' => $this->databaseBytes(),
            'monitorCount' => $this->database->monitorCount(),
            'resultCount' => $this->database->resultCount(),
            'checks' => $isChecking ? $this->checks->afterInstallation() : null,
            'log' => $this->logs->latest(self::LOG_LINES),
        ]);
    }

    /** With the files that SQLite keeps next to the database. */
    private function databaseBytes(): int
    {
        clearstatcache();
        $files = array_filter(
            array_map(fn (string $suffix): string => $this->databaseFile . $suffix, ['', '-wal', '-shm', '-journal']),
            is_file(...),
        );

        // Another process may remove one of them at any moment.
        return array_sum(array_map(static fn (string $file): int => (int) @filesize($file), $files));
    }
}
