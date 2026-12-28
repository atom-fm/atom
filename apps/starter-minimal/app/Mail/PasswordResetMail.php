<?php

declare(strict_types=1);

namespace App\Mail;

use Atom\Mail\MailMessage;
use Atom\Mail\TemplateMailable;

final class PasswordResetMail extends TemplateMailable
{
    public ?string $layout = EmailLayout::class;

    public function __construct(private string $recipient, public string $resetUrl) {}

    public function build(): MailMessage
    {
        return MailMessage::create()
            ->to($this->recipient)
            ->subject("Reset your Atom Starter password")
            ->text("Open this link within one hour to reset your password.\n\n" . $this->resetUrl)
            ->html($this->render());
    }
}
