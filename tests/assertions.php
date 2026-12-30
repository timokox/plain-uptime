<?php

declare(strict_types=1);

/** Thrown by a test that cannot run here. */
final class SkippedTest extends RuntimeException
{
}

function assertSame(mixed $expected, mixed $actual, string $message = ''): void
{
    if ($expected === $actual) {
        return;
    }

    throw new AssertionError(sprintf(
        '%sexpected %s, got %s',
        $message === '' ? '' : $message . ': ',
        var_export($expected, true),
        var_export($actual, true),
    ));
}

function assertTrue(bool $condition, string $message = 'condition is false'): void
{
    if (!$condition) {
        throw new AssertionError($message);
    }
}

/** Returns the exception so that a test can look at its details. */
function assertThrows(string $class, callable $callback): Throwable
{
    try {
        $callback();
    } catch (Throwable $exception) {
        if ($exception instanceof $class) {
            return $exception;
        }
        throw new AssertionError(
            sprintf('expected %s, got %s: %s', $class, $exception::class, $exception->getMessage()),
            previous: $exception,
        );
    }

    throw new AssertionError("expected {$class}, nothing was thrown");
}
