<?php

declare(strict_types=1);

// Runs the cron job once. Loaded by bin/cron.php and public/cron.php after their own checks.

use App\Checks\AddressGuard;
use App\Checks\CredentialStore;
use App\Checks\CronJob;
use App\Checks\Heartbeats;
use App\Checks\HostCache;
use App\Checks\MonitorLifecycle;
use App\Checks\MonitorTypes;
use App\Checks\Runner;
use App\Checks\RunSummary;
use App\Core\Config;
use App\Core\Crypto;
use App\Core\Db;
use App\Core\HttpException;
use App\Core\Lock;
use App\Core\LogFiles;
use App\Core\Migrator;
use App\Core\PasswordReset;
use App\Core\Signer;
use App\Maintenance\Maintenance;
use App\Notify\ChannelRegistry;
use App\Notify\ChannelSender;
use App\Notify\ChannelStore;
use App\Notify\Dispatcher;
use App\Notify\Mailer;
use App\Notify\MailStore;
use App\Notify\MessageFactory;
use App\Notify\Notifier;
use App\Notify\ResetMailer;
use App\Repos\ChannelRepo;
use App\Repos\CronRunRepo;
use App\Repos\IncidentRepo;
use App\Repos\MaintenanceRepo;
use App\Repos\MonitorRepo;
use App\Repos\OutboxRepo;
use App\Repos\PasswordResetRepo;
use App\Repos\SettingsRepo;
use App\Repos\StatsRepo;
use App\Repos\UserRepo;
use App\Stats\Statistics;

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

    $crypto = new Crypto(Config::get('app_key'));
    $guard = new AddressGuard(Config::get('allow_private_targets') === true);
    $monitors = new MonitorRepo($db);
    $incidents = new IncidentRepo($db);
    $outbox = new OutboxRepo($db);
    $maintenance = new Maintenance(new MaintenanceRepo($db));
    $notifier = new Notifier($monitors, $incidents, $outbox, $maintenance);
    $lifecycle = new MonitorLifecycle($db, $monitors, $incidents, $maintenance, $notifier->notify(...));
    $runner = new Runner(
        $monitors,
        $lifecycle,
        MonitorTypes::create($guard, new CredentialStore($crypto), Config::get('name') . '/' . Config::get('version')),
        new HostCache($guard),
        (int) Config::get('parallel_checks'),
        time(...),
        Runner::canRunParallel(),
    );

    $settings = new SettingsRepo($db);
    $channels = new ChannelRepo($db);
    $mailStore = new MailStore($settings, $crypto);
    $registry = ChannelRegistry::create(
        $mailStore,
        $guard,
        Config::get('name'),
        Config::get('version'),
    );
    $sender = new ChannelSender($registry, new ChannelStore($crypto), $channels);
    $dispatcher = new Dispatcher($outbox, $channels, new MessageFactory($settings), $sender);

    $reset = new PasswordReset(new PasswordResetRepo($db), new UserRepo($db), new Signer(Config::get('app_key')));
    $job = new CronJob(
        new Lock($storage . '/locks', 'cron'),
        new CronRunRepo($db),
        $runner,
        new Heartbeats($monitors, $lifecycle),
        $notifier,
        $dispatcher,
        new ResetMailer($reset, $mailStore, new Mailer(Config::get('name')), $settings),
        new Statistics($db, new StatsRepo($db), $settings),
        new LogFiles($storage . '/logs'),
        time(...),
    );

    return $job->run($source, $budgetSeconds);
};
