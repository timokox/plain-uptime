<?php

declare(strict_types=1);

// Answers a call to the address of a heartbeat. Loaded by app/web.php before anything that needs a login, a
// session or a CSRF token: the callers are scripts. The token in the address is the only secret.

use App\Checks\Heartbeats;
use App\Checks\MonitorLifecycle;
use App\Core\Config;
use App\Core\Db;
use App\Core\HttpException;
use App\Core\Lock;
use App\Core\Migrator;
use App\Maintenance\Maintenance;
use App\Notify\Notifier;
use App\Repos\IncidentRepo;
use App\Repos\MaintenanceRepo;
use App\Repos\MonitorRepo;
use App\Repos\OutboxRepo;

/** @throws HttpException 404 for an unknown token, 405 for other methods, 503 when the caller should try again */
return static function (#[SensitiveParameter] string $token, string $method, int $now): void {
    if (!in_array($method, ['GET', 'HEAD', 'POST'], true)) {
        throw new HttpException(405, ['Allow' => 'GET, HEAD, POST']);
    }
    if (!Config::get('installed')) {
        throw new HttpException(404);
    }

    $retry = ['Retry-After' => '60'];
    $storage = Config::get('root') . '/storage';
    try {
        $db = Db::openExisting($storage . '/' . Config::get('database'));
        $migrator = new Migrator($db, Config::get('root') . '/migrations', new Lock($storage . '/locks', 'migrate'));
        if ($migrator->pending() !== []) {
            throw new HttpException(503, $retry, 'The database needs an update.');
        }

        $monitors = new MonitorRepo($db);
        $incidents = new IncidentRepo($db);
        $maintenance = new Maintenance(new MaintenanceRepo($db));
        $notifier = new Notifier($monitors, $incidents, new OutboxRepo($db), $maintenance);
        $lifecycle = new MonitorLifecycle($db, $monitors, $incidents, $maintenance, $notifier->notify(...));
        if (!(new Heartbeats($monitors, $lifecycle))->ping($token, $now)) {
            throw new HttpException(404);
        }
    } catch (PDOException $exception) {
        throw Db::isBusy($exception) ? new HttpException(503, $retry, 'The database is busy.') : $exception;
    }
};
