<?php

declare(strict_types=1);

namespace Atom\Tests\Module;

use Atom\Application;
use Atom\Di\ServiceProviderRegistry;
use Atom\Http\Request;
use Atom\Http\Response;
use Atom\Mail\Mailable;
use Atom\Mail\MailAddress;
use Atom\Mail\MailerInterface;
use Atom\Mail\MailMessage;
use Atom\Mail\MailServices;
use Atom\Modules\MailPreview\MailPreviewModule;
use Atom\Modules\MailPreview\MailStore;
use Atom\Modules\MailPreview\SqliteMailer;
use Atom\Page\PageServices;
use Atom\Router\Route;
use Atom\Security\SecurityServices;
use Atom\Session\ArraySession;
use Atom\Session\SessionInterface;
use Atom\Session\SessionServices;
use LogicException;
use PDO;
use PHPUnit\Framework\TestCase;

final class MailPreviewModuleTest extends TestCase
{
    private string|false $environment;

    protected function setUp(): void
    {
        $this->environment = getenv("APP_ENV");
        putenv("APP_ENV=test");
    }

    protected function tearDown(): void
    {
        putenv($this->environment === false ? "APP_ENV" : "APP_ENV=" . $this->environment);
        Application::$app = null;
        Route::clearRouter();
    }

    private function app(): Application
    {
        $app = new class extends Application {
            protected function services(ServiceProviderRegistry $providers): void
            {
                $providers->add(PageServices::class)->add(SecurityServices::class)
                    ->add(SessionServices::class)->add(MailServices::class);
            }
        };
        $app->initialize();
        $app->getBindings()->value(SessionInterface::class, new ArraySession());
        $app->registerModule(new MailPreviewModule(":memory:"), "/dev/inbox");
        return $app;
    }

    public function testProductionRegistrationIsRejected(): void
    {
        putenv("APP_ENV=production");
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("MailPreviewModule requires");
        $this->app();
    }

    public function testLocalCaptureSearchPreviewAndAttachmentSnapshot(): void
    {
        $app = $this->app();
        $mailer = $app->getInjector()->get(MailerInterface::class);
        self::assertInstanceOf(SqliteMailer::class, $mailer);
        $path = tempnam(sys_get_temp_dir(), "atom-mail");
        file_put_contents($path, "hello\0world");
        try {
            $mailer->send(new class($path) extends Mailable {
                public function __construct(private string $path) {}

                public function build(): MailMessage
                {
                    return MailMessage::create()->from("sender@example.test")->to("reader@example.test")
                        ->cc("copy@example.test")->bcc("hidden@example.test")->replyTo("reply@example.test")
                        ->subject("Project <notes>")->html("<p>Hello</p>")->text("Plain body")
                        ->attach($this->path, "my notes.txt");
                }
            });
        } finally {
            unlink($path);
        }

        $get = static fn(array $query = [], string $suffix = ""): Response =>
            $app->handle(new Request("GET", "/dev/inbox" . $suffix, $query, serverParams: ["REMOTE_ADDR" => "::1"]));
        self::assertStringContainsString("Unread", $get(["q" => "READER"])->getContent());
        self::assertStringNotContainsString("Project", $get(["q" => "missing"])->getContent());
        $response = $get(["id" => 1]);
        self::assertSame(200, $response->getStatus());
        self::assertSame("private, no-store", $response->headers()->get("Cache-Control"));
        $html = $response->getContent();
        foreach (["Project &lt;notes&gt;", "sender@", "copy@", "hidden@", "reply@", 'sandbox=""',
            "Content-Security-Policy", "&lt;p&gt;Hello&lt;/p&gt;", "/dev/inbox/attachments/1"] as $expected) {
            self::assertStringContainsString($expected, $html);
        }
        self::assertStringNotContainsString("<p>Hello</p>", $html);
        self::assertStringNotContainsString("Unread", $html);
        self::assertStringContainsString("Plain body", $get(["id" => 1, "tab" => "text"])->getContent());
        self::assertStringNotContainsString("<iframe", $get(["id" => 1, "tab" => "source"])->getContent());
        $file = $get([], "/attachments/1");
        self::assertSame(200, $file->getStatus());
        self::assertSame("hello\0world", $file->getContent());
        self::assertStringContainsString("my%20notes.txt", $file->headers()->get("Content-Disposition"));

        foreach (["/dev/inbox", "/dev/inbox/attachments/1"] as $path) {
            self::assertSame(403, $app->handle(new Request("GET", $path, serverParams: ["REMOTE_ADDR" => "192.0.2.1"]))->getStatus());
            self::assertSame(403, $app->handle(new Request("GET", $path, serverParams: [
                "REMOTE_ADDR" => "127.0.0.1", "HTTP_X_FORWARDED_FOR" => "192.0.2.1",
            ]))->getStatus());
        }
    }

    public function testDeleteAndClearRequireValidCsrf(): void
    {
        $app = $this->app();
        $store = $app->getInjector()->get(MailStore::class);
        $sender = new MailAddress("from@example.test");
        $store->record(MailMessage::create()->text("First")->attach(__FILE__), $sender);
        $store->record(MailMessage::create()->text("Second"), $sender);
        $server = ["REMOTE_ADDR" => "127.0.0.1"];
        $page = $app->handle(new Request("GET", "/dev/inbox", ["id" => 1], serverParams: $server));
        self::assertStringContainsString("First", $page->getContent());
        self::assertSame(1, preg_match('/name="_csrf" value="([^"]+)"/', $page->getContent(), $match));
        $post = static fn(string $action, string $csrf): Response => $app->handle(new Request(
            "POST", "/dev/inbox", [], ["_action" => $action, "_csrf" => $csrf, "id" => 1], serverParams: $server
        ));
        self::assertGreaterThanOrEqual(400, $post("clear", "")->getStatus());
        self::assertCount(2, $store->messages("", 0));
        self::assertSame(303, $post("delete", $match[1])->getStatus());
        self::assertNull($store->attachment(1));
        self::assertCount(1, $store->messages("", 0));
        self::assertSame(303, $post("clear", $match[1])->getStatus());
        self::assertSame([], $store->messages("", 0));
    }

    public function testMessagesPersistAcrossInstancesAndExpireWithAttachments(): void
    {
        $path = tempnam(sys_get_temp_dir(), "atom-mail");
        try {
            $sender = new MailAddress("from@example.test");
            (new MailStore($path))->record(MailMessage::create()->text("First")->attach(__FILE__), $sender);
            $store = new MailStore($path);
            self::assertSame("First", $store->open(1)["plain"]);
            $db = new PDO("sqlite:" . $path);
            $db->exec("UPDATE messages SET sent = 0");
            self::assertNull($store->open(1));
            self::assertNull($store->attachment(1));
            self::assertSame([], $store->messages("", 0));
            $store->record(MailMessage::create()->text("Second"), $sender);
            self::assertSame(0, $db->query("SELECT count(*) FROM attachments")->fetchColumn());
        } finally {
            unset($store, $db);
            unlink($path);
        }
    }
}
