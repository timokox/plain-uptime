<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\HttpException;
use App\Core\View;
use App\Notify\ChannelForm;
use App\Repos\StatusMessageRepo;
use App\Repos\StatusPageRepo;
use App\Status\PageCache;
use App\Status\StatusMessageForm;

/** Pages to write messages for a status page, to add updates and to delete them. */
final class StatusMessageController
{
    private const array NOTICES = ['created', 'updated'];

    public function __construct(
        private readonly View $view,
        private readonly StatusPageRepo $pages,
        private readonly StatusMessageRepo $messages,
        private readonly PageCache $cache,
        private readonly int $now,
    ) {}

    /** @param array<string, string> $params */
    public function showNew(array $params): string
    {
        return $this->formPage($this->page($params), null, StatusMessageRepo::STAGE_INVESTIGATING);
    }

    /** @param array<string, string> $params */
    public function create(array $params): string
    {
        $page = $this->page($params);
        ['input' => $input, 'errors' => $errors] = StatusMessageForm::validate($_POST, isNew: true);
        if ($errors !== []) {
            return $this->formPage($page, null, $input['stage'], $input, $errors);
        }
        $id = $this->messages->create($page['id'], $input['title'], $input['stage'], $input['body'], $this->now);
        $this->cache->forget($page['id']);

        return redirect(url("/status-pages/{$page['id']}/messages/{$id}", ['notice' => 'created']));
    }

    /** @param array<string, string> $params */
    public function show(array $params): string
    {
        $page = $this->page($params);
        $message = $this->message($page, $params);

        return $this->formPage($page, $message, $message['updates'][0]['stage']);
    }

    /** @param array<string, string> $params */
    public function addUpdate(array $params): string
    {
        $page = $this->page($params);
        $message = $this->message($page, $params);
        ['input' => $input, 'errors' => $errors] = StatusMessageForm::validate($_POST, isNew: false);
        if ($errors !== []) {
            return $this->formPage($page, $message, $input['stage'], $input, $errors);
        }
        $this->messages->addUpdate($page['id'], $message['id'], $input['stage'], $input['body'], $this->now);
        $this->cache->forget($page['id']);

        return redirect(url("/status-pages/{$page['id']}/messages/{$message['id']}", ['notice' => 'updated']));
    }

    /** @param array<string, string> $params */
    public function showDelete(array $params): string
    {
        $page = $this->page($params);

        return $this->view->render('status-pages/message-delete', ['page' => $page, 'message' => $this->message($page, $params)]);
    }

    /** @param array<string, string> $params */
    public function delete(array $params): string
    {
        $page = $this->page($params);
        $this->messages->delete($page['id'], $this->message($page, $params)['id']);
        $this->cache->forget($page['id']);

        return redirect(url("/status-pages/{$page['id']}", ['notice' => 'message_deleted']));
    }

    /**
     * @param array<string, mixed> $page
     * @param array<string, mixed>|null $message null for a new one
     * @param array<string, string> $input see StatusMessageForm
     * @param array<string, string> $errors field => translation key
     */
    private function formPage(array $page, ?array $message, string $stage, array $input = [], array $errors = []): string
    {
        if ($errors !== []) {
            http_response_code(422);
        }
        $notice = $_GET['notice'] ?? null;

        return $this->view->render('status-pages/message', [
            'page' => $page,
            'message' => $message,
            'input' => [...['title' => '', 'body' => ''], ...$input, 'stage' => $stage],
            'errors' => $errors,
            'stages' => StatusMessageRepo::STAGES,
            'notice' => in_array($notice, self::NOTICES, true) ? $notice : null,
        ]);
    }

    /**
     * @param array<string, string> $params
     * @return array<string, mixed>
     */
    private function page(array $params): array
    {
        $ids = ChannelForm::ids([$params['id']]);

        return ($ids === [] ? null : $this->pages->find($ids[0])) ?? throw new HttpException(404);
    }

    /**
     * @param array<string, mixed> $page
     * @param array<string, string> $params
     * @return array<string, mixed>
     */
    private function message(array $page, array $params): array
    {
        $ids = ChannelForm::ids([$params['message']]);

        return ($ids === [] ? null : $this->messages->find($page['id'], $ids[0])) ?? throw new HttpException(404);
    }
}
