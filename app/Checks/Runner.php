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
    private const float MAX_WAIT_SECONDS = 0.5;

    private CurlMultiHandle $multi;
    /** @var array<int, array{monitor: array<string, mixed>, check: HttpCheck}> object ID of the curl handle => check */
    private array $active = [];
    private int $checked = 0;
    private int $startedAt = 0;

    /** @param Closure(): int $clock current Unix time */
    public function __construct(
        private readonly MonitorRepo $monitors,
        private readonly HttpCheckFactory $checks,
        private readonly HostCache $hosts,
        private readonly int $maxParallel,
        private readonly Closure $clock,
    ) {}

    public function run(int $budgetSeconds): RunSummary
    {
        $start = self::now();
        $deadline = $start + max(1, $budgetSeconds - self::RESERVE_SECONDS);
        $this->startedAt = ($this->clock)();
        $this->multi = curl_multi_init();
        $queue = $this->monitors->due($this->startedAt + self::TOLERANCE_SECONDS, self::MAX_MONITORS);
        $this->lookUpHosts($queue, $start + $budgetSeconds * self::LOOKUP_SHARE);

        while ($queue !== [] || $this->active !== []) {
            while ($queue !== [] && count($this->active) < max(1, $this->maxParallel)) {
                $index = $this->nextIndex($queue, $deadline - self::now());
                if ($index === null) {
                    break;
                }
                $monitor = $queue[$index];
                unset($queue[$index]);
                $this->start($monitor, max(1, (int) ($deadline - self::now())));
            }
            if ($this->active === []) {
                break;
            }
            $this->transfer();
        }

        return new RunSummary($this->checked, count($queue));
    }

    /**
     * The first monitor whose timeout still fits.
     *
     * @param array<int, array<string, mixed>> $queue
     */
    private function nextIndex(array $queue, float $secondsLeft): ?int
    {
        $index = array_find_key(
            $queue,
            static fn (array $monitor): bool => $monitor['timeout_seconds'] <= $secondsLeft,
        );
        // With a small budget a long timeout would never fit. The first check gets whatever time there is.
        $isFirst = $this->checked === 0 && $this->active === [];

        return $index ?? ($isFirst && $secondsLeft > 0 ? array_key_first($queue) : null);
    }

    /** @param array<string, mixed> $monitor */
    private function start(array $monitor, int $maxSeconds): void
    {
        try {
            $check = $this->checks->create($monitor, $this->hosts->addresses(...), $maxSeconds);
            $this->continue($monitor, $check);
        } catch (CheckFailure $failure) {
            $this->save($monitor, new CheckResult(false, error: $failure->error));
        } catch (Throwable $exception) {
            // One damaged monitor must not keep the others from being checked.
            error_log("Check of monitor {$monitor['id']} failed: {$exception}");
            $this->save($monitor, new CheckResult(false, error: 'internal'));
        }
    }

    /**
     * Sends the next request of a check or saves its result.
     *
     * @param array<string, mixed> $monitor
     */
    private function continue(array $monitor, HttpCheck $check): void
    {
        $handle = $check->next();
        if ($handle === null) {
            $this->save($monitor, $check->result());
            return;
        }
        $this->active[spl_object_id($handle)] = ['monitor' => $monitor, 'check' => $check];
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
        ['monitor' => $monitor, 'check' => $check] = $this->active[spl_object_id($handle)];
        unset($this->active[spl_object_id($handle)]);
        $check->finish($curlError);
        curl_multi_remove_handle($this->multi, $handle);
        $this->continue($monitor, $check);
    }

    /** @param array<string, mixed> $monitor */
    private function save(array $monitor, CheckResult $result): void
    {
        $this->checked++;
        // Counted from the start of the run, so that slow checks do not shift the following ones.
        $nextCheckAt = $this->startedAt + $monitor['interval_seconds'];
        $this->monitors->saveResult($monitor['id'], $result, ($this->clock)(), $nextCheckAt);
    }

    /** @param list<array<string, mixed>> $monitors */
    private function lookUpHosts(array $monitors, float $deadline): void
    {
        foreach ($monitors as $monitor) {
            if (self::now() >= $deadline) {
                return;
            }
            try {
                $this->hosts->load(TargetUrl::parse($monitor['target'])->host);
            } catch (CheckFailure) {
                // The check itself reports it.
            }
        }
    }

    private static function now(): float
    {
        return hrtime(true) / 1e9;
    }
}
