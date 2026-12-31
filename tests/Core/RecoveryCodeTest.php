<?php

declare(strict_types=1);

use App\Core\RecoveryCode;
use App\Core\Signer;
use App\Core\Visitor;

$withCode = static fn (callable $test) => withTempDir(function (string $directory) use ($test): void {
    $visitor = new Visitor(new Signer(TEST_KEY), '', false);
    $test(new RecoveryCode($visitor, 'old hash', $directory), $directory, $visitor);
});

return [
    'the code belongs to one browser and works for at least an hour' => fn () => $withCode(function (RecoveryCode $code, string $directory): void {
        $name = $code->fileName(3_599);
        assertSame(1, preg_match('/\Areset-[0-9a-f]{32}\.txt\z/', $name));
        $other = new RecoveryCode(new Visitor(new Signer(TEST_KEY), '', false), 'old hash', $directory);
        assertTrue($name !== $other->fileName(3_599));

        touch("{$directory}/{$name}");
        assertSame([true, true, false], array_map($code->isProven(...), [3_599, 7_199, 7_200]));
        assertSame(false, $other->isProven(3_599));
    }),

    'a code works only once' => fn () => $withCode(function (RecoveryCode $code, string $directory, Visitor $visitor): void {
        $file = $directory . '/' . $code->fileName(0);
        touch($file);
        $code->finish(3_600);
        assertSame(false, is_file($file));

        touch($file);
        assertSame(false, new RecoveryCode($visitor, 'new hash', $directory)->isProven(0));
    }),
];
