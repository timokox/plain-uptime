<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\View;
use App\Notify\MailForm;
use App\Notify\MailSettings;
use App\Notify\MailStore;
use App\Notify\MessageFactory;
use App\Repos\SettingsRepo;

/** The central mail settings and the address of the installation. */
final class MailController
{
    /** @param string $suggestedUrl address of this request, only a suggestion for the form */
    public function __construct(
        private readonly View $view,
        private readonly MailStore $mail,
        private readonly SettingsRepo $settings,
        private readonly string $suggestedUrl,
    ) {}

    /** @param array<string, string> $params */
    public function show(array $params): string
    {
        $baseUrl = $this->settings->get(MessageFactory::BASE_URL) ?? $this->suggestedUrl;

        return $this->page(MailForm::fromSettings($this->mail->read(), $baseUrl));
    }

    /** @param array<string, string> $params */
    public function save(array $params): string
    {
        ['input' => $input, 'errors' => $errors, 'mail' => $mail] = MailForm::validate($_POST, $this->mail->read());
        if ($mail === null) {
            http_response_code(422);
            return $this->page($input, $errors);
        }
        $this->mail->save($mail);
        $this->settings->set(MessageFactory::BASE_URL, $input['base_url']);

        return redirect(url('/channels', ['notice' => 'mail']));
    }

    /**
     * @param array<string, string> $input
     * @param array<string, string> $errors field => translation key
     */
    private function page(array $input, array $errors = []): string
    {
        return $this->view->render('mail', [
            'input' => $input,
            'errors' => $errors,
            'encryptions' => MailSettings::ENCRYPTIONS,
            'hasPassword' => ($this->mail->read()->password ?? '') !== '',
            'isUnreadable' => $this->mail->isUnreadable(),
        ]);
    }
}
