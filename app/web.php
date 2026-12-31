<?php

declare(strict_types=1);

// Answers one web request. Loaded by public/index.php after the PHP version has been checked.

use App\Checks\AddressGuard;
use App\Checks\CredentialStore;
use App\Checks\ManualCheck;
use App\Checks\MonitorExport;
use App\Checks\MonitorImport;
use App\Checks\MonitorLifecycle;
use App\Checks\MonitorTypes;
use App\Checks\TimeBudget;
use App\Controllers\AuthController;
use App\Controllers\ChannelController;
use App\Controllers\IncidentController;
use App\Controllers\InfoController;
use App\Controllers\InstallController;
use App\Controllers\MailController;
use App\Controllers\MaintenanceController;
use App\Controllers\MonitorController;
use App\Controllers\OverviewController;
use App\Controllers\ProfileController;
use App\Controllers\RecoverController;
use App\Controllers\ResetController;
use App\Controllers\StatusMessageController;
use App\Controllers\StatusPageController;
use App\Controllers\SystemController;
use App\Controllers\TemplateController;
use App\Controllers\TransferController;
use App\Controllers\TwoFactorController;
use App\Controllers\UpdateController;
use App\Core\Auth;
use App\Core\Captcha;
use App\Core\ClientIp;
use App\Core\Config;
use App\Core\Crypto;
use App\Core\Csrf;
use App\Core\Db;
use App\Core\DeviceCookie;
use App\Core\HttpException;
use App\Core\Lock;
use App\Core\LogFiles;
use App\Core\LoginThrottle;
use App\Core\Migrator;
use App\Core\PasswordCheck;
use App\Core\PasswordReset;
use App\Core\RecoveryCode;
use App\Core\Request;
use App\Core\Router;
use App\Core\Session;
use App\Core\Signer;
use App\Core\TwoFactor;
use App\Core\View;
use App\Core\Visitor;
use App\Install\HttpClient;
use App\Install\Installer;
use App\Install\InstallForm;
use App\Install\SystemCheck;
use App\Maintenance\Maintenance;
use App\Notify\ChannelRegistry;
use App\Notify\ChannelSender;
use App\Notify\ChannelStore;
use App\Notify\MailStore;
use App\Notify\MessageFactory;
use App\Notify\TestMessage;
use App\Repos\ChannelRepo;
use App\Repos\CronRunRepo;
use App\Repos\DatabaseRepo;
use App\Repos\IncidentRepo;
use App\Repos\LoginAttemptRepo;
use App\Repos\MaintenanceRepo;
use App\Repos\MonitorRepo;
use App\Repos\OutboxRepo;
use App\Repos\PasswordResetRepo;
use App\Repos\SettingsRepo;
use App\Repos\StatsRepo;
use App\Repos\StatusMessageRepo;
use App\Repos\StatusPageRepo;
use App\Repos\TwoFactorRepo;
use App\Repos\UserRepo;
use App\Stats\Statistics;
use App\Status\LogoStore;
use App\Status\PageCache;

header('Content-Type: text/html; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: strict-origin-when-cross-origin');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self'; script-src 'self'; "
    . "frame-ancestors 'none'; base-uri 'self'; form-action 'self'");

$now = time();
$request = Request::fromGlobals($_SERVER, $_GET);
$isHttps = Request::isHttps($_SERVER);
Config::set('base_path', $request->basePath);

// Scripts call these addresses, so there is no session, no cookie and no CSRF token.
if (preg_match('#\A/hb/([^/]+)\z#', $request->path, $matches) === 1) {
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store');
    // Callers may hang up early.
    ignore_user_abort(true);
    try {
        (require __DIR__ . '/heartbeat.php')($matches[1], $request->method, $now);
        echo "OK\n";
    } catch (HttpException $exception) {
        http_response_code($exception->status);
        foreach ($exception->headers as $name => $value) {
            header($name . ': ' . $value);
        }
        echo $exception->getMessage(), "\n";
    }
    exit;
}

// Visitors of a status page get no session.
if (preg_match('#\A/status/([^/]+)(?:/(badge|style|logo))?\z#', $request->path, $matches) === 1) {
    echo (require __DIR__ . '/status.php')($matches[1], $matches[2] ?? '', $request->method, $now);
    exit;
}

// Every page contains a token of the visitor. PHP only sends this header by itself with a session.
header('Cache-Control: no-store');

$root = Config::get('root');
$session = new Session($request->basePath, $isHttps, $root . '/storage/sessions');
$csrf = new Csrf($session);
$view = new View($root . '/templates');
$view->share(['tokenField' => Csrf::FIELD, 'path' => $request->path]);
$router = new Router();
$user = null;
$isUpdatePending = false;

