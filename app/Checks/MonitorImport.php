<?php

declare(strict_types=1);

namespace App\Checks;

use App\Core\Db;
use App\Repos\ChannelRepo;
use App\Repos\MonitorRepo;

/** Reads the file of MonitorExport and creates its monitors. The rules are those of the form. */
final readonly class MonitorImport
{
    public const int MAX_BYTES = 1_000_000;
    public const int MAX_MONITORS = 500;

    /** Settings that make two checks of one target different ones. */
    private const array IDENTITY = ['keyword', 'keyword_mode', 'record_type'];
    private const int MAX_SHOWN_LENGTH = 200;

    public function __construct(
        private Db $db,
        private MonitorRepo $monitors,
        private ChannelRepo $channels,
        private MonitorTypes $types,
    ) {}

    /**
     * @return list<ImportedMonitor>
     * @throws CheckFailure when it is no such file, with the last part of a key below "transfer.error"
     */
    public function read(string $json): array
    {
        if (strlen($json) > self::MAX_BYTES) {
            throw new CheckFailure('too_large');
        }
        // Editors on Windows may put a byte order mark in front.
        $file = json_decode(preg_replace('/\A\xEF\xBB\xBF/', '', $json), true);
        $entries = is_array($file) ? $file['monitors'] ?? null : null;
        if (!is_array($entries) || ($file['format'] ?? null) !== MonitorExport::FORMAT) {
            throw new CheckFailure('format');
        }
        if (($file['version'] ?? null) !== MonitorExport::VERSION) {
            throw new CheckFailure('version');
        }
        if ($entries === []) {
            throw new CheckFailure('empty');
        }
        if (count($entries) > self::MAX_MONITORS) {
            throw new CheckFailure('too_many');
        }

        $known = array_map(self::identity(...), $this->monitors->all());
        $imported = [];
        foreach ($entries as $entry) {
            $monitor = $this->monitor(is_array($entry) ? $entry : [], $known);
            if ($monitor->isNew()) {
                $known[] = self::identity(['type' => $monitor->type, ...$monitor->values]);
            }
            $imported[] = $monitor;
        }

        return $imported;
    }

    /**
     * Creates the new ones among them, all or none. They use the channels that are preselected in the form.
     *
     * @return int number of new monitors
     * @throws CheckFailure see read()
     */
    public function import(string $json, int $now): int
    {
        // Read inside the transaction, so that sending the form twice does not create everything twice.
        return $this->db->transaction(function () use ($json, $now): int {
            $ids = [];
            foreach ($this->read($json) as $monitor) {
                if (!$monitor->isNew()) {
                    continue;
                }
                $token = $this->types->get($monitor->type)->isPassive() ? Heartbeats::newToken() : null;
                $id = $this->monitors->create($monitor->type, $monitor->values, $now, $now, $token);
                if ($monitor->isPaused || $monitor->isWithoutCredentials) {
                    $this->monitors->pause($id, $now);
                }
                $ids[] = $id;
            }
            $this->channels->addDefaultsTo($ids);

            return count($ids);
        });
    }

    /**
     * @param array<mixed> $entry
     * @param list<string> $known see identity()
     */
    private function monitor(array $entry, array $known): ImportedMonitor
    {
        $type = $entry['type'] ?? null;
        if (!is_string($type) || !$this->types->has($type)) {
            return new ImportedMonitor('', self::shown($entry['name'] ?? ''), '', ['type' => 'transfer.error.type']);
        }

        $form = new MonitorForm($this->types->get($type));
        $defaults = $form->defaults();
        // Only fields of the export count. A file must not bring a login that the preview does not show.
        unset($defaults['header_names']);
        $post = array_map(self::toText(...), [...$defaults, ...array_intersect_key($entry, $defaults)]);
        ['input' => $input, 'errors' => $errors, 'values' => $values] = $form->validate($post);
        $target = $values['target'] === '' || $errors !== []
            ? (string) ($input['url'] ?? $input['host'] ?? $input['domain'] ?? '')
            : $values['target'];

        return new ImportedMonitor(
            $type,
            // A name made from a broken target would only be confusing.
            self::shown($errors === [] ? $input['name'] : $post['name']),
            self::shown($target),
            $errors,
            $values,
            $errors === [] && in_array(self::identity(['type' => $type, ...$values]), $known, true),
            ($entry['is_paused'] ?? false) === true,
            ($entry['has_credentials'] ?? false) === true,
        );
    }

    /** Values as the form would send them. Anything else becomes empty and fails there. */
    private static function toText(mixed $value): string
    {
        return match (true) {
            is_string($value) => $value,
            is_int($value) => (string) $value,
            $value === true => '1',
            default => '',
        };
    }

    private static function shown(mixed $text): string
    {
        return is_string($text) ? mb_strimwidth(mb_scrub($text), 0, self::MAX_SHOWN_LENGTH, '…') : '';
    }

    /** @param array<string, mixed> $monitor type and the values for MonitorRepo */
    private static function identity(array $monitor): string
    {
        return json_encode([
            $monitor['type'],
            mb_strtolower($monitor['name']),
            $monitor['target'],
            array_values(array_intersect_key($monitor['settings'], array_flip(self::IDENTITY))),
        ], JSON_THROW_ON_ERROR);
    }
}
