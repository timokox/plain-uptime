<?php

declare(strict_types=1);

namespace App\Checks;

use SensitiveParameter;

/** Everything about a monitor that is stored encrypted. */
final readonly class Credentials
{
    /** @param array<string, string> $headers name => value */
    public function __construct(
        #[SensitiveParameter] public ?string $username = null,
        #[SensitiveParameter] public ?string $password = null,
        #[SensitiveParameter] public array $headers = [],
    ) {}

    public function isEmpty(): bool
    {
        return $this->username === null && $this->headers === [];
    }

    public function toJson(): string
    {
        return json_encode(get_object_vars($this), JSON_THROW_ON_ERROR);
    }

    public static function fromJson(#[SensitiveParameter] string $json): self
    {
        return new self(...json_decode($json, true, flags: JSON_THROW_ON_ERROR));
    }
}
