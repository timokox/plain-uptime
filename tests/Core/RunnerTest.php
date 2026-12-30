<?php

declare(strict_types=1);

/**
 * Runs the given test files (path => PHP source) from a temporary directory.
 *
 * @return array{int, string} exit code and output
 */
$runFiles = static function (array $files, ?string $area = null): array {
    $root = sys_get_temp_dir() . '/runner-test-' . bin2hex(random_bytes(6));
    mkdir($root . '/Core', 0700, true);
    foreach ($files as $path => $source) {
        file_put_contents($root . '/' . $path, '<?php ' . $source);
    }
    $lines = [];
    try {
        $exitCode = runTests($root, $area, static function (string $line) use (&$lines): void {
            $lines[] = $line;
        });
    } finally {
        array_map(static fn (string $path): bool => unlink($root . '/' . $path), array_keys($files));
        rmdir($root . '/Core');
        rmdir($root);
    }

    return [$exitCode, implode("\n", $lines)];
};

$passing = "return ['works' => function (): void {}];";
$failing = "return ['breaks' => function (): void { assertSame(1, 2); }];";

return [
    'exit code 0 when all tests pass' => function () use ($runFiles, $passing): void {
        assertSame([0, "ok    Core/ATest: works\n1 passed, 0 failed"], $runFiles(['Core/ATest.php' => $passing]));
    },
    'exit code 1 when a test fails, later tests still run' => function () use ($runFiles, $passing, $failing): void {
        [$exitCode, $output] = $runFiles(['ATest.php' => $failing, 'BTest.php' => $passing]);
        assertSame(1, $exitCode);
        assertTrue(str_contains($output, 'FAIL  ATest: breaks'), $output);
        assertTrue(str_contains($output, 'expected 1, got 2'), $output);
        assertTrue(str_contains($output, '1 passed, 1 failed'), $output);
    },
    'a skipped test is counted, but does not fail' => function () use ($runFiles): void {
        $source = "return ['waits' => function (): void { throw new SkippedTest('reason'); }];";
        assertSame([0, "skip  ATest: waits (reason)\n0 passed, 0 failed, 1 skipped"], $runFiles(['ATest.php' => $source]));
    },
    'exit code 1 for warnings and deprecations' => function () use ($runFiles): void {
        [$exitCode] = $runFiles(['ATest.php' => "return ['warns' => function (): void { \$a = []; \$a['x']; }];"]);
        assertSame(1, $exitCode);
        [$exitCode] = $runFiles(['ATest.php' => "return ['old' => function (): void { trigger_error('x', E_USER_DEPRECATED); }];"]);
        assertSame(1, $exitCode);
    },
    'exit code 1 when a file does not return tests' => function () use ($runFiles): void {
        assertSame(1, $runFiles(['ATest.php' => 'return 1;'])[0]);
        assertSame(1, $runFiles(['ATest.php' => 'this is not PHP'])[0]);
    },
    'exit code 1 when there are no tests' => function () use ($runFiles, $passing): void {
        assertSame([1, 'No tests found.'], $runFiles([]));
        assertSame([1, 'No tests found.'], $runFiles(['Helper.php' => $passing]));
    },
    'area limits the run' => function () use ($runFiles, $passing, $failing): void {
        assertSame(0, $runFiles(['Core/ATest.php' => $passing, 'BTest.php' => $failing], 'Core')[0]);
    },
    'exit code 1 for an unknown area' => function () use ($runFiles, $passing): void {
        assertSame([1, 'Unknown test area: Nope'], $runFiles(['ATest.php' => $passing], 'Nope'));
    },
    'configuration is reloaded before each test' => function () use ($runFiles): void {
        $source = "return [
            'changes' => function (): void { App\\Core\\Config::set('base_path', '/leaked'); },
            'is clean' => function (): void { assertSame('', App\\Core\\Config::get('base_path')); },
        ];";
        assertSame(0, $runFiles(['ATest.php' => $source])[0]);
    },
    'assertThrows rejects a missing and a wrong exception' => function (): void {
        assertThrows(AssertionError::class, fn () => assertThrows(LogicException::class, fn () => null));
        assertThrows(AssertionError::class, fn () => assertThrows(LogicException::class, fn () => throw new RuntimeException('x')));
    },
];
