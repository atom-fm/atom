<?php

declare(strict_types=1);

namespace Atom\Tests\Mail;

use Atom\Application;
use Atom\Di\ServiceProviderRegistry;
use Atom\Integration\View\ViewServices;
use Atom\Mail\ArrayMailer;
use Atom\Mail\MailMessage;
use Atom\Mail\MailServices;
use Atom\Mail\Mailable;
use Atom\Mail\MailerInterface;
use Atom\Mail\SymfonyMailer;
use Atom\Modules\Accounts\Mail\PasswordResetMail;
use Atom\Tests\Mail\Fixtures\WelcomeMail;
use PHPUnit\Framework\TestCase;

final class MailTest extends TestCase
{
    protected function tearDown(): void
    {
        Application::$app = null;
    }

    public function testApplicationRegistersMailWithTheDefaultNullTransport(): void
    {
        $app = new class extends Application {
            protected function services(ServiceProviderRegistry $providers): void
            {
                $providers->add(MailServices::class);
            }
        };
        $app->initialize();
        $mailer = $app->getInjector()->get(MailerInterface::class);

        $this->assertInstanceOf(SymfonyMailer::class, $mailer);
        $mailer->send(new class extends Mailable {
            public function build(): MailMessage
            {
                return MailMessage::create()
                    ->to("person@example.com")
                    ->subject("Welcome")
                    ->text("Hello");
            }
        });
    }

    public function testMailComponentUsesTheSameLayoutAndEscapingForPreviewAndDelivery(): void
    {
        $app = new class extends Application {
            protected function services(ServiceProviderRegistry $providers): void
            {
                $providers->add(ViewServices::class);
            }
        };
        $app->initialize();
        $renderer = $app->getViewRenderer();
        $mail = new WelcomeMail();
        $mail->name = "A & B";
        $preview = $renderer->renderComponent(WelcomeMail::class, ["name" => $mail->name]);
        $this->assertMatchesRegularExpression('~^<main><p>A &amp; B</p>\s*</main>$~', trim($preview));

        $mailer = new ArrayMailer();
        $mailer->send($mail);
        $this->assertSame($preview, $mailer->messages()[0]->htmlContent());
        $next = $renderer->renderComponent(WelcomeMail::class, ["name" => "C"]);
        $this->assertSame(str_replace("A &amp; B", "C", $preview), $next);

        $mail->layout = null;
        $this->assertSame("<p>A &amp; B</p>", trim($mail->render()));
    }

    public function testAccountsPasswordResetMailProvidesTextAndHtmlContent(): void
    {
        $message = (new PasswordResetMail(
            "person@example.com",
            "https://example.com/account/reset-password?token=secret&source=mail",
            "Edin"
        ))->build();

        $this->assertSame("Reset your password", $message->subjectLine());
        $this->assertSame("Edin", $message->recipients()[0]->name);
        $this->assertStringContainsString("https://example.com", $message->textContent() ?? "");

        $html = $message->htmlContent();
        $this->assertNotNull($html);
        $this->assertStringContainsString("Reset password", $html);
        $this->assertStringContainsString("token=secret&amp;source=mail", $html);
    }
}
