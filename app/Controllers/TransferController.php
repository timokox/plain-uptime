<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Checks\CheckFailure;
use App\Checks\ImportedMonitor;
use App\Checks\MonitorExport;
use App\Checks\MonitorImport;
use App\Core\View;
use App\Repos\MonitorRepo;

/** Export of all monitors to a file, and import with a preview. */
final readonly class TransferController
{
    public function __construct(
        private View $view,
        private MonitorRepo $monitors,
        private MonitorExport $export,
        private MonitorImport $import,
        private int $now,
    ) {}

    /** @param array<string, string> $params */
    public function show(array $params): string
    {
        $count = $_GET['imported'] ?? null;

        return $this->page(is_string($count) && preg_match('/\A[0-9]{1,4}\z/', $count) === 1 ? (int) $count : null);
    }

    /** @param array<string, string> $params */
    public function download(array $params): string
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="monitors-' . gmdate('Y-m-d', $this->now) . '.json"');

        return $this->export->toJson($this->monitors->all());
    }

    /**
     * Shows what the file would do. Nothing is stored: the content travels in the form and is checked again.
     *
     * @param array<string, string> $params
     */
    public function preview(array $params): string
    {
        $upload = $_FILES['file'] ?? null;
        $file = is_array($upload) && is_string($upload['tmp_name'] ?? null) ? $upload['tmp_name'] : '';
        $status = is_array($upload) ? $upload['error'] ?? null : null;
        try {
            $json = match (true) {
                in_array($status, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) => throw new CheckFailure('too_large'),
                $status !== UPLOAD_ERR_OK, !is_uploaded_file($file) => throw new CheckFailure('upload'),
                filesize($file) > MonitorImport::MAX_BYTES => throw new CheckFailure('too_large'),
                default => (string) file_get_contents($file),
            };
            $imported = $this->import->read($json);
        } catch (CheckFailure $failure) {
            return $this->page(null, $failure->error);
        }

        return $this->view->render('transfer/preview', [
            'imported' => $imported,
            'newCount' => count(array_filter($imported, static fn (ImportedMonitor $monitor): bool => $monitor->isNew())),
            // Browsers send every line break in a form as two characters, which could push the file over the limit.
            // Between the values of valid JSON they have no meaning, and inside of a text they are not allowed.
            'json' => str_replace(["\r", "\n"], '', $json),
        ]);
    }

    /** @param array<string, string> $params */
    public function import(array $params): string
    {
        $json = $_POST['json'] ?? null;
        try {
            $count = $this->import->import(is_string($json) ? $json : '', $this->now);
        } catch (CheckFailure $failure) {
            return $this->page(null, $failure->error);
        }

        return redirect(url('/system/transfer', ['imported' => $count]));
    }

    private function page(?int $importedCount, ?string $error = null): string
    {
        if ($error !== null) {
            http_response_code(422);
        }

        return $this->view->render('transfer/index', [
            'hasMonitors' => $this->monitors->all() !== [],
            'importedCount' => $importedCount,
            'error' => $error,
            'maxMonitors' => MonitorImport::MAX_MONITORS,
        ]);
    }
}
