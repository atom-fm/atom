<?php

declare(strict_types=1);

namespace Atom\Modules\MailPreview;

use Atom\Mail\Mailable;
use Atom\Mail\MailAddress;
use Atom\Mail\MailerInterface;
use Atom\Mail\MailOptions;

final readonly class SqliteMailer implements MailerInterface
{
    public function __construct(private MailStore $store, private MailOptions $options) {}

    public function send(Mailable $mailable): void
    {
        $message = $mailable->build();
        $sender = $message->fromAddress() ?? new MailAddress($this->options->fromAddress, $this->options->fromName);
        $this->store->record($message, $sender);
    }
}
