<?php

declare(strict_types=1);

namespace App\Notify;

use SensitiveParameter;

/** A way to send messages. A new one also needs an entry in ChannelRegistry. */
interface Channel
{
    /** @return list<Field> settings are an array of their names and values, all of them strings */
    public function fields(): array;

    /**
     * Only called when all required fields are filled in.
     *
     * @param array<string, string> $settings
     * @return array<string, string> field => translation key of the error
     */
    public function validate(#[SensitiveParameter] array $settings): array;

    /**
     * Whether secrets that were entered for $before may be used with $after without entering them again.
     *
     * @param array<string, string> $before
     * @param array<string, string> $after
     */
    public function isSameDestination(#[SensitiveParameter] array $before, #[SensitiveParameter] array $after): bool;

    /**
     * Where the messages go, without anything secret.
     *
     * @param array<string, string> $settings
     */
    public function describe(#[SensitiveParameter] array $settings): string;

    /**
     * @param array<string, string> $settings
     * @throws ChannelException
     */
    public function send(#[SensitiveParameter] array $settings, Message $message, int $timeoutSeconds): void;
}
