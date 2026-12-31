<?php

declare(strict_types=1);

namespace App\Checks;

use Closure;
use SensitiveParameter;

/** A website or any other address that answers over HTTP. */
final readonly class HttpType implements MonitorType
{
    public const int HEADER_ROWS = 5;

    /** Set by curl, or able to break the request. */
    private const array RESERVED_HEADERS = [
        'connection', 'content-length', 'expect', 'host', 'te', 'trailer', 'transfer-encoding', 'upgrade',
    ];

    public function __construct(
        private AddressGuard $guard,
        private CredentialStore $credentials,
        private string $userAgent,
    ) {}

    public function isPassive(): bool
    {
        return false;
    }

    public function isParallel(): bool
    {
        return true;
    }

    public function fixedTimeout(): ?int
    {
        return null;
    }

    public function defaults(): array
    {
        return [
            'url' => '',
            'method' => 'GET',
            'expected_statuses' => StatusCodes::DEFAULT,
            'is_following_redirects' => true,
            'header_names' => array_fill(0, self::HEADER_ROWS, ''),
        ];
    }

    public function toInput(array $monitor, #[SensitiveParameter] Credentials $stored): array
    {
        $settings = $monitor['settings'];

        return [
            'url' => $monitor['target'],
            'method' => $settings['method'],
            'expected_statuses' => $settings['expected_statuses'],
            'is_following_redirects' => $settings['is_following_redirects'],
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
     */
    public function validate(
        #[SensitiveParameter] array $post,
        #[SensitiveParameter] Credentials $stored,
        ?string $storedTarget,
    ): TypeInput {
        [$url, $urlError] = $this->url(self::withScheme(trim(FormInput::text($post, 'url'))));
        $input = [
            'url' => $url === null ? trim(FormInput::text($post, 'url')) : (string) $url,
            'method' => FormInput::text($post, 'method'),
            'expected_statuses' => trim(FormInput::text($post, 'expected_statuses')),
            'is_following_redirects' => FormInput::text($post, 'is_following_redirects') === '1',
            'header_names' => FormInput::rows($post, 'header_names', self::HEADER_ROWS, trim(...)),
        ];
        $statuses = StatusCodes::normalise($input['expected_statuses']);
        $isSameServer = $url !== null && $storedTarget !== null
            && $url->origin() === TargetUrl::parse($storedTarget)->origin();

        [$login, $loginErrors] = self::login(
            FormInput::text($post, 'username'),
            FormInput::text($post, 'password'),
            FormInput::text($post, 'is_login_removed') === '1',
            $stored,
            $isSameServer,
        );
        [$headers, $headerErrors] = self::headers(
            $input['header_names'],
            FormInput::rows($post, 'header_values', self::HEADER_ROWS, static fn (string $value): string => trim($value, " \t")),
            $stored->headers,
            $isSameServer,
        );

        return new TypeInput(
            $input,
            [
                'url' => $urlError,
                'method' => in_array($input['method'], HttpSettings::METHODS, true) ? null : 'monitors.error.choice',
                'expected_statuses' => $statuses === null ? 'monitors.error.expected_statuses' : null,
                ...$loginErrors,
                ...$headerErrors,
            ],
            $input['url'],
            [
                'method' => $input['method'],
                'expected_statuses' => (string) $statuses,
                'is_following_redirects' => $input['is_following_redirects'],
            ],
            $url->host ?? '',
            new Credentials($login['username'], $login['password'], $headers),
        );
    }

    public function host(array $monitor): string
    {
        return TargetUrl::parse($monitor['target'])->host;
    }

    /** @throws CheckFailure "credentials_unreadable", because a check without them would show a wrong result */
    public function create(array $monitor, Closure $addresses, int $maxSeconds, ?Keyword $keyword = null): HttpCheck
    {
        $credentials = $this->credentials->read($monitor) ?? throw new CheckFailure('credentials_unreadable');
        $settings = new HttpSettings(
            TargetUrl::parse($monitor['target']),
            $monitor['settings']['method'],
            $monitor['timeout_seconds'],
            $monitor['settings']['expected_statuses'],
            $monitor['settings']['is_following_redirects'],
            $credentials,
            $keyword,
        );

        return new HttpCheck($settings, $addresses, $this->userAgent, $maxSeconds);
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
                str_contains($username, ':'), !FormInput::isPlainText($username) => 'monitors.error.username',
                default => null,
            },
            'password' => match (true) {
                $password === '' => 'form.error.required',
                !FormInput::isPlainText($password) => 'monitors.error.characters',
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
                !FormInput::isPlainText($value) => 'monitors.error.characters',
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

    /** People type "example.org". */
    private static function withScheme(string $url): string
    {
        return $url === '' || str_contains($url, '://') ? $url : 'https://' . $url;
    }
}
