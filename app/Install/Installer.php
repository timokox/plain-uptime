<?php

declare(strict_types=1);

namespace App\Install;

use App\Core\Db;
use App\Core\HttpException;
use App\Core\Lock;
use App\Core\Migrator;
use App\Repos\SettingsRepo;
use App\Repos\UserRepo;
use Throwable;

/** Creates the database, the administrator and, as the very last step, config/config.php. */
final class Installer
{
    public function __construct(private readonly string $root)
    {
    }

    /**
     * Either everything exists afterwards or nothing does.
     *
     * @param array<string, string> $values validated values of InstallForm
     * @return string the token for the web trigger
     * @throws HttpException 403 when already installed, 409 while another installation is running
     */
    public function install(array $values, bool $hasPrettyUrls, int $now): string
    {
        $lock = new Lock($this->root . '/storage/locks', 'install');
        if (!$lock->acquire()) {
            throw new HttpException(409, textKey: 'install.busy');
        }

        try {
            // Checked again under the lock: another request may have finished in the meantime.
            clearstatcache();
            if (file_exists($this->root . '/config/config.php')) {
                throw self::alreadyInstalled();
            }

            return $this->createAll($values, $hasPrettyUrls, $now);
        } finally {
            $lock->release();
        }
    }

    public static function alreadyInstalled(): HttpException
    {
        return new HttpException(403, textKey: 'install.locked');
    }

    /** @param array<string, string> $values */
    private function createAll(array $values, bool $hasPrettyUrls, int $now): string
    {
        $database = 'plain-uptime-' . bin2hex(random_bytes(8)) . '.sqlite';
        $databaseFile = $this->root . '/storage/' . $database;
        $cronToken = bin2hex(random_bytes(24));

        try {
            $this->createDatabase($databaseFile, $values, $now);

            // Settings that equal the default are left out.
            $isCreated = ConfigWriter::create($this->root . '/config/config.php', [
                ...($values['language'] === 'de' ? [] : ['locale' => $values['language']]),
                ...($hasPrettyUrls ? ['pretty_urls' => true] : []),
                'database' => $database,
                'app_key' => base64_encode(random_bytes(32)),
                'cron_token' => $cronToken,
            ]);
            if (!$isCreated) {
                throw self::alreadyInstalled();
            }
        } catch (Throwable $exception) {
            foreach (['', '-wal', '-shm', '-journal'] as $suffix) {
                if (is_file($databaseFile . $suffix)) {
                    @unlink($databaseFile . $suffix);
                }
            }
            throw $exception;
        }

        return $cronToken;
    }

    /**
     * The connection is closed when this method ends.
     *
     * @param array<string, string> $values
     */
    private function createDatabase(string $file, array $values, int $now): void
    {
        // Created here instead of by SQLite, so that other accounts on the server cannot read it.
        touch($file);
        @chmod($file, 0600);

        $db = Db::open($file);
        $journalMode = $db->enableWal();
        $migrator = new Migrator($db, $this->root . '/migrations', new Lock($this->root . '/storage/locks', 'migrate'));
        $migrator->run($now);

        (new SettingsRepo($db))->set('journal_mode', $journalMode);
        (new UserRepo($db))->create(
            $values['username'],
            $values['email'],
            password_hash($values['password'], PASSWORD_DEFAULT),
            UserRepo::ROLE_ADMIN,
            $values['language'],
            $now,
        );
    }
}
