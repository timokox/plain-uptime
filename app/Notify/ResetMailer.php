<?php

declare(strict_types=1);

namespace App\Notify;

use App\Core\PasswordReset;
use App\Repos\SettingsRepo;
use Closure;
use SensitiveParameter;
use Throwable;

/** Sends the links for a new password. Part of the cron job, after the alarms, which matter more. */
final readonly class ResetMailer
{
    public const string EVENT = 'password.reset';

    public function __construct(
        private PasswordReset $reset,
        private MailStore $mail,
        private Mailer $mailer,
        private SettingsRepo $settings,
    ) {}

    /** The part of the budget that checks have to leave. See Dispatcher::reserve(). */
    public function reserve(int $now, int $budgetSeconds): int
    {
        return $this->reset->isWaiting($now) ? min(Dispatcher::RESERVE_SECONDS, intdiv($budgetSeconds, 2)) : 0;
    }

    /** @param Closure(): float $secondsLeft */
    public function run(int $now, Closure $secondsLeft): void
    {
        $mail = $this->mail->read();
        $baseUrl = $this->settings->get(MessageFactory::BASE_URL);
        if ($mail === null || $baseUrl === null) {
            return;
        }

        $lastId = 0;
        while (($left = (int) $secondsLeft()) >= Dispatcher::MIN_SECONDS) {
            $next = $this->reset->next($now, $lastId);
            if ($next === null) {
                return;
            }
            $lastId = $next['id'];
            try {
                $this->mailer->send(
                    $mail,
                    [$next['user']['email']],
                    self::message($next['user'], $baseUrl, $next['token'], $now),
                    min(ChannelSender::TIMEOUT_SECONDS, $left),
                );
            } catch (Throwable $exception) {
                // Tried again with the next run. The text may contain an address, so only its kind is logged.
                error_log('The e-mail for a new password failed: '
                    . ($exception instanceof ChannelException ? $exception->error : $exception::class));
                return;
            }
            $this->reset->markSent($next['id'], $now);
        }
    }

    /** @param array<string, mixed> $user */
    private static function message(array $user, string $baseUrl, #[SensitiveParameter] string $token, int $now): Message
    {
        return inLanguage($user['locale'], $user['timezone'], static fn (): Message => new Message(
            self::EVENT,
            t('notify.reset.subject'),
            t('notify.reset.body', [
                'username' => $user['username'],
                'address' => $baseUrl,
                'minutes' => intdiv(PasswordReset::LIFETIME_SECONDS, 60),
            ]),
            $now,
            $baseUrl . relativeUrl("/reset/{$token}"),
        ));
    }
}
