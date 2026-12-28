# Mail

[Atom Framework](Index.md)

Build a welcome email with plain-text and HTML versions. You can inspect the recipient and both bodies locally before configuring a mail transport.

## Mailables

In an Atom Starter project with Composer dependencies installed, create `app/Mail/WelcomeMail.php`. The constructor takes the two values available after signup, the member's email address and display name.

```php
<?php

declare(strict_types=1);

namespace App\Mail;

use Atom\Mail\MailMessage;
use Atom\Mail\TemplateMailable;

final class WelcomeMail extends TemplateMailable
{
    public function __construct(
        private readonly string $email,
        public readonly string $name
    ) {
    }

    public function build(): MailMessage
    {
        return MailMessage::create()
            ->to($this->email, $this->name)
            ->subject("Welcome to the book club")
            ->text("Hello {$this->name}, your membership is ready.")
            ->html($this->render());
    }
}
```

Save the HTML body in `app/Mail/WelcomeMail.atom.html`. The mailable renders
the template and passes the resulting string to `html()`. Atom View escapes
the display name when interpolating it into the markup.

```html
<p>Hello <strong>{{ $this->name }}</strong>, your membership is ready.</p>
```

Framework's `TemplateMailable` implements Atom View's component interface. It looks for a sibling template with the same class name. Call `$mail->render()` to preview HTML without building or sending a message. The standalone Mail package still accepts plain `Mailable` classes.

For a shared wrapper, add `public ?string $layout = EmailLayout::class;` to the mail class. Create an `EmailLayout` extending `Atom\View\Component\TemplateComponent` with a `public ?\Atom\View\Component\Fragment $content = null;` property. Place `{{ $context->fragmentHtml($this->content) }}` inside `EmailLayout.atom.html` where the email body belongs.

## Capture mail in a local inbox

With PDO SQLite, PageServices, SessionServices and SecurityServices enabled, mount the inbox in your application's `modules()` method. Keep MailServices registered for normal delivery outside development.

```php
use Atom\Config\Env;
use Atom\Module\ModuleRegistry;
use Atom\Modules\MailPreview\MailPreviewModule;

protected function modules(ModuleRegistry $modules): void
{
    if (Env::string("APP_ENV") === "local" && Env::bool("APP_DEBUG")) {
        $modules->add(new MailPreviewModule(), "/_atom/mail");
    }
}
```

Open `/_atom/mail` on loopback. While mounted, the module replaces `MailerInterface` with a SQLite mailer. Send through the injected interface as usual. Restart long-running workers after changing the configuration.

The inbox shows envelope details, sandboxed HTML, plain text, HTML source and downloadable attachments. Search by subject or address. Only loopback requests without forwarding headers can access the inbox. Keep the server off public networks and reverse proxies.

The default database is `@root/storage/mail.sqlite`. Messages expire after seven days and the next capture deletes expired rows and attachments. Change the defaults with `new MailPreviewModule(database: "@root/storage/inbox.sqlite", retentionDays: 2)`. Keep this database outside the public directory and out of version control.

## Preview the welcome email

Create `preview-welcome.php` in the project root. `ArrayMailer` builds the message and keeps it in memory. Read the rendered HTML with `htmlContent()`.

```php
<?php

declare(strict_types=1);

use App\Mail\WelcomeMail;
use Atom\Mail\ArrayMailer;

require __DIR__ . "/vendor/autoload.php";

$mailer = new ArrayMailer();
$mailer->send(new WelcomeMail("reader@example.test", "Alex & Sam"));
$message = $mailer->messages()[0];

echo $message->recipients()[0]->address, PHP_EOL;
echo $message->subjectLine(), PHP_EOL;
echo $message->textContent(), PHP_EOL;
echo $message->htmlContent();
```

Run `php preview-welcome.php` from the project root. The ampersand in the name stays literal in plain text and appears as `&amp;` in the HTML source.

```text
reader@example.test
Welcome to the book club
Hello Alex & Sam, your membership is ready.
<p>Hello <strong>Alex &amp; Sam</strong>, your membership is ready.</p>
```

## Attach the club's reading list

Give new members a copy of the reading list with their welcome email. Save this file as `app/Mail/books.csv` beside `WelcomeMail.php`.

```csv
title,author
Frankenstein,Mary Shelley
Persuasion,Jane Austen
```

In `WelcomeMail::build()`, add the following call immediately after `->subject("Welcome to the book club")` in the existing chain.

```php
->attach(__DIR__ . "/books.csv", "reading-list.csv", "text/csv")
```

The first argument locates the file on the server. The second supplies the filename readers see, and the third sets its MIME type. Keep `books.csv` with the application files so the mailer can read it when it prepares the email.

To check the attachment locally, append this code to the existing `preview-welcome.php` script.

```php
$attachment = $message->attachments()[0];
$contents = file_get_contents($attachment->path);
if ($contents === false) {
    throw new RuntimeException("Could not read the attached reading list.");
}

printf("\n%s (%s)\n", $attachment->name, $attachment->contentType);
echo $contents;
```

Run `php preview-welcome.php` again. After the welcome message, the preview shows the attachment name, type, and file contents.

```text
reading-list.csv (text/csv)
title,author
Frankenstein,Mary Shelley
Persuasion,Jane Austen
```

## Send replies to the club organizer

Members who click Reply on the welcome email should reach the organizer. Keep the club's configured sender and add the organizer's address to the message. In [WelcomeMail](#mailables), insert this call immediately after `->to($this->email, $this->name)`.

```php
->replyTo("organizer@example.test", "Book Club Organizer")
```

Use the `$message` in [preview-welcome.php](#preview-the-welcome-email) to check the addressing before delivery. Append these lines to the script.

```php
$member = $message->recipients()[0];
$organizer = $message->replyToAddresses()[0];
printf("To: %s <%s>\n", $member->name, $member->address);
printf("Reply-To: %s <%s>\n", $organizer->name, $organizer->address);
```

Run `php preview-welcome.php`. The final two lines show who receives the welcome email and which address the member's mail client uses for a reply.

```text
To: Alex & Sam <reader@example.test>
Reply-To: Book Club Organizer <organizer@example.test>
```

Replace `organizer@example.test` with the club's monitored mailbox before using a delivery transport.

## Send from the application

Atom registers `Atom\Mail\MailerInterface` with a Symfony Mailer transport. Inject that interface into the service that completes signup. Once signup succeeds, call `$mailer->send(new WelcomeMail($email, $name))` on the injected mailer.

The default transport, `null://null`, discards messages. For delivery, set your provider's DSN and sender in the application's `.env`. Replace the example values with the ones supplied by your provider.

```env
MAIL_DSN=smtp://username:password@smtp.example.com:587
MAIL_FROM_ADDRESS=no-reply@example.com
MAIL_FROM_NAME="Book Club"
```

`MailMessage` also supports an explicit sender, CC, BCC, reply-to addresses and file attachments.
