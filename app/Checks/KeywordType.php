<?php

declare(strict_types=1);

namespace App\Checks;

use Closure;
use SensitiveParameter;

/** Like HttpType, and the answer has to contain a text or must not contain it. */
final readonly class KeywordType implements MonitorType
{
    /** HEAD gets no text to search. */
    public const array METHODS = ['GET', 'POST'];
    public const array MODES = ['present', 'absent'];

    private const int MAX_LENGTH = 200;

    public function __construct(private HttpType $http)
    {
    }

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
        return [...$this->http->defaults(), 'keyword' => '', 'keyword_mode' => self::MODES[0], 'is_case_sensitive' => false];
    }

    public function toInput(array $monitor, #[SensitiveParameter] Credentials $stored): array
    {
        $settings = $monitor['settings'];

        return [
            ...$this->http->toInput($monitor, $stored),
            'keyword' => $settings['keyword'],
            'keyword_mode' => $settings['keyword_mode'],
            'is_case_sensitive' => $settings['is_case_sensitive'],
        ];
    }

    public function validate(
        #[SensitiveParameter] array $post,
        #[SensitiveParameter] Credentials $stored,
        ?string $storedTarget,
    ): TypeInput {
        $http = $this->http->validate($post, $stored, $storedTarget);
        $own = [
            'keyword' => trim(FormInput::text($post, 'keyword')),
            'keyword_mode' => FormInput::text($post, 'keyword_mode'),
            'is_case_sensitive' => FormInput::text($post, 'is_case_sensitive') === '1',
        ];
        $isMethod = in_array($http->input['method'], self::METHODS, true);

        return new TypeInput(
            [...$http->input, ...$own],
            [
                ...$http->errors,
                'keyword' => match (true) {
                    $own['keyword'] === '' => 'form.error.required',
                    !FormInput::isPlainText($own['keyword']), mb_strlen($own['keyword']) > self::MAX_LENGTH => 'monitors.error.keyword',
                    default => null,
                },
                'keyword_mode' => in_array($own['keyword_mode'], self::MODES, true) ? null : 'monitors.error.choice',
                'method' => $isMethod ? null : 'monitors.error.choice',
            ],
            $http->target,
            [...$http->settings, ...$own],
            $http->suggestedName,
            $http->credentials,
        );
    }

    public function host(array $monitor): string
    {
        return $this->http->host($monitor);
    }

    public function create(array $monitor, Closure $addresses, int $maxSeconds): HttpCheck
    {
        $settings = $monitor['settings'];

        return $this->http->create($monitor, $addresses, $maxSeconds, new Keyword(
            $settings['keyword'],
            $settings['keyword_mode'] === 'present',
            $settings['is_case_sensitive'],
        ));
    }
}
