<?php

declare(strict_types=1);

use App\Core\Config;
use App\Core\Db;
use App\Core\HttpException;
use App\Core\Lock;
use App\Install\Installer;

/** Calls $test with a project root that contains the real migrations. */
$withRoot = static fn (callable $test) => withTempDir(function (string $root) use ($test): void {
    foreach (['config', 'storage', 'migrations'] as $directory) {
        mkdir("{$root}/{$directory}");
    }
    $project = dirname(__DIR__, 2);
    copy($project . '/config/app.php', $root . '/config/app.php');
    foreach (glob($project . '/migrations/*.php') as $file) {
        copy($file, $root . '/migrations/' . basename($file));
    }
    $test($root);
});

$values = [
    'username' => 'admin', 'email' => 'admin@example.org', 'language' => 'en',
    'password' => 'correct horse', 'password_repeat' => 'correct horse',
];

$databases = static fn (string $root): array => glob($root . '/storage/*.sqlite*');

return [
    'creates database, administrator and configuration' => fn () => $withRoot(
        function (string $root) use ($values, $databases): void {
            $token = (new Installer($root))->install($values, true, 1_700_000_000);

            Config::load($root);
            assertSame(true, Config::get('installed'));
            assertSame('en', Config::get('locale'));
            assertSame(true, Config::get('pretty_urls'));
            assertSame(1, preg_match('/\Aplain-uptime-[0-9a-f]{16}\.sqlite\z/', Config::get('database')));
            assertSame(32, strlen(base64_decode(Config::get('app_key'), true)));
            assertSame(1, preg_match('/\A[0-9a-f]{48}\z/', $token));
            assertSame($token, Config::get('cron_token'));

            assertSame([$root . '/storage/' . Config::get('database')], $databases($root));
            assertSame(0600, fileperms($databases($root)[0]) & 0777);
            $db = Db::open($databases($root)[0]);
            assertSame('wal', $db->value("SELECT value FROM settings WHERE name = 'journal_mode'"));
            $user = $db->one('SELECT username, email, role, locale, created_at, password_hash FROM users');
            assertSame(true, password_verify('correct horse', $user['password_hash']));
            unset($user['password_hash']);
            assertSame([
                'username' => 'admin', 'email' => 'admin@example.org', 'role' => 'admin',
                'locale' => 'en', 'created_at' => 1_700_000_000,
            ], $user);
        },
    ),

    'the configuration contains only what differs from the defaults' => fn () => $withRoot(
        function (string $root) use ($values): void {
            (new Installer($root))->install(['language' => 'de'] + $values, false, 1);
            assertSame(['database', 'app_key', 'cron_token'], array_keys(require $root . '/config/config.php'));
        },
    ),

    'a second installation is refused and changes nothing' => fn () => $withRoot(
        function (string $root) use ($values, $databases): void {
            $installer = new Installer($root);
            $installer->install($values, false, 1);
            $before = [file_get_contents($root . '/config/config.php'), $databases($root)];
            $exception = assertThrows(HttpException::class, fn () => $installer->install($values, false, 2));
            assertSame(403, $exception->status);
            assertSame($before, [file_get_contents($root . '/config/config.php'), $databases($root)]);
        },
    ),

    'refused while another installation is running' => fn () => $withRoot(
        function (string $root) use ($values, $databases): void {
            $lock = new Lock($root . '/storage/locks', 'install');
            $lock->acquire();
            $exception = assertThrows(HttpException::class, fn () => (new Installer($root))->install($values, false, 1));
            assertSame(409, $exception->status);
            assertSame([], $databases($root));
        },
    ),

    'a failing migration leaves nothing behind and a retry works' => fn () => $withRoot(
        function (string $root) use ($values, $databases): void {
            file_put_contents(
                $root . '/migrations/002_broken.php',
                '<?php return static function (): void { throw new DomainException("broken"); };',
            );
            assertThrows(DomainException::class, fn () => (new Installer($root))->install($values, false, 1));
            assertSame([], $databases($root));
            assertSame(false, file_exists($root . '/config/config.php'));

            unlink($root . '/migrations/002_broken.php');
            (new Installer($root))->install($values, false, 1);
            assertSame(1, count($databases($root)));
        },
    ),

    'a configuration that cannot be written removes the database again' => fn () => $withRoot(
        function (string $root) use ($values, $databases): void {
            unlink($root . '/config/app.php');
            rmdir($root . '/config');
            assertThrows(RuntimeException::class, fn () => (new Installer($root))->install($values, false, 1));
            assertSame([], $databases($root));
        },
    ),
];
