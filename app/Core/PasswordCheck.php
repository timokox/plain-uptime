<?php

declare(strict_types=1);

namespace App\Core;

use SensitiveParameter;

/** Asks the logged-in user for the password again before something important changes. */
final readonly class PasswordCheck
{
    /** @param array<string, mixed> $user the logged-in user */
    public function __construct(
        private Auth $auth,
        private LoginThrottle $throttle,
        private array $user,
        private int $now,
    ) {}

    /** @return array<string, string> field => translation key, empty when it is the current password */
    public function errors(string $field, #[SensitiveParameter] string $password): array
    {
        // Somebody at an unlocked computer must not be able to guess without limit.
        $limits = $this->throttle->passwordChangeLimits($this->user['id']);
        if ($this->throttle->reserve($limits, $this->now) !== null) {
            return [$field => 'profile.error.locked'];
        }
        if (!$this->auth->isPasswordCorrect($this->user, $password)) {
            return [$field => 'profile.error.current_password'];
        }
        $this->throttle->clear($limits);

        return [];
    }
}
