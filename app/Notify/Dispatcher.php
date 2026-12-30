<?php

declare(strict_types=1);

namespace App\Notify;

use App\Checks\Runner;
use App\Repos\ChannelRepo;
use App\Repos\OutboxRepo;
use Closure;

/** Sends the messages in the outbox, at the end of a cron run and within its time budget. */
final readonly class Dispatcher
{
    public const int MAX_ATTEMPTS = 5;

    /** Seconds until the next attempt, after the first, second, ... one. */
    private const array DELAYS = [60, 300, 900, 3600];
    private const int KEPT_SECONDS = 30 * 86_400;
    /** Kept free from checks while messages wait: one slow channel and a little more. */
    private const int RESERVE_SECONDS = 12;
    /** With less time left, an attempt would only waste one of the few. */
    private const int MIN_SECONDS = 3;

    public function __construct(
        private OutboxRepo $outbox,
        private ChannelRepo $channels,
        private MessageFactory $messages,
        private ChannelSender $sender,
    ) {}

    /** The part of the budget that checks have to leave for messages that are waiting already. */
    public function reserve(int $now, int $budgetSeconds): int
    {
        return $this->outbox->hasDue($now + Runner::TOLERANCE_SECONDS)
            ? min(self::RESERVE_SECONDS, intdiv($budgetSeconds, 2))
            : 0;
    }

    /**
     * @param int $now start of the run. Attempts are planned from here, like checks.
     * @param Closure(): float $secondsLeft
     */
    public function run(int $now, Closure $secondsLeft): void
    {
        $this->outbox->deleteOld($now - self::KEPT_SECONDS);
        $this->outbox->failAborted(self::MAX_ATTEMPTS, $now);

        // A channel that fails is left alone until the next run, however many messages wait for it.
        $failedChannels = [];
        while (($left = (int) $secondsLeft()) >= self::MIN_SECONDS) {
            $entry = $this->outbox->nextDue($now + Runner::TOLERANCE_SECONDS, $failedChannels);
            if ($entry === null) {
                return;
            }
            if (!$this->send($entry, min(ChannelSender::TIMEOUT_SECONDS, $left), $now)) {
                $failedChannels[] = $entry['channel_id'];
            }
        }
    }

    /** @param array<string, mixed> $entry */
    private function send(array $entry, int $timeoutSeconds, int $now): bool
    {
        $attempt = $entry['attempts'] + 1;
        $this->outbox->startAttempt($entry['id'], $now + (self::DELAYS[$attempt - 1] ?? 0));
        $channel = $this->channels->find($entry['channel_id']);
        if ($channel === null) {
            return false;
        }

        try {
            $this->sender->send($channel, $this->messages->fromEntry($channel, $entry), $timeoutSeconds, $now);
        } catch (ChannelException $exception) {
            if (!$exception->isPartlySent) {
                $isFinal = $attempt >= self::MAX_ATTEMPTS;
                $this->outbox->saveError($entry['id'], $exception->error, $exception->detail, $isFinal);
                return false;
            }
        }
        $this->outbox->saveSuccess($entry['id'], $now);

        return true;
    }
}
