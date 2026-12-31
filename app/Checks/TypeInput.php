<?php

declare(strict_types=1);

namespace App\Checks;

use SensitiveParameter;

/** The part of the form that depends on the type, after validation. */
final readonly class TypeInput
{
    /**
     * @param array<string, mixed> $input for showing the form again, without secrets
     * @param array<string, ?string> $errors field => translation key, null when the field is fine
     * @param string $target only meaningful without errors, as are settings and credentials
     * @param array<string, mixed> $settings
     * @param string $suggestedName for a monitor without a name of its own
     */
    public function __construct(
        public array $input,
        public array $errors,
        public string $target,
        public array $settings,
        public string $suggestedName,
        #[SensitiveParameter] public Credentials $credentials = new Credentials(),
    ) {}
}
