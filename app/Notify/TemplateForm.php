<?php

declare(strict_types=1);

namespace App\Notify;

/** Validation of the form with a channel's own texts, such as ['down' => ['subject' => '…', 'body' => '…']]. */
final class TemplateForm
{
    public const array PARTS = ['subject', 'body'];

    private const int MAX_SUBJECT_LENGTH = 200;
    private const int MAX_BODY_LENGTH = 2000;

    /**
     * @param array<string, mixed> $post
     * @return array{templates: array<string, array<string, string>>, errors: array<string, string>}
     *         templates: without empty texts, for which the standard text applies; errors: such as "down_body"
     */
    public static function validate(array $post): array
    {
        $templates = [];
        $errors = [];
        foreach (MessageFactory::TEXTS as $name) {
            foreach (self::PARTS as $part) {
                $value = $post["{$name}_{$part}"] ?? null;
                $text = is_string($value) ? trim(str_replace(["\r\n", "\r"], "\n", $value)) : '';
                if ($text === '') {
                    continue;
                }
                $templates[$name][$part] = $text;
                if (!self::isValid($part, $text)) {
                    $errors["{$name}_{$part}"] = "templates.error.{$part}";
                }
            }
        }

        return ['templates' => $templates, 'errors' => $errors];
    }

    private static function isValid(string $part, string $text): bool
    {
        return $part === 'subject'
            ? ChannelForm::isPlainText($text) && mb_strlen($text) <= self::MAX_SUBJECT_LENGTH
            : ChannelForm::isPlainText(str_replace("\n", ' ', $text)) && mb_strlen($text) <= self::MAX_BODY_LENGTH;
    }
}
