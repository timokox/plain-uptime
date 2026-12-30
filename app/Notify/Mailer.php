<?php

declare(strict_types=1);

namespace App\Notify;

use PHPMailer\PHPMailer\Exception;
use PHPMailer\PHPMailer\PHPMailer;

/** Sends a message by SMTP, or with mail() when no server is set. */
final readonly class Mailer
{
    public function __construct(private string $senderName)
    {
    }

    /**
     * @param list<string> $recipients
     * @throws ChannelException
     */
    public function send(MailSettings $settings, array $recipients, Message $message, int $timeoutSeconds): void
    {
        if ($settings->host === '' && !function_exists('mail')) {
            throw new ChannelException('mail_function');
        }

        $isConnected = false;
        $accepted = 0;
        $mail = $this->build($settings, $recipients, $message, $timeoutSeconds);
        try {
            // Called for every recipient once the server has taken the message. Some may have been refused.
            $mail->action_function = static function (bool $isSent) use (&$accepted): void {
                $accepted += (int) $isSent;
            };
            $isConnected = $settings->host === '' || $mail->smtpConnect();
            $mail->send();
        } catch (Exception $exception) {
            $smtp = $mail->getSMTPInstance();
            $error = match (true) {
                $smtp instanceof LimitedSmtp && $smtp->isTimeOver() => 'timeout',
                $isConnected => 'mail_rejected',
                str_contains($exception->getMessage(), 'authenticate') => 'mail_login',
                default => 'mail_connect',
            };
            throw (new ChannelException($error, $exception->getMessage(), $accepted > 0))
                ->withoutSecrets([$settings->password]);
        }
    }

    /**
     * Public for tests.
     *
     * @param list<string> $recipients
     */
    public function build(MailSettings $settings, array $recipients, Message $message, int $timeoutSeconds): PHPMailer
    {
        $mail = new PHPMailer(true);
        $mail->CharSet = PHPMailer::CHARSET_UTF8;
        // PHPMailer would name itself and take the host name from the request.
        $mail->XMailer = ' ';
        $mail->Hostname = substr((string) strrchr($settings->from, '@'), 1);
        $mail->setFrom($settings->from, $this->senderName);
        foreach ($recipients as $recipient) {
            $mail->addAddress($recipient);
        }
        // Keeps out-of-office replies away.
        $mail->addCustomHeader('Auto-Submitted', 'auto-generated');
        $mail->Subject = $message->subject;
        $mail->isHTML();
        $mail->Body = self::html($message);
        $mail->AltBody = self::text($message);

        if ($settings->host === '') {
            $mail->isMail();
            return $mail;
        }
        $mail->isSMTP();
        $mail->setSMTPInstance(new LimitedSmtp($timeoutSeconds));
        $mail->Timeout = $timeoutSeconds;
        $mail->Host = $settings->host;
        $mail->Port = $settings->port;
        $mail->SMTPSecure = match ($settings->encryption) {
            MailSettings::STARTTLS => PHPMailer::ENCRYPTION_STARTTLS,
            MailSettings::TLS => PHPMailer::ENCRYPTION_SMTPS,
            default => '',
        };
        $mail->SMTPAutoTLS = false;
        $mail->SMTPAuth = $settings->username !== '';
        $mail->Username = $settings->username;
        $mail->Password = $settings->password;

        return $mail;
    }

    private static function text(Message $message): string
    {
        return $message->text . ($message->url === null ? '' : "\n\n{$message->url}");
    }

    private static function html(Message $message): string
    {
        $link = $message->url === null ? '' : '<p><a href="' . e($message->url) . '">' . e($message->url) . '</a></p>';

        return '<h1 style="font-size:1.25em">' . e($message->subject) . '</h1><p>' . nl2br(e($message->text)) . '</p>' . $link;
    }
}
