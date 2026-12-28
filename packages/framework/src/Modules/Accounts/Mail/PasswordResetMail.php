<?php

declare(strict_types=1);

namespace Atom\Modules\Accounts\Mail;

use Atom\Mail\MailMessage;
use Atom\Mail\TemplateMailable;

final class PasswordResetMail extends TemplateMailable
{
    public function __construct(
        private readonly string $recipient,
        public readonly string $resetUrl,
        private readonly string $recipientName = ""
    ) {
    }

    public function build(): MailMessage
    {
        return MailMessage::create()
            ->to($this->recipient, $this->recipientName)
            ->subject("Reset your password")
            ->text("Use this link to reset your password: {$this->resetUrl}")
            ->html($this->render());
    }
}
