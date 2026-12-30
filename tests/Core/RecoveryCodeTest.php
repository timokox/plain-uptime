<?php

declare(strict_types=1);

use App\Core\RecoveryCode;
use App\Core\Session;

$withCode = static fn (callable $test) => withTempDir(fn (string $directory) => withSession(
    fn (Session $session) => $test(new RecoveryCode($session, $directory), $directory),
));

return [
    'the code is random and stays the same for an hour' => fn () => $withCode(function (RecoveryCode $code): void {
        $name = $code->fileName(0);
        assertSame(1, preg_match('/\Areset-[0-9a-f]{32}\.txt\z/', $name));
        assertSame($name, $code->fileName(3_599));
        assertTrue($name !== $code->fileName(3_600));
    }),

    'only the right file is a proof' => fn () => $withCode(function (RecoveryCode $code, string $directory): void {
        assertSame(false, $code->isProven(0));
        touch($directory . '/reset-' . str_repeat('0', 32) . '.txt');
        assertSame(false, $code->isProven(0));
        touch($directory . '/' . $code->fileName(0));
        assertSame(true, $code->isProven(0));
        assertSame(false, $code->isProven(3_600));
    }),

    'a code works only once' => fn () => $withCode(function (RecoveryCode $code, string $directory): void {
        $file = $directory . '/' . $code->fileName(0);
        touch($file);
        $code->finish(0);
        assertSame(false, is_file($file));
        touch($file);
        assertSame(false, $code->isProven(0));
    }),
];
