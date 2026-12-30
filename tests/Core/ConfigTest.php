<?php

declare(strict_types=1);

use App\Core\Config;

/** Calls $test with a temporary project root, so the real config/ is never touched. */
$withRoot = static function (?string $localConfig, callable $test): void {
    $root = sys_get_temp_dir() . '/config-test-' . bin2hex(random_bytes(6));
    mkdir($root . '/config', 0700, true);
    file_put_contents($root . '/config/app.php', "<?php return ['name' => 'Test', 'version' => '1.2.3'];");
    if ($localConfig !== null) {
        file_put_contents($root . '/config/config.php', $localConfig);
    }
    try {
        $test($root);
    } finally {
        array_map(unlink(...), glob($root . '/config/*.php'));
        rmdir($root . '/config');
        rmdir($root);
    }
};

return [
    'defaults apply without config.php' => fn () => $withRoot(null, function (string $root): void {
        Config::load($root);
        assertSame('Test', Config::get('name'));
        assertSame('1.2.3', Config::get('version'));
        assertSame(false, Config::get('debug'));
        assertSame('de', Config::get('locale'));
        assertSame(false, Config::get('pretty_urls'));
        assertSame('', Config::get('base_path'));
        assertSame('', Config::get('database'));
        assertSame('', Config::get('app_key'));
        assertSame('', Config::get('cron_token'));
        assertSame(false, Config::get('allow_private_targets'));
        assertSame(false, Config::get('installed'));
        assertSame($root, Config::get('root'));
    }),
    'an existing config.php means installed, unless it is ignored' => fn () => $withRoot(
        "<?php return ['locale' => 'en', 'installed' => false];",
        function (string $root): void {
            Config::load($root);
            assertSame(true, Config::get('installed'));
            Config::load($root, isLocalFileIgnored: true);
            assertSame(false, Config::get('installed'));
            assertSame('de', Config::get('locale'));
        },
    ),
    'config.php overrides defaults' => fn () => $withRoot(
        "<?php return ['locale' => 'en', 'debug' => true, 'root' => '/wrong'];",
        function (string $root): void {
            Config::load($root);
            assertSame('en', Config::get('locale'));
            assertSame(true, Config::get('debug'));
            assertSame(false, Config::get('pretty_urls'));
            assertSame($root, Config::get('root'), 'root cannot be overridden');
        },
    ),
    'unknown key throws' => function (): void {
        $exception = assertThrows(InvalidArgumentException::class, fn () => Config::get('no_such_key'));
        assertTrue(str_contains($exception->getMessage(), 'no_such_key'));
    },
    'config.php without an array throws and names the file' => fn () => $withRoot(
        "<?php \$config = ['debug' => true];",
        function (string $root): void {
            $exception = assertThrows(UnexpectedValueException::class, fn () => Config::load($root));
            assertTrue(str_contains($exception->getMessage(), '/config/config.php'));
        },
    ),
    'set changes a value until the next load' => fn () => $withRoot(null, function (string $root): void {
        Config::load($root);
        Config::set('base_path', '/sub');
        assertSame('/sub', Config::get('base_path'));
        Config::load($root);
        assertSame('', Config::get('base_path'));
    }),
    'the sample file matches the defaults' => fn () => $withRoot(null, function (string $root): void {
        $sample = require dirname(__DIR__, 2) . '/config/config.sample.php';
        Config::load($root);
        foreach ($sample as $key => $value) {
            assertSame(Config::get($key), $value, $key);
        }
    }),
];
