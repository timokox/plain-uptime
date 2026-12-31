<?php

declare(strict_types=1);

namespace App\Checks;

use App\Repos\MonitorRepo;
use Closure;
use CurlHandle;
use CurlMultiHandle;
use Throwable;

/** Checks all monitors that are due, several at a time and within a time budget. */
final class Runner
{
    /** Cron jobs start a few seconds early or late. Without this, a check every minute would skip every other run. */
    public const int TOLERANCE_SECONDS = 15;

    /** Left at the end to save the last results. */
    private const int RESERVE_SECONDS = 2;
    private const int MAX_MONITORS = 500;
    /** Part of the budget for looking up all hosts in advance. */
    private const float LOOKUP_SHARE = 0.25;
    /** At most this part is kept free for checks that cannot run at the same time as others. */
    private const float SINGLE_SHARE = 0.25;
    private const float MAX_WAIT_SECONDS = 0.5;
    private const float RETRY_DELAY_SECONDS = 3.0;
    /** Trying again cannot change these. */
    private const array MULTI_FUNCTIONS = [
        'curl_multi_init', 'curl_multi_add_handle', 'curl_multi_exec', 'curl_multi_info_read', 'curl_multi_select', 'curl_multi_remove_handle',
    ];
    private const array FINAL_ERRORS = ['blocked_address', 'credentials_unreadable', 'internal', 'dns_unavailable'];

    private ?CurlMultiHandle $multi = null;
    /**
     * Object ID of the curl handle => check. replaces: failed result, set only for a retry.
     *
     * @var array<int, array{monitor: array<string, mixed>, check: CurlCheck, replaces: ?int}>
     */
    private array $active = [];
    /** @var list<array{monitor: array<string, mixed>, replaces: int, isDnsFailure: bool, notBefore: float}> */
    private array $retries = [];
    private int $checked = 0;
    private int $startedAt = 0;

    /** @param Closure(): int $clock current Unix time */
    public function __construct(
        private readonly MonitorRepo $monitors,
        private readonly MonitorLifecycle $lifecycle,
        private readonly MonitorTypes $types,
        private readonly HostCache $hosts,
        private readonly int $maxParallel,
        private readonly Closure $clock,
        private readonly bool $hasMulti = true,
    ) {}

    /** False on hosts that have switched curl_multi off. The checks then run one after the other. */
    public static function canRunParallel(): bool
    {
        return array_all(self::MULTI_FUNCTIONS, static fn (string $name): bool => function_exists($name));
    }

    public function run(int $budgetSeconds): RunSummary
    {
        $start = self::now();
        $deadline = $start + max(1, $budgetSeconds - self::RESERVE_SECONDS);
        $this->startedAt = ($this->clock)();
        $this->multi = $this->hasMulti ? curl_multi_init() : null;
        $queue = $this->monitors->due($this->startedAt + self::TOLERANCE_SECONDS, self::MAX_MONITORS);
        $this->lookUpHosts($queue, $start + $budgetSeconds * self::LOOKUP_SHARE);

        $parallel = array_filter($queue, $this->isParallel(...));
        $single = array_diff_key($queue, $parallel);
        // Slow servers must not keep the other monitors from ever being checked.
        $reserved = min($budgetSeconds * self::SINGLE_SHARE, array_sum(array_column($single, 'timeout_seconds')));

        $remaining = $this->work($parallel, $deadline - $reserved) + $this->work($single, $deadline);

        return new RunSummary($this->checked, $remaining);
    }

    /**
     * @param array<int, array<string, mixed>> $queue
     * @return int number of monitors for which there was no time
     */
    private function work(array $queue, float $deadline): int
    {
        $checkedBefore = $this->checked;
        while ($queue !== [] || $this->active !== [] || $this->retries !== []) {
            while ($queue !== [] && count($this->active) < max(1, $this->maxParallel)) {
                $isFirst = $this->checked === $checkedBefore && $this->active === [];
                $index = self::nextIndex($queue, $deadline - self::now(), $isFirst);
                if ($index === null) {
                    break;
                }
                $monitor = $queue[$index];
                unset($queue[$index]);
                $this->start($monitor, max(1, (int) ($deadline - self::now())));
            }
            $this->startRetries($deadline);
            if ($this->active !== []) {
                $this->transfer();
            } elseif ($this->retries !== []) {
                usleep(50_000);
            } else {
                break;
            }
        }

        return count($queue);
    }

    /** @param array<string, mixed> $monitor */
    private function isParallel(array $monitor): bool
    {
        // An unknown type fails at once, see start().
        return !$this->types->has($monitor['type']) || $this->types->get($monitor['type'])->isParallel();
    }

