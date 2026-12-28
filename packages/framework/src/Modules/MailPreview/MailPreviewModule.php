<?php

declare(strict_types=1);

namespace Atom\Modules\MailPreview;

use Atom\Config\Env;
use Atom\Http\HttpStatus;
use Atom\Http\LocalDevelopmentAccess;
use Atom\Http\Response;
use Atom\Mail\MailerInterface;
use Atom\Module\ModuleContext;
use Atom\Module\ModuleInterface;
use Atom\Modules\MailPreview\Pages\InboxPage;
use Atom\Modules\Tabler\Tabler;
use Atom\Page\PageDescriptor;
use Atom\Router\RouteEntry;
use Atom\Security\CsrfMiddleware;
use Atom\Support\Paths;
use LogicException;

final readonly class MailPreviewModule implements ModuleInterface
{
    public function __construct(
        private string $database = "@root/storage/mail.sqlite",
        private int $retentionDays = 7
    ) {}

    public function register(ModuleContext $context): void
    {
        if (!in_array(Env::string("APP_ENV"), ["local", "development", "test", "testing"], true)) {
            throw new LogicException("MailPreviewModule requires a local, development or test environment.");
        }

        $path = $this->database === ":memory:" ? $this->database
            : $context->injector->get(Paths::class)->resolveFrom("@root", $this->database);
        $context->bindings->value(MailStore::class, new MailStore($path, $this->retentionDays));
        $context->bind(MailerInterface::class)->to(SqliteMailer::class)->singleton();

        Tabler::register($context);
        $context->pageRoutes([new PageDescriptor("/", InboxPage::class)], [
            LocalDevelopmentAccess::class,
            CsrfMiddleware::class,
        ]);
        $context->route(RouteEntry::get($context->mountedPath("/attachments/{id}"), [self::class, "download"])
            ->middleware(LocalDevelopmentAccess::class));
    }

    public function download(int $id, MailStore $store): Response
    {
        $file = $store->attachment($id);
        if ($file === null) {
            return (new Response())->status(HttpStatus::NotFound);
        }

        return (new Response())->header("Content-Type", "application/octet-stream")
            ->header("X-Content-Type-Options", "nosniff")
            ->header("Content-Disposition", "attachment; filename*=UTF-8''" . rawurlencode($file["name"]))
            ->content($file["data"]);
    }
}
