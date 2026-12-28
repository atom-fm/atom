<?php

declare(strict_types=1);

namespace Atom\Tests\Mail\Fixtures;

use Atom\Mail\MailMessage;
use Atom\Mail\TemplateMailable;

final class WelcomeMail extends TemplateMailable
{
    public ?string $layout = MailLayout::class;
    public string $name;

    public function build(): MailMessage
    {
        return MailMessage::create()->to("test@example.com")->subject("Welcome")->html($this->render());
    }
}
