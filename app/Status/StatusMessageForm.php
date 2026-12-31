<?php

declare(strict_types=1);

namespace App\Status;

use App\Checks\FormInput;
use App\Repos\StatusMessageRepo;

/** Validation of a message for a status page and of its updates. */
final class StatusMessageForm
{
    private const int MAX_TITLE_LENGTH = 150;
    private const int MAX_BODY_LENGTH = 3000;

    /**
     * @param array<string, mixed> $post
     * @param bool $isNew updates have no title of their own
     * @return array{input: array{title: string, stage: string, body: string}, errors: array<string, string>}
     */
    public static function validate(array $post, bool $isNew): array
    {
        $input = [
            'title' => trim(FormInput::text($post, 'title')),
            'stage' => FormInput::text($post, 'stage'),
            'body' => trim(str_replace(["\r\n", "\r"], "\n", FormInput::text($post, 'body'))),
        ];

        return ['input' => $input, 'errors' => array_filter([
            'title' => match (true) {
                !$isNew => null,
                $input['title'] === '' => 'form.error.required',
                mb_strlen($input['title']) > self::MAX_TITLE_LENGTH, !FormInput::isPlainText($input['title']) => 'status_messages.error.title',
                default => null,
            },
            'stage' => in_array($input['stage'], StatusMessageRepo::STAGES, true) ? null : 'status_messages.error.stage',
            'body' => match (true) {
                $input['body'] === '' => 'form.error.required',
                !self::isText($input['body']) => 'status_messages.error.body',
                default => null,
            },
        ])];
    }

    private static function isText(string $text): bool
    {
        return mb_check_encoding($text, 'UTF-8')
            && mb_strlen($text) <= self::MAX_BODY_LENGTH
            && preg_match('/[\x00-\x08\x0b-\x1f\x7f]/', $text) !== 1;
    }
}
