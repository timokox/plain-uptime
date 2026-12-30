<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\HttpException;
use App\Core\Migrator;
use App\Core\View;
use Throwable;

/** Brings the database up to date after new files have been uploaded. */
final class UpdateController
{
    public function __construct(
        private readonly View $view,
        private readonly Migrator $migrator,
        private readonly int $now,
    ) {}

    /** @param array<string, string> $params */
    public function show(array $params): string
    {
        return $this->page(isFailed: false);
    }

    /** @param array<string, string> $params */
    public function run(array $params): string
    {
        // Closing the browser must not stop a migration halfway.
        ignore_user_abort(true);
        try {
            $this->migrator->run($this->now);
        } catch (HttpException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            error_log('Update failed: ' . $exception);
            http_response_code(500);

            return $this->page(isFailed: true);
        }

        return redirect(url('/update'));
    }

    private function page(bool $isFailed): string
    {
        return $this->view->render('update', [
            'pending' => $this->migrator->pending(),
            'isFailed' => $isFailed,
        ]);
    }
}
