<?php

declare(strict_types=1);

namespace App\Notify;

use SensitiveParameter;

/** Sends e-mail through the central mail settings. A channel only has its recipients. */
final readonly class EmailChannel implements Channel
{
    private const int MAX_RECIPIENTS = 20;

    public function __construct(private MailStore $mail, private Mailer $mailer)
    {
    }

    public function fields(): array
    {
        return [new Field('recipients')];
    }

    public function validate(#[SensitiveParameter] array $settings): array
    {
        $recipients = self::recipients($settings);
        $isValid = $recipients !== [] && count($recipients) <= self::MAX_RECIPIENTS
            && array_all($recipients, MailForm::isAddress(...));

        return $isValid ? [] : ['recipients' => 'channels.error.recipients'];
    }

    public function isSameDestination(#[SensitiveParameter] array $before, #[SensitiveParameter] array $after): bool
    {
        return true;
    }

    public function describe(#[SensitiveParameter] array $settings): string
    {
        return implode(', ', self::recipients($settings));
    }

    public function send(#[SensitiveParameter] array $settings, Message $message, int $timeoutSeconds): void
    {
        $mail = $this->mail->read() ?? throw new ChannelException('mail_missing');
        $this->mailer->send($mail, self::recipients($settings), $message, $timeoutSeconds);
    }

    /**
     * @param array<string, string> $settings
     * @return list<string>
     */
    private static function recipients(array $settings): array
    {
        $recipients = preg_split('/[\s,;]+/', $settings['recipients'], flags: PREG_SPLIT_NO_EMPTY);

        return array_values(array_unique($recipients === false ? [] : $recipients));
    }
}
