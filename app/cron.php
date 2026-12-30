<?php

declare(strict_types=1);

// Runs the cron job once. Loaded by bin/cron.php and public/cron.php after their own checks.

use App\Checks\AddressGuard;
use App\Checks\CredentialStore;
use App\Checks\CronJob;
use App\Checks\HostCache;
use App\Checks\HttpCheckFactory;
use App\Checks\MonitorLifecycle;
use App\Checks\Runner;
use App\Checks\RunSummary;
use App\Core\Config;
use App\Core\Crypto;
use App\Core\Db;
use App\Core\HttpException;
use App\Core\Lock;
use App\Core\Migrator;
use App\Repos\CronRunRepo;
use App\Repos\IncidentRepo;
use App\Repos\MonitorRepo;

/**
 * @param string $source see CronRunRepo
 * @return RunSummary|null null when another run is still busy
 * @throws HttpException 503 while the database needs an update
 */
return static function (string $source, int $budgetSeconds): ?RunSummary {
    $storage = Config::get('root') . '/storage';
    $db = Db::openExisting($storage . '/' . Config::get('database'));

    // New files may already expect new tables.
    $migrator = new Migrator($db, Config::get('root') . '/migrations', new Lock($storage . '/locks', 'migrate'));
    if ($migrator->pending() !== []) {
        throw new HttpException(503, message: 'The database needs an update. Log in to the website to run it.');
    }

    $monitors = new MonitorRepo($db);
    $runner = new Runner(
        $monitors,
        new MonitorLifecycle($db, $monitors, new IncidentRepo($db)),
        new HttpCheckFactory(
            new CredentialStore(new Crypto(Config::get('app_key'))),
            Config::get('name') . '/' . Config::get('version'),
        ),
        new HostCache(new AddressGuard(Config::get('allow_private_targets') === true)),
        (int) Config::get('parallel_checks'),
        time(...),
    );

    return (new CronJob(new Lock($storage . '/locks', 'cron'), new CronRunRepo($db), $runner, time(...)))
        ->run($source, $budgetSeconds);
};
