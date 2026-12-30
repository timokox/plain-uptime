<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\HttpException;
use App\Core\View;
use App\Notify\ChannelForm;
use App\Notify\MessageFactory;
use App\Notify\TemplateForm;
use App\Repos\ChannelRepo;

/** Page for the texts of one channel. */
final class TemplateController
{
    public function __construct(private readonly View $view, private readonly ChannelRepo $channels)
    {
    }

    /** @param array<string, string> $params */
    public function show(array $params): string
    {
        $channel = $this->channel($params);

        return $this->page($channel, $channel['templates']);
    }

    /** @param array<string, string> $params */
    public function save(array $params): string
    {
        $channel = $this->channel($params);
        ['templates' => $templates, 'errors' => $errors] = TemplateForm::validate($_POST);
        if ($errors !== []) {
            http_response_code(422);
            return $this->page($channel, $templates, $errors);
        }
        $this->channels->setTemplates($channel['id'], $templates);

        return redirect(url("/channels/{$channel['id']}", ['notice' => 'templates']));
    }

    /**
     * @param array<string, mixed> $channel
     * @param array<string, array<string, string>> $templates
     * @param array<string, string> $errors field => translation key
     */
    private function page(array $channel, array $templates, array $errors = []): string
    {
        $defaults = inLanguage($channel['locale'], $channel['timezone'], static fn (): array => array_map(
            static fn (string $name): array => ['subject' => t("notify.{$name}.subject"), 'body' => t("notify.{$name}.body")],
            array_combine(MessageFactory::TEXTS, MessageFactory::TEXTS),
        ));

        return $this->view->render('channels/templates', [
            'channel' => $channel,
            'templates' => $templates,
            'defaults' => $defaults,
            'placeholders' => MessageFactory::PLACEHOLDERS,
            'errors' => $errors,
        ]);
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
}
