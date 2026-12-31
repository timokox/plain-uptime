<?php

declare(strict_types=1);

namespace App\Checks;

use SensitiveParameter;

/** Validation of the form for HTTP monitors. */
final readonly class MonitorForm
{
    public const array INTERVALS = [60, 120, 300, 600, 900, 1800, 3600, 21600, 43200, 86400];
    /** 0: no reminders during a lasting outage. */
    public const array REMINDERS = [0, 900, 1800, 3600, 10800, 21600, 43200, 86400];
    /** A check started by a web request has to finish within the time limit of the host. */
    public const int MAX_TIMEOUT = 20;
    public const int MAX_CONFIRMATIONS = 10;
    public const int HEADER_ROWS = 5;

    private const int MAX_NAME_LENGTH = 100;
    private const int MAX_CREDENTIAL_LENGTH = 1000;
    /** Set by curl, or able to break the request. */
    private const array RESERVED_HEADERS = [
        'connection', 'content-length', 'expect', 'host', 'te', 'trailer', 'transfer-encoding', 'upgrade',
    ];

    public function __construct(private AddressGuard $guard)
    {
    }

    /** @return array<string, mixed> input of an empty form */
    public static function defaults(): array
    {
        return [
            'name' => '',
            'group' => '',
            'url' => '',
            'method' => 'GET',
            'interval' => '300',
            'timeout' => '10',
            'expected_statuses' => StatusCodes::DEFAULT,
            'is_following_redirects' => true,
            'confirm_failures' => '2',
            'reminder' => '0',
            'header_names' => array_fill(0, self::HEADER_ROWS, ''),
        ];
    }

    /**
     * @param array<string, mixed> $monitor
     * @return array<string, mixed> input of the form for an existing monitor, without any secret
     */
    public static function fromMonitor(array $monitor, #[SensitiveParameter] Credentials $stored): array
    {
        $settings = $monitor['settings'];

        return [
            'name' => $monitor['name'],
            'group' => $monitor['group_name'],
            'url' => $monitor['target'],
            'method' => $settings['method'],
            'interval' => (string) $monitor['interval_seconds'],
            'timeout' => (string) $monitor['timeout_seconds'],
            'expected_statuses' => $settings['expected_statuses'],
            'is_following_redirects' => $settings['is_following_redirects'],
            'confirm_failures' => (string) $monitor['confirm_failures'],
            'reminder' => (string) ($monitor['reminder_seconds'] ?? 0),
            'header_names' => array_pad(
                array_map(strval(...), array_keys($stored->headers)),
                self::HEADER_ROWS,
                '',
            ),
        ];
    }

    /**
     * Empty secrets keep what is stored, but only as long as they go to the same server. Otherwise
     * somebody at an open browser could send them to a server of their own.
     *
     * @param array<string, mixed> $post
     * @param Credentials $stored of the monitor before the change
     * @param string|null $storedTarget address of the monitor before the change
     * @return array{input: array<string, mixed>, errors: array<string, string>, credentials: Credentials}
     *         input: for showing the form again, without secrets; errors: field => translation key
     */
    public function validate(
        #[SensitiveParameter] array $post,
        #[SensitiveParameter] Credentials $stored = new Credentials(),
        ?string $storedTarget = null,
    ): array {
        $text = static fn (string $field): string => self::text($post[$field] ?? null);
        $input = [
            'name' => trim($text('name')),
            'group' => trim($text('group')),
            'url' => self::withScheme(trim($text('url'))),
            'method' => $text('method'),
            'interval' => $text('interval'),
            'timeout' => trim($text('timeout')),
            'expected_statuses' => trim($text('expected_statuses')),
            'is_following_redirects' => $text('is_following_redirects') === '1',
            'confirm_failures' => trim($text('confirm_failures')),
            'reminder' => $text('reminder'),
            'header_names' => self::rows($post, 'header_names', trim(...)),
        ];

        [$url, $urlError] = $this->url($input['url']);
        if ($url !== null) {
            $input['url'] = (string) $url;
            // The address alone is enough to start.
            $input['name'] = $input['name'] === '' ? mb_substr($url->host, 0, self::MAX_NAME_LENGTH) : $input['name'];
        }
        $isSameServer = $url !== null && $storedTarget !== null
            && $url->origin() === TargetUrl::parse($storedTarget)->origin();

        [$login, $loginErrors] = self::login(
            $text('username'),
            $text('password'),
            $text('is_login_removed') === '1',
            $stored,
            $isSameServer,
        );
        [$headers, $headerErrors] = self::headers(
            $input['header_names'],
            self::rows($post, 'header_values', static fn (string $value): string => trim($value, " \t")),
            $stored->headers,
            $isSameServer,
        );

        return [
            'input' => $input,
            'errors' => array_filter([
                'name' => self::nameError($input['name']),
                'group' => self::nameError($input['group']),
                'url' => $urlError,
                'method' => in_array($input['method'], HttpSettings::METHODS, true) ? null : 'monitors.error.choice',
                'interval' => self::isNumberIn($input['interval'], self::INTERVALS) ? null : 'monitors.error.choice',
                'timeout' => self::isNumberIn($input['timeout'], range(1, self::MAX_TIMEOUT))
                    ? null : 'monitors.error.timeout',
                'confirm_failures' => self::isNumberIn($input['confirm_failures'], range(1, self::MAX_CONFIRMATIONS))
                    ? null : 'monitors.error.confirm_failures',
                'reminder' => self::isNumberIn($input['reminder'], self::REMINDERS) ? null : 'monitors.error.choice',
                'expected_statuses' => StatusCodes::normalise($input['expected_statuses']) === null
                    ? 'monitors.error.expected_statuses' : null,
                ...$loginErrors,
                ...$headerErrors,
            ]),
            'credentials' => new Credentials($login['username'], $login['password'], $headers),
        ];
    }

    /**
     * @param array<string, mixed> $input validated input
     * @return array<string, mixed> values for MonitorRepo
     */
    public static function toValues(array $input, ?string $encryptedCredentials): array
    {
        return [
            'name' => $input['name'],
            'group_name' => $input['group'],
            'target' => $input['url'],
            'interval_seconds' => (int) $input['interval'],
            'timeout_seconds' => (int) $input['timeout'],
            'confirm_failures' => (int) $input['confirm_failures'],
            'reminder_seconds' => (int) $input['reminder'] ?: null,
            'settings' => [
                'method' => $input['method'],
                'expected_statuses' => (string) StatusCodes::normalise($input['expected_statuses']),
                'is_following_redirects' => $input['is_following_redirects'],
                ...($encryptedCredentials === null ? [] : ['credentials' => $encryptedCredentials]),
            ],
        ];
    }

    /** @return array{?TargetUrl, ?string} */
    private function url(string $input): array
    {
        if ($input === '') {
            return [null, 'form.error.required'];
        }
        try {
            $url = TargetUrl::parse($input);
        } catch (CheckFailure $failure) {
            return [null, "monitors.error.{$failure->error}"];
        }
        // Host names are looked up with every check, because their addresses can change.
        $isBlocked = $url->isIpAddress() && !$this->guard->isPrivateAllowed && !AddressGuard::isPublic($url->host);

        return $isBlocked ? [null, 'monitors.error.blocked_address'] : [$url, null];
    }

    /** @return array{array{username: ?string, password: ?string}, array<string, string>} */
    private static function login(
        #[SensitiveParameter] string $username,
        #[SensitiveParameter] string $password,
        bool $isRemoved,
        #[SensitiveParameter] Credentials $stored,
        bool $isSameServer,
    ): array {
        $none = ['username' => null, 'password' => null];
        if ($username === '' && $password === '') {
            return match (true) {
                $isRemoved, $stored->username === null => [$none, []],
                !$isSameServer => [$none, ['username' => 'monitors.error.enter_again']],
                default => [['username' => $stored->username, 'password' => $stored->password], []],
            };
        }

        $errors = array_filter([
            'username' => match (true) {
                $username === '' => 'form.error.required',
                // The colon separates name and password in the request.
                str_contains($username, ':'), !self::isPlainText($username) => 'monitors.error.username',
                default => null,
            },
            'password' => match (true) {
                $password === '' => 'form.error.required',
                !self::isPlainText($password) => 'monitors.error.characters',
                default => null,
            },
        ]);

        return [$errors === [] ? ['username' => $username, 'password' => $password] : $none, $errors];
    }

    /**
     * @param list<string> $names
     * @param list<string> $values
     * @param array<string, string> $stored
     * @return array{array<string, string>, array<string, string>} headers and errors, such as "header_1"
     */
    private static function headers(
        array $names,
        #[SensitiveParameter] array $values,
        #[SensitiveParameter] array $stored,
        bool $isSameServer,
    ): array {
        $storedValues = array_change_key_case($stored);
        $headers = [];
        $errors = [];
        $seen = [];
        foreach ($names as $row => $name) {
            $value = $values[$row];
            if ($name === '' && $value === '') {
                continue;
            }
            $lowerName = strtolower($name);
            $isStored = array_key_exists($lowerName, $storedValues);
            $error = match (true) {
                preg_match('/\A[A-Za-z0-9!#$%&\'*+.^_`|~-]{1,100}\z/', $name) !== 1 => 'monitors.error.header_name',
                in_array($lowerName, self::RESERVED_HEADERS, true) => 'monitors.error.header_reserved',
                in_array($lowerName, $seen, true) => 'monitors.error.header_twice',
                $value === '' && $isStored && !$isSameServer => 'monitors.error.enter_again',
                $value === '' && !$isStored => 'monitors.error.header_value',
                !self::isPlainText($value) => 'monitors.error.characters',
                default => null,
            };
            $seen[] = $lowerName;
            if ($error !== null) {
                $errors["header_{$row}"] = $error;
                continue;
            }
            $headers[$name] = $value === '' ? $storedValues[$lowerName] : $value;
        }

        return [$headers, $errors];
    }

    private static function nameError(string $name): ?string
    {
        return match (true) {
            !self::isPlainText($name), mb_strlen($name) > self::MAX_NAME_LENGTH => 'monitors.error.name',
            default => null,
        };
    }

    /** Line breaks would add headers to the request. */
    private static function isPlainText(string $value): bool
    {
        return strlen($value) <= self::MAX_CREDENTIAL_LENGTH
            && mb_check_encoding($value, 'UTF-8')
            && preg_match('/[\x00-\x1f\x7f]/', $value) !== 1;
    }

    /** @param list<int> $allowed */
    private static function isNumberIn(string $value, array $allowed): bool
    {
        return in_array($value, array_map(strval(...), $allowed), true);
    }

    /**
     * @param array<string, mixed> $post
     * @param callable(string): string $clean
     * @return list<string> always HEADER_ROWS entries
     */
    private static function rows(array $post, string $field, callable $clean): array
    {
        $values = is_array($post[$field] ?? null) ? $post[$field] : [];

        return array_map(
            static fn (int $row): string => $clean(self::text($values[$row] ?? null)),
            range(0, self::HEADER_ROWS - 1),
        );
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    /** People type "example.org". */
    private static function withScheme(string $url): string
    {
        return $url === '' || str_contains($url, '://') ? $url : 'https://' . $url;
    }
}
