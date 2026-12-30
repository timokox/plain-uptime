<?php

declare(strict_types=1);

namespace App\Notify;

use App\Core\Lock;
use App\Core\Session;

/** The button "Send test message". Sends at once, and the result is shown once. */
final readonly class TestMessage
{
    private const string SESSION_KEY = 'test_message';

    public function __construct(
        private Session $session,
        private Lock $lock,
        private ChannelSender $sender,
        private MessageFactory $messages,
        private int $maxSeconds,
    ) {}

    /** @param array<string, mixed> $channel see ChannelRepo */
    public function send(array $channel, int $now): void
    {
        // See ManualCheck::run() for both.
        $this->session->close();
        $result = ['error' => 'busy', 'detail' => null];
        if ($this->lock->acquire()) {
            try {
                $timeout = min(ChannelSender::TIMEOUT_SECONDS, $this->maxSeconds);
                $this->sender->send($channel, $this->messages->test($channel, $now), $timeout, $now);
                $result = ['error' => null, 'detail' => null];
            } catch (ChannelException $exception) {
                $result = ['error' => $exception->error, 'detail' => $exception->detail];
            } finally {
                $this->lock->release();
            }
        }

        $this->session->set(self::SESSION_KEY, ['channel_id' => $channel['id'], ...$result]);
    }

    /** @return array{channel_id: int, error: ?string, detail: ?string}|null result for this channel, only once */
    public function takeResult(int $channelId): ?array
    {
        $result = $this->session->get(self::SESSION_KEY);
        if (!is_array($result)) {
            return null;
        }
        $this->session->set(self::SESSION_KEY, null);

        return $result['channel_id'] === $channelId ? $result : null;
    }
}
