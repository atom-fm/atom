# Atom Mail

Build mail messages with `Mailable` and `MailMessage`, render PHP templates with
`MailTemplateRenderer`, and send through `SymfonyMailer`. Use `ArrayMailer`
to capture messages in tests.

```sh
composer require atom-fm/mail
```

## Build a message

```php
use Atom\Mail\Mailable;
use Atom\Mail\MailMessage;

final class WelcomeMail extends Mailable
{
    public function __construct(private readonly string $recipient)
    {
    }

    public function build(): MailMessage
    {
        return MailMessage::create()
            ->to($this->recipient)
            ->subject("Welcome")
            ->text("Thanks for signing up.");
    }
}
```

Use `textTemplate()` and `htmlTemplate()` to supply PHP template paths and
variables. Use `cc()`, `bcc()`, and `replyTo()` to add addresses, and
`attach()` to add a file with optional filename and content type.

## Send through Symfony Mailer

```php
use Atom\Mail\MailAddress;
use Atom\Mail\MailTemplateRenderer;
use Atom\Mail\SymfonyMailer;
use Symfony\Component\Mailer\Mailer;
use Symfony\Component\Mailer\Transport;

$mailer = new SymfonyMailer(
    new Mailer(Transport::fromDsn("null://null")),
    new MailTemplateRenderer(),
    new MailAddress("sender@example.com", "Example")
);
```

Pass a `Mailable` to `$mailer->send()`. Choose a Symfony Mailer transport DSN
for your environment. A sender set on the message takes precedence over the
constructor's default sender.

## Inspect messages in tests

```php
use Atom\Mail\ArrayMailer;

$mailer = new ArrayMailer();
$mailer->send(new WelcomeMail("reader@example.com"));
$messages = $mailer->messages();
```

`ArrayMailer` captures built messages for assertions about recipients,
subjects, bodies, template references, and attachments.