// The server itself decides which address it calls, not a header of the visitor.
$systemCheck = new SystemCheck(
    $root,
    $request->basePath,
    Request::origin(array_diff_key($_SERVER, ['HTTP_X_FORWARDED_PROTO' => true])),
    Closure::fromCallable(new HttpClient(Request::serverAddress($_SERVER))),
);
$router->get('/install/ping', InstallController::ping(...), isPublic: true);

$isInstalled = Config::get('installed');
if ($isInstalled) {
    $db = Db::openExisting($root . '/storage/' . Config::get('database'));
    $signer = new Signer(Config::get('app_key'));
    $users = new UserRepo($db);
    $auth = new Auth($session, $users, $signer);
    $visitor = new Visitor($signer, $request->basePath, $isHttps);
    $csrf = new Csrf($session, $visitor);
    $device = new DeviceCookie($signer, $request->basePath, $isHttps);
    $throttle = new LoginThrottle(new LoginAttemptRepo($db), $signer);

    $user = $auth->user($now);
    if ($user !== null) {
        Config::set('locale', $user['locale']);
        // PHP updates may drop old names.
        if (in_array($user['timezone'], DateTimeZone::listIdentifiers(), true)) {
            Config::set('timezone', $user['timezone']);
        }
        $view->share(['currentUser' => $user, 'token' => $csrf->token()]);
    }

    $clientIp = ClientIp::find($_SERVER, Config::get('trusted_proxies'));
    $crypto = new Crypto(Config::get('app_key'));
    $twoFactor = new TwoFactor(new TwoFactorRepo($db), $crypto);
    $settings = new SettingsRepo($db);
    $mailStore = new MailStore($settings, $crypto);
    $migrator = new Migrator($db, $root . '/migrations', new Lock($root . '/storage/locks', 'migrate'));

    $login = new AuthController(
        $view,
        $csrf,
        $auth,
        $users,
        $throttle,
        $device,
        new Captcha($signer, $throttle),
        $twoFactor,
        $clientIp,
        $now,
    );

    $recover = new RecoverController(
        $view,
        $csrf,
        $auth,
        $users,
        $device,
        new RecoveryCode($visitor, $users->firstAdmin()['password_hash'] ?? '', $root . '/storage'),
        $twoFactor,
        $now,
    );

    $reset = new ResetController(
        $view,
        $csrf,
        $auth,
        new PasswordReset(new PasswordResetRepo($db), $users, $signer),
        $throttle,
        $device,
        $twoFactor,
        // The table for it may still be missing.
        static fn (): bool => $migrator->pending() === []
            && $mailStore->read() !== null
            && $settings->get(MessageFactory::BASE_URL) !== null,
        $clientIp,
        $now,
    );

    $router->get('/login', $login->show(...), isPublic: true);
    $router->post('/login', $login->submit(...), isPublic: true);
    $router->get('/login/code', $login->showCode(...), isPublic: true);
    $router->post('/login/code', $login->submitCode(...), isPublic: true);
    $router->get('/recover', $recover->show(...), isPublic: true);
    $router->post('/recover', $recover->submit(...), isPublic: true);
    $router->get('/reset', $reset->show(...), isPublic: true);
    $router->post('/reset', $reset->request(...), isPublic: true);
    $router->get('/reset/{token}', $reset->showPassword(...), isPublic: true);
    $router->post('/reset/{token}', $reset->savePassword(...), isPublic: true);
    $router->post('/logout', $login->logOut(...));
    if ($user !== null) {
        $passwordCheck = new PasswordCheck($auth, $throttle, $user, $now);
        $profile = new ProfileController($view, $auth, $users, $passwordCheck, $device, $twoFactor, $user, $now);
        $router->get('/profile', $profile->show(...));
        $router->post('/profile', $profile->save(...));
        $router->post('/profile/account', $profile->saveAccount(...));
        $router->post('/profile/password', $profile->changePassword(...));
        $twoFactorPage = new TwoFactorController(
            $view,
            $session,
            $twoFactor,
            $passwordCheck,
            Request::origin($_SERVER),
            $user,
            $now,
        );
        $router->get('/profile/two-factor', $twoFactorPage->show(...));
        $router->post('/profile/two-factor', $twoFactorPage->enable(...));
        $router->post('/profile/two-factor/codes', $twoFactorPage->renewCodes(...));
        $router->post('/profile/two-factor/disable', $twoFactorPage->disable(...));

        $guard = new AddressGuard(Config::get('allow_private_targets') === true);
        $credentials = new CredentialStore($crypto);
        $types = MonitorTypes::create($guard, $credentials, Config::get('name') . '/' . Config::get('version'));
        $suggestedUrl = Request::origin($_SERVER) . encodePath($request->basePath);
        $webBudget = TimeBudget::forWeb((int) ini_get('max_execution_time'));
        $monitorRepo = new MonitorRepo($db);
        $incidentRepo = new IncidentRepo($db);
        $maintenanceRepo = new MaintenanceRepo($db);
        $currentMaintenance = new Maintenance($maintenanceRepo);
        $channelRepo = new ChannelRepo($db);
        $cronRuns = new CronRunRepo($db);
        $statistics = new Statistics($db, new StatsRepo($db), $settings);
        $monitors = new MonitorController(
            $view,
            $monitorRepo,
            $incidentRepo,
            new MonitorLifecycle($db, $monitorRepo, $incidentRepo, $currentMaintenance),
            $currentMaintenance,
            $channelRepo,
            $credentials,
            $types,
            new ManualCheck(
                $session,
                new Lock($root . '/storage/locks', 'manual-check'),
                $types,
                $guard,
                $webBudget,
            ),
            $statistics,
            $settings->get(MessageFactory::BASE_URL) ?? $suggestedUrl,
            $now,
        );
        $overview = new OverviewController($view, $monitorRepo, $incidentRepo, $channelRepo, $cronRuns, $statistics, $currentMaintenance, $now);
        $router->get('/', $overview->index(...));
        $system = new SystemController(
            $view,
            $cronRuns,
            $monitorRepo,
            new OutboxRepo($db),
            $statistics,
            Request::origin($_SERVER),
            $now,
        );

        $channelStore = new ChannelStore($crypto);
        $registry = ChannelRegistry::create($mailStore, $guard, Config::get('name'), Config::get('version'));
        $channels = new ChannelController(
            $view,
            $channelRepo,
            $monitorRepo,
            $registry,
            $channelStore,
            $mailStore,
            new TestMessage(
                $session,
                new Lock($root . '/storage/locks', 'test-message'),
                new ChannelSender($registry, $channelStore, $channelRepo),
                new MessageFactory($settings),
                $webBudget,
            ),
            $user,
            $now,
        );
        $mail = new MailController($view, $mailStore, $settings, $suggestedUrl);
        $router->get('/channels', $channels->index(...));
        $router->post('/channels', $channels->create(...));
        $router->get('/channels/new', $channels->showNew(...));
        $router->get('/channels/{id}', $channels->show(...));
        $router->post('/channels/{id}', $channels->update(...));
        $router->post('/channels/{id}/test', $channels->test(...));
        $templates = new TemplateController($view, $channelRepo);
        $router->get('/channels/{id}/templates', $templates->show(...));
        $router->post('/channels/{id}/templates', $templates->save(...));
        $router->get('/channels/{id}/delete', $channels->showDelete(...));
        $router->post('/channels/{id}/delete', $channels->delete(...));
        $statusPageRepo = new StatusPageRepo($db);
        $statusMessageRepo = new StatusMessageRepo($db);
        $pageCache = new PageCache($root . '/storage/cache', $root . '/storage/locks');
        $maintenance = new MaintenanceController($view, $maintenanceRepo, $monitorRepo, $statusPageRepo, $pageCache, $user, $now);
        $router->get('/maintenance', $maintenance->index(...));
        $router->post('/maintenance', $maintenance->create(...));
        $router->get('/maintenance/new', $maintenance->showNew(...));
        $router->get('/maintenance/{id}', $maintenance->show(...));
        $router->post('/maintenance/{id}', $maintenance->update(...));
        $router->get('/maintenance/{id}/delete', $maintenance->showDelete(...));
        $router->post('/maintenance/{id}/delete', $maintenance->delete(...));
        $router->get('/mail', $mail->show(...));
        $router->post('/mail', $mail->save(...));
        $statusPages = new StatusPageController(
            $view,
            $statusPageRepo,
            $statusMessageRepo,
            $monitorRepo,
            $pageCache,
            new LogoStore($root . '/storage/logos'),
            $user,
            $settings->get(MessageFactory::BASE_URL) ?? $suggestedUrl,
            $now,
        );
        $router->get('/status-pages', $statusPages->index(...));
        $router->post('/status-pages', $statusPages->create(...));
        $router->get('/status-pages/new', $statusPages->showNew(...));
        $router->get('/status-pages/{id}', $statusPages->show(...));
        $router->post('/status-pages/{id}', $statusPages->update(...));
        $router->get('/status-pages/{id}/delete', $statusPages->showDelete(...));
        $router->post('/status-pages/{id}/delete', $statusPages->delete(...));
        $statusMessages = new StatusMessageController($view, $statusPageRepo, $statusMessageRepo, $pageCache, $now);
        $router->post('/status-pages/{id}/messages', $statusMessages->create(...));
        $router->get('/status-pages/{id}/messages/new', $statusMessages->showNew(...));
        $router->get('/status-pages/{id}/messages/{message}', $statusMessages->show(...));
        $router->post('/status-pages/{id}/messages/{message}', $statusMessages->addUpdate(...));
        $router->get('/status-pages/{id}/messages/{message}/delete', $statusMessages->showDelete(...));
        $router->post('/status-pages/{id}/messages/{message}/delete', $statusMessages->delete(...));
        $router->post('/system/messages/{id}/retry', $system->retry(...));
        $router->get('/system/data', $system->showData(...));
        $router->post('/system/data', $system->saveKeptDays(...));
        $router->get('/system', $system->show(...));
        $info = new InfoController(
            $view,
            new DatabaseRepo($db),
            $root . '/storage/' . Config::get('database'),
            new LogFiles($root . '/storage/logs'),
            $systemCheck,
            (string) ($_SERVER['SERVER_SOFTWARE'] ?? ''),
        );
        $router->get('/system/info', $info->show(...));
        $transfer = new TransferController(
            $view,
            $monitorRepo,
            new MonitorExport($types, $credentials),
            new MonitorImport($db, $monitorRepo, $channelRepo, $types),
            $now,
        );
        $router->get('/system/transfer', $transfer->show(...));
        $router->get('/system/transfer/export', $transfer->download(...));
        $router->post('/system/transfer/preview', $transfer->preview(...));
        $router->post('/system/transfer/import', $transfer->import(...));
        $router->get('/incidents', (new IncidentController($view, $incidentRepo, $now))->index(...));
        // Bookmarks from before the overview.
        $router->get('/monitors', static fn (array $params): string => redirect(url('/')));
        $router->post('/monitors', $monitors->create(...));
        $router->get('/monitors/new', $monitors->showNew(...));
        $router->get('/monitors/{id}', $monitors->show(...));
        $router->post('/monitors/{id}', $monitors->update(...));
        $router->get('/monitors/{id}/edit', $monitors->showEdit(...));
        $router->get('/monitors/{id}/delete', $monitors->showDelete(...));
        $router->post('/monitors/{id}/delete', $monitors->delete(...));
        $router->post('/monitors/{id}/pause', $monitors->pause(...));
        $router->post('/monitors/{id}/resume', $monitors->resume(...));
        $router->post('/monitors/{id}/check', $monitors->check(...));

        $isUpdatePending = $migrator->pending() !== [];
        $update = new UpdateController($view, $migrator, $now);
        $router->get('/update', $update->show(...));
        $router->post('/update', $update->run(...));
    }
    $locked = static fn (array $params): string => throw Installer::alreadyInstalled();
    $router->get('/install', $locked, isPublic: true);
    $router->post('/install', $locked, isPublic: true);
} else {
    Config::set('locale', InstallForm::language(
        $_GET['lang'] ?? null,
        (string) ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''),
    ));

    $install = new InstallController($view, $csrf, $systemCheck, new Installer($root), Request::origin($_SERVER));

    $router->get('/install', $install->show(...), isPublic: true);
    $router->post('/install', $install->submit(...), isPublic: true);
}

