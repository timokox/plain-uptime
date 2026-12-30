<?php

declare(strict_types=1);

namespace App\Notify;

use App\Repos\ChannelRepo;
use Throwable;

/** Sends one message and remembers at the channel how it went. */
final readonly class ChannelSender
{
    public const int TIMEOUT_SECONDS = 10;

    public function __construct(
        private ChannelRegistry $registry,
        private ChannelStore $store,
        private ChannelRepo $channels,
    ) {}

    /**
     * @param array<string, mixed> $channel see ChannelRepo
     * @throws ChannelException always without secrets
     */
    public function send(array $channel, Message $message, int $timeoutSeconds, int $now): void
    {
        try {
            $this->attempt($channel, $message, $timeoutSeconds);
        } catch (ChannelException $exception) {
            $this->channels->saveError($channel['id'], $exception->error, $exception->detail);
            throw $exception;
        }
        $this->channels->saveSuccess($channel['id'], $now);
    }

    /** @param array<string, mixed> $channel */
    private function attempt(array $channel, Message $message, int $timeoutSeconds): void
    {
        $settings = $this->store->read($channel) ?? throw new ChannelException('settings_unreadable');
        $type = $this->registry->get($channel['type']);
        try {
            $type->send($settings, $message, $timeoutSeconds);
        } catch (ChannelException $exception) {
            $fields = array_filter($type->fields(), static fn (Field $field): bool => $field->isSecret);
            throw $exception->withoutSecrets(array_map(
                static fn (Field $field): string => $settings[$field->name] ?? '',
                array_values($fields),
            ));
        } catch (Throwable $exception) {
            // One broken channel must not keep the others from sending. The message may contain credentials.
            error_log(sprintf(
                'Channel %d failed: %s in %s:%d',
                $channel['id'],
                $exception::class,
                $exception->getFile(),
                $exception->getLine(),
            ));
            throw new ChannelException('internal');
        }
    }
}
