<?php

declare(strict_types=1);

use App\Core\Crypto;
use App\Core\Db;
use App\Core\Lock;
use App\Core\Migrator;
use App\Core\PasswordReset;
use App\Core\Session;
use App\Core\Signer;
use App\Maintenance\Maintenance;
use App\Notify\Channel;
use App\Notify\ChannelException;
use App\Notify\ChannelRegistry;
use App\Notify\ChannelSender;
use App\Notify\ChannelStore;
use App\Notify\Dispatcher;
use App\Notify\Field;
use App\Notify\Mailer;
use App\Notify\MailStore;
use App\Notify\Message;
use App\Notify\MessageFactory;
use App\Notify\ResetMailer;
use App\Repos\ChannelRepo;
use App\Repos\MaintenanceRepo;
use App\Repos\OutboxRepo;
use App\Repos\PasswordResetRepo;
use App\Repos\SettingsRepo;
use App\Repos\UserRepo;

/** Stands in for app_key. */
const TEST_KEY = '0123456789abcdef0123456789abcdef';

/** Calls $test with a new directory and removes it with everything in it afterwards. */
function withTempDir(callable $test): void
{
    $directory = sys_get_temp_dir() . '/test-' . bin2hex(random_bytes(6));
    mkdir($directory, 0700);
    try {
        $test($directory);
    } finally {
        removeTree($directory);
    }
}

function removeTree(string $directory): void
{
    chmod($directory, 0700);
    foreach (array_diff(scandir($directory), ['.', '..']) as $name) {
        $path = "{$directory}/{$name}";
        is_dir($path) ? removeTree($path) : unlink($path);
    }
    rmdir($directory);
}

/** Calls $test with a new session whose file is stored in a temporary directory. */
function withSession(callable $test): void
{
    withTempDir(function (string $directory) use ($test): void {
        ini_set('session.save_path', $directory);
        session_id(session_create_id());
        try {
            $test(new Session('', false));
        } finally {
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_destroy();
            }
            $_SESSION = [];
        }
    });
}

/** Calls $test with an in-memory database that has the real schema. */
function withMigratedDb(callable $test): void
{
    withTempDir(function (string $directory) use ($test): void {
        $db = Db::open(':memory:');
        (new Migrator($db, dirname(__DIR__) . '/migrations', new Lock($directory, 'migrate')))->run(1_000);
        $test($db);
    });
}

/** Address of tests/fixtures/target.php. Skips the test when it does not run. */
function testTarget(string $path): string
{
    static $isRunning = null;
    $isRunning ??= @fsockopen('127.0.0.1', 8199, timeout: 1) !== false;

    return $isRunning
        ? 'http://127.0.0.1:8199' . $path
        : throw new SkippedTest('start: PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8199 tests/fixtures/target.php');
}

/** Records messages instead of sending them, or fails with $error. */
final class RecordingChannel implements Channel
{
    /** @var list<Message> */
    public array $sent = [];
    public ?ChannelException $error = null;
    public int $attempts = 0;

    public function fields(): array
    {
        return [new Field('place'), new Field('key', isRequired: false, isSecret: true)];
    }

    public function validate(array $settings): array
    {
        return $settings['place'] === 'bad' ? ['place' => 'channels.error.header'] : [];
    }

    public function isSameDestination(array $before, array $after): bool
    {
        return $before['place'] === $after['place'];
    }

    public function describe(array $settings): string
    {
        return $settings['place'];
    }

    public function send(array $settings, Message $message, int $timeoutSeconds): void
    {
        $this->attempts++;
        if ($this->error !== null) {
            throw $this->error;
        }
        $this->sent[] = $message;
    }
}

/** A dispatcher whose channels all have the type "test". */
function testDispatcher(Db $db, Channel $channel): Dispatcher
{
    $channels = new ChannelRepo($db);
    $sender = new ChannelSender(new ChannelRegistry(['test' => $channel]), new ChannelStore(new Crypto(TEST_KEY)), $channels);

    return new Dispatcher(new OutboxRepo($db), $channels, new MessageFactory(new SettingsRepo($db)), $sender);
}

function testMaintenance(Db $db): Maintenance
{
    return new Maintenance(new MaintenanceRepo($db));
}

/** Adds a single maintenance window. */
function addTestWindow(Db $db, int $monitorId, int $start, int $end, bool $isAnnounced = true): int
{
    return new MaintenanceRepo($db)->create([
        'name' => 'secret work', 'repetition' => 'once', 'timezone' => 'UTC', 'starts_at' => $start, 'ends_at' => $end,
        'start_minute' => null, 'duration_minutes' => null, 'weekdays' => [], 'month_day' => null, 'is_announced' => (int) $isAnnounced,
    ], [$monitorId], [], 0);
}

function testResetMailer(Db $db): ResetMailer
{
    $settings = new SettingsRepo($db);
    $reset = new PasswordReset(new PasswordResetRepo($db), new UserRepo($db), new Signer(TEST_KEY));

    return new ResetMailer($reset, new MailStore($settings, new Crypto(TEST_KEY)), new Mailer('Test'), $settings);
}

/** @param list<int> $monitorIds */
function addTestChannel(Db $db, array $monitorIds, bool $isEnabled = true): int
{
    return (new ChannelRepo($db))->create('test', [
        'name' => 'Test',
        'settings_enc' => (new ChannelStore(new Crypto(TEST_KEY)))->encrypt(['place' => 'here', 'key' => 'secret-key']),
        'locale' => 'en',
        'timezone' => 'Europe/Berlin',
        'is_enabled' => (int) $isEnabled,
        'is_default' => 1,
    ], $monitorIds, 0);
}