try {
    // PHP drops the whole form, the token included, when an upload exceeds post_max_size.
    if ($request->method === 'POST' && $_POST === [] && $_FILES === [] && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0
        && str_starts_with(strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? '')), 'multipart/form-data')) {
        throw new HttpException(413);
    }

    // Checked here for every POST, so that no controller can forget it.
    if ($request->method === 'POST' && !$csrf->isValid($_POST, $_SERVER)) {
        throw new HttpException(403);
    }

    if ($user === null && !$router->isPublic($request)) {
        // Missing files, such as a favicon, get a plain 404. A redirect would start a second session
        // while the login page is still loading and make its form invalid.
        if (str_contains(basename($request->path), '.')) {
            throw new HttpException(404);
        }
        echo redirect(url($isInstalled ? '/login' : '/install'));
        exit;
    }

    // The other pages may already need the new tables.
    if ($isUpdatePending && !in_array($request->path, ['/update', '/logout'], true) && !$router->isPublic($request)) {
        echo redirect(url('/update'));
        exit;
    }

    echo $router->dispatch($request);
} catch (HttpException $exception) {
    http_response_code($exception->status);
    foreach ($exception->headers as $name => $value) {
        header($name . ': ' . $value);
    }
    echo $view->render('error', [
        'status' => $exception->status,
        'textKey' => $exception->textKey ?? "error.{$exception->status}",
    ]);
}
