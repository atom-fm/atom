# Atom Mail

Build mail messages with `Mailable` and `MailMessage` and send them through
`SymfonyMailer`. Use `ArrayMailer` to capture messages in tests.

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

Pass finished strings to `text()` and `html()`. Render templates in
`Mailable::build()` with your application renderer and pass the result to the message. Use `cc()`, `bcc()`, and `replyTo()` to add addresses, and
`attach()` to add a file with optional filename and content type.

## Send through Symfony Mailer

```php
use Atom\Mail\MailAddress;
use Atom\Mail\SymfonyMailer;
use Symfony\Component\Mailer\Mailer;
use Symfony\Component\Mailer\Transport;

$mailer = new SymfonyMailer(
    new Mailer(Transport::fromDsn("null://null")),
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
subjects, rendered bodies, and attachments.