    /**
     * The first monitor whose timeout still fits.
     *
     * @param array<int, array<string, mixed>> $queue
     * @param bool $isFirst with a small budget a long timeout would never fit, so the first check gets
     *        whatever time there is
     */
    private static function nextIndex(array $queue, float $secondsLeft, bool $isFirst): ?int
    {
        $index = array_find_key(
            $queue,
            static fn (array $monitor): bool => $monitor['timeout_seconds'] <= $secondsLeft,
        );

        return $index ?? ($isFirst && $secondsLeft > 0 ? array_key_first($queue) : null);
    }

    /** Uses only capacity that is left: a monitor that is due matters more than a second look at another one. */
    private function startRetries(float $deadline): void
    {
        $waiting = [];
        foreach ($this->retries as $retry) {
            $now = self::now();
            if (max($now, $retry['notBefore']) + $retry['monitor']['timeout_seconds'] > $deadline) {
                // No time left. The failure is saved already, and the next run checks again.
                continue;
            }
            if ($now < $retry['notBefore'] || count($this->active) >= max(1, $this->maxParallel)) {
                $waiting[] = $retry;
                continue;
            }
            $host = $retry['isDnsFailure'] ? $this->types->get($retry['monitor']['type'])->host($retry['monitor']) : null;
            if ($host !== null) {
                $this->hosts->retry($host);
            }
            $this->start($retry['monitor'], $retry['monitor']['timeout_seconds'], $retry['replaces']);
        }
        $this->retries = $waiting;
    }

    /** @param array<string, mixed> $monitor */
    private function start(array $monitor, int $maxSeconds, ?int $replaces = null): void
    {
        try {
            $check = $this->types->get($monitor['type'])->create($monitor, $this->hosts->addresses(...), $maxSeconds);
            if ($check instanceof CurlCheck && $this->multi !== null) {
                $this->continue($monitor, $check, $replaces);
            } else {
                $this->save($monitor, $check->run(), $replaces);
            }
        } catch (CheckFailure $failure) {
            $this->save($monitor, new CheckResult(false, error: $failure->error, detail: $failure->detail), $replaces);
        } catch (Throwable $exception) {
            // One damaged monitor must not keep the others from being checked.
            error_log("Check of monitor {$monitor['id']} failed: {$exception}");
            $this->save($monitor, new CheckResult(false, error: 'internal'), $replaces);
        }
    }

    /**
     * Sends the next request of a check or saves its result.
     *
     * @param array<string, mixed> $monitor
     */
    private function continue(array $monitor, CurlCheck $check, ?int $replaces): void
    {
        $handle = $check->next();
        if ($handle === null) {
            $this->save($monitor, $check->result(), $replaces);
            return;
        }
        $this->active[spl_object_id($handle)] = ['monitor' => $monitor, 'check' => $check, 'replaces' => $replaces];
        curl_multi_add_handle($this->multi, $handle);
    }

    private function transfer(): void
    {
        curl_multi_exec($this->multi, $running);
        $message = curl_multi_info_read($this->multi);
        if ($message !== false) {
            $this->finish($message['handle'], $message['result']);
            return;
        }
        // Returns -1 when there is nothing to wait for yet, for example while curl looks up a host.
        if ($running > 0 && curl_multi_select($this->multi, self::MAX_WAIT_SECONDS) === -1) {
            usleep(10_000);
        }
    }

    private function finish(CurlHandle $handle, int $curlError): void
    {
        ['monitor' => $monitor, 'check' => $check, 'replaces' => $replaces] = $this->active[spl_object_id($handle)];
        unset($this->active[spl_object_id($handle)]);
        $check->finish($curlError);
        curl_multi_remove_handle($this->multi, $handle);
        $this->continue($monitor, $check, $replaces);
    }

    /** @param array<string, mixed> $monitor */
    private function save(array $monitor, CheckResult $result, ?int $replaces): void
    {
        if ($replaces !== null) {
            // A retry that fails as well says nothing new. Only separate runs count as further failures.
            if ($result->isOk) {
                $this->lifecycle->record($monitor, $result, ($this->clock)(), $this->startedAt, $replaces);
            }
            return;
        }

        $this->checked++;
        $recorded = $this->lifecycle->record($monitor, $result, ($this->clock)(), $this->startedAt);
        if ($recorded?->state->needsRetry() && !in_array($result->error, self::FINAL_ERRORS, true)) {
            $this->retries[] = [
                'monitor' => $monitor,
                'replaces' => $recorded->checkId,
                'isDnsFailure' => $result->error === 'dns',
                'notBefore' => self::now() + self::RETRY_DELAY_SECONDS,
            ];
        }
    }

    /** @param list<array<string, mixed>> $monitors */
    private function lookUpHosts(array $monitors, float $deadline): void
    {
        foreach ($monitors as $monitor) {
            if (self::now() >= $deadline) {
                return;
            }
            try {
                $host = $this->types->get($monitor['type'])->host($monitor);
                if ($host !== null) {
                    $this->hosts->load($host);
                }
            } catch (Throwable) {
                // The check itself reports it.
            }
        }
    }

    private static function now(): float
    {
        return hrtime(true) / 1e9;
    }
}
