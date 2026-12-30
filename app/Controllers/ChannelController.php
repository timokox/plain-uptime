<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\HttpException;
use App\Core\View;
use App\Install\InstallForm;
use App\Notify\ChannelForm;
use App\Notify\ChannelRegistry;
use App\Notify\ChannelStore;
use App\Notify\MailStore;
use App\Notify\TestMessage;
use App\Repos\ChannelRepo;
use App\Repos\MonitorRepo;
use DateTimeZone;

/** Pages to list, create, change, test and delete notification channels. */
final class ChannelController
{
    private const array NOTICES = ['created', 'changed', 'deleted', 'mail', 'templates'];

    /** @param array<string, mixed> $user the logged-in user */
    public function __construct(
        private readonly View $view,
        private readonly ChannelRepo $channels,
        private readonly MonitorRepo $monitors,
        private readonly ChannelRegistry $registry,
        private readonly ChannelStore $store,
        private readonly MailStore $mail,
        private readonly TestMessage $test,
        private readonly array $user,
        private readonly int $now,
    ) {}

    /** @param array<string, string> $params */
    public function index(array $params): string
    {
        $channels = array_map(fn (array $channel): array => [
            ...$channel,
            'destination' => $this->destination($channel),
        ], $this->channels->all());

        return $this->view->render('channels/index', [
            'channels' => $channels,
            'types' => $this->registry->types(),
            'isMailMissing' => $this->mail->read() === null && in_array('email', array_column($channels, 'type'), true),
            'notice' => self::notice(),
        ]);
    }

    /** @param array<string, string> $params */
    public function showNew(array $params): string
    {
        // Everything is switched on, because a forgotten checkbox would mean no alarm.
        return $this->formPage(self::type($this->registry, $_GET['type'] ?? null), [
            'name' => '',
            'locale' => $this->user['locale'],
            'timezone' => $this->user['timezone'],
            'is_enabled' => true,
            'is_default' => true,
            'monitors' => array_column($this->monitors->all(), 'id'),
        ]);
    }

    /** @param array<string, string> $params */
    public function create(array $params): string
    {
        $type = self::type($this->registry, $_POST['type'] ?? null);
        ['input' => $input, 'errors' => $errors, 'settings' => $settings] = ChannelForm::validate(
            $this->registry->get($type),
            $_POST,
        );
        if ($errors !== []) {
            return $this->formPage($type, $input, $errors);
        }
        $id = $this->channels->create($type, $this->values($input, $settings), $this->monitorIds($input), $this->now);

        return redirect(url("/channels/{$id}", ['notice' => 'created']));
    }

    /** @param array<string, string> $params */
    public function show(array $params): string
    {
        $channel = $this->channel($params);
        $settings = $this->store->read($channel);
        $visible = [];
        foreach ($this->registry->get($channel['type'])->fields() as $field) {
            if (!$field->isSecret) {
                $visible[$field->name] = $settings[$field->name] ?? '';
            }
        }

        return $this->formPage($channel['type'], [
            'name' => $channel['name'],
            'locale' => $channel['locale'],
            'timezone' => $channel['timezone'],
            'is_enabled' => $channel['is_enabled'] === 1,
            'is_default' => $channel['is_default'] === 1,
            'monitors' => $this->channels->monitorIds($channel['id']),
            ...$visible,
        ], [], $channel, $settings);
    }

    /** @param array<string, string> $params */
    public function update(array $params): string
    {
        $channel = $this->channel($params);
        $stored = $this->store->read($channel);
        ['input' => $input, 'errors' => $errors, 'settings' => $settings] = ChannelForm::validate(
            $this->registry->get($channel['type']),
            $_POST,
            $stored,
        );
        if ($errors !== []) {
            return $this->formPage($channel['type'], $input, $errors, $channel, $stored);
        }
        $this->channels->update($channel['id'], $this->values($input, $settings), $this->monitorIds($input));

        return redirect(url("/channels/{$channel['id']}", ['notice' => 'changed']));
    }

    /** @param array<string, string> $params */
    public function test(array $params): string
    {
        $channel = $this->channel($params);
        $this->test->send($channel, $this->now);

        return redirect(url("/channels/{$channel['id']}"));
    }

    /** @param array<string, string> $params */
    public function showDelete(array $params): string
    {
        return $this->view->render('channels/delete', ['channel' => $this->channel($params)]);
    }

    /** @param array<string, string> $params */
    public function delete(array $params): string
    {
        $this->channels->delete($this->channel($params)['id']);

        return redirect(url('/channels', ['notice' => 'deleted']));
    }

    /**
     * @param array<string, mixed> $input see ChannelForm
     * @param array<string, string> $errors field => translation key
     * @param array<string, mixed>|null $channel null for a new one
     * @param array<string, string>|null $stored null when there is no channel yet or its settings cannot be read
     */
    private function formPage(
        string $type,
        array $input,
        array $errors = [],
        ?array $channel = null,
        ?array $stored = null,
    ): string {
        if ($errors !== []) {
            http_response_code(422);
        }

        return $this->view->render('channels/form', [
            'type' => $type,
            'fields' => $this->registry->get($type)->fields(),
            'input' => $input,
            'errors' => $errors,
            'channel' => $channel,
            'storedFields' => array_keys(array_filter($stored ?? [], static fn (string $value): bool => $value !== '')),
            'destination' => $channel === null ? null : $this->destination($channel),
            'isUnreadable' => $channel !== null && $stored === null,
            'isMailMissing' => $type === 'email' && $this->mail->read() === null,
            'monitors' => array_column($this->monitors->all(), 'name', 'id'),
            'languages' => InstallForm::LANGUAGES,
            'timezones' => DateTimeZone::listIdentifiers(),
            'test' => $channel === null ? null : $this->test->takeResult($channel['id']),
            'notice' => self::notice(),
        ]);
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, string> $settings
     * @return array<string, scalar> values for ChannelRepo
     */
    private function values(array $input, array $settings): array
    {
        return [
            'name' => $input['name'],
            'settings_enc' => $this->store->encrypt($settings),
            'locale' => $input['locale'],
            'timezone' => $input['timezone'],
            'is_enabled' => (int) $input['is_enabled'],
            'is_default' => (int) $input['is_default'],
        ];
    }

    /**
     * Leaves out monitors that were deleted while the form was open.
     *
     * @param array<string, mixed> $input
     * @return list<int>
     */
    private function monitorIds(array $input): array
    {
        return array_values(array_intersect(array_column($this->monitors->all(), 'id'), $input['monitors']));
    }

    /**
     * @param array<string, mixed> $channel
     * @return string|null null when the settings cannot be read
     */
    private function destination(array $channel): ?string
    {
        $settings = $this->store->read($channel);

        return $settings === null ? null : $this->registry->get($channel['type'])->describe($settings);
    }

    private static function type(ChannelRegistry $registry, mixed $type): string
    {
        return is_string($type) && $registry->has($type) ? $type : throw new HttpException(404);
    }

    /**
     * @param array<string, string> $params
     * @return array<string, mixed>
     */
    private function channel(array $params): array
    {
        $ids = ChannelForm::ids([$params['id']]);

        return ($ids === [] ? null : $this->channels->find($ids[0])) ?? throw new HttpException(404);
    }

    private static function notice(): ?string
    {
        $notice = $_GET['notice'] ?? null;

        return in_array($notice, self::NOTICES, true) ? $notice : null;
    }
}
