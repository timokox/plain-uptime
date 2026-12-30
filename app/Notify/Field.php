<?php

declare(strict_types=1);

namespace App\Notify;

/** One field in the form of a channel. Its label and hint are below channels.field in the language files. */
final readonly class Field
{
    public function __construct(
        public string $name,
        /** type attribute of the input element */
        public string $type = 'text',
        public bool $isRequired = true,
        /** Never sent back to the browser. */
        public bool $isSecret = false,
    ) {}
}
