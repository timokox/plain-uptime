<?php

declare(strict_types=1);

namespace App\Notify;

use PHPMailer\PHPMailer\SMTP;

/** PHPMailer limits every single answer of the server. This limits all of them together. */
final class LimitedSmtp extends SMTP
{
    private readonly float $deadline;

    public function __construct(int $seconds)
    {
        $this->deadline = hrtime(true) / 1e9 + $seconds;
    }

    public function isTimeOver(): bool
    {
        return hrtime(true) / 1e9 >= $this->deadline;
    }

    protected function get_lines()
    {
        $left = (int) ceil($this->deadline - hrtime(true) / 1e9);
        if ($this->isTimeOver()) {
            $this->close();
            return '';
        }
        $this->Timelimit = $left;
        $this->Timeout = $left;

        return parent::get_lines();
    }
}
