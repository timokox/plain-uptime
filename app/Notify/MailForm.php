<?php

declare(strict_types=1);

namespace App\Notify;

use App\Checks\CheckFailure;
use App\Checks\TargetUrl;
use SensitiveParameter;

/** Validation of the form for the mail settings and the address of the installation. */
final class MailForm
{
    private const int MAX_LENGTH = 255;

    /** @return array<string, string> input of the form, without the password */
    public static function fromSettings(?MailSettings $mail, string $baseUrl): array
    {
        return [
            'base_url' => $baseUrl,
            'from' => $mail->from ?? '',
            'host' => $mail->host ?? '',
            'port' => (string) ($mail->port ?? 587),
            'encryption' => $mail->encryption ?? MailSettings::STARTTLS,
            'username' => $mail->username ?? '',
        ];
    }

    /**
     * An empty password keeps the stored one, but only for the same server. See MonitorForm::validate().
     *
     * @param array<string, mixed> $post
     * @return array{input: array<string, string>, errors: array<string, string>, mail: ?MailSettings}
     *         mail is null when there are errors
     */
    public static function validate(#[SensitiveParameter] array $post, ?MailSettings $stored): array
    {
        $text = static fn (string $field): string => is_string($post[$field] ?? null) ? $post[$field] : '';
        $input = array_map(
            static fn (string $field): string => trim($text($field)),
            array_combine($fields = ['base_url', 'from', 'host', 'port', 'encryption', 'username'], $fields),
        );
        $input['base_url'] = self::baseUrl($input['base_url']) ?? $input['base_url'];
        $password = $text('password');
        $hasServer = $input['host'] !== '';
        $isPort = preg_match('/\A[1-9][0-9]{0,4}\z/', $input['port']) === 1 && (int) $input['port'] <= 65535;

        $errors = array_filter([
            'base_url' => self::baseUrl($input['base_url']) === null ? 'mail.error.base_url' : null,
            'from' => self::isAddress($input['from']) ? null : 'install.error.email',
            'host' => !$hasServer || self::isHost($input['host']) ? null : 'mail.error.host',
            'port' => !$hasServer || $isPort ? null : 'mail.error.port',
            'encryption' => in_array($input['encryption'], MailSettings::ENCRYPTIONS, true) ? null : 'monitors.error.choice',
            'username' => self::isPlainText($input['username']) ? null : 'monitors.error.characters',
            'password' => self::isPlainText($password) ? null : 'monitors.error.characters',
        ]);
        if ($errors !== []) {
            return ['input' => $input, 'errors' => $errors, 'mail' => null];
        }

        $mail = !$hasServer ? new MailSettings($input['from']) : new MailSettings(
            $input['from'],
            $input['host'],
            (int) $input['port'],
            $input['encryption'],
            $input['username'],
            $input['username'] === '' ? '' : $password,
        );
        if ($mail->username !== '' && $password === '') {
            $isKept = $stored !== null && $stored->password !== '' && $stored->isSameServer($mail);
            if (!$isKept) {
                $hasOther = $stored !== null && $stored->password !== '';
                $error = $hasOther ? 'mail.error.password_again' : 'form.error.required';
                return ['input' => $input, 'errors' => ['password' => $error], 'mail' => null];
            }
            $mail = new MailSettings($mail->from, $mail->host, $mail->port, $mail->encryption, $mail->username, $stored->password);
        }

        return ['input' => $input, 'errors' => [], 'mail' => $mail];
    }

    /** Only plain ASCII addresses: PHPMailer would have to convert others, and not every server takes them. */
    public static function isAddress(string $address): bool
    {
        return strlen($address) <= self::MAX_LENGTH && filter_var($address, FILTER_VALIDATE_EMAIL) !== false;
    }

    /** @return string|null without a slash at the end, null when it is not valid */
    private static function baseUrl(string $input): ?string
    {
        try {
            $url = TargetUrl::parse($input);
        } catch (CheckFailure) {
            return null;
        }

        return str_contains($url->pathAndQuery, '?') ? null : rtrim((string) $url, '/');
    }

    /** PHPMailer reads more than a name from its host setting, such as "tls://a:587;b". */
    private static function isHost(string $host): bool
    {
        return filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false
            || filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) !== false;
    }

    private static function isPlainText(#[SensitiveParameter] string $value): bool
    {
        return strlen($value) <= self::MAX_LENGTH && mb_check_encoding($value, 'UTF-8')
            && preg_match('/[\x00-\x1f\x7f]/', $value) !== 1;
    }
}
