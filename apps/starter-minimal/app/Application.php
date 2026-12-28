<?php

declare(strict_types=1);

namespace App;

use App\Accounts\AccountsModule;
use App\Errors\DefaultErrorPage;
use App\Errors\NotFoundPage;
use Atom\Authorization\AuthorizationServices;
use Atom\Cache\CacheServices;
use Atom\Config\Config;
use Atom\Config\Env;
use Atom\Database\DatabaseServices;
use Atom\Di\Injector;
use Atom\Di\ServiceProviderRegistry;
use Atom\Http\Request;
use Atom\Http\Response;
use Atom\Identity\IdentityServices;
use Atom\Mail\MailServices;
use Atom\Module\ModuleRegistry;
use Atom\Modules\ApiExplorer\ApiExplorer;
use Atom\Modules\DevTools\DevTools;
use Atom\Modules\ErrorPages\DefaultErrorPageHandler;
use Atom\Modules\ErrorPages\ErrorPagesOptions;
use Atom\Modules\MailPreview\MailPreviewModule;
use Atom\Page\PageRegistry;
use Atom\Page\PageServices;
use Atom\Queue\QueueServices;
use Atom\Router\Route;
use Atom\Security\SecurityServices;
use Atom\Session\SessionServices;

final class Application extends \Atom\Application
{
    protected function rootPath(): string
    {
        return dirname(__DIR__);
    }

    protected function configure(Config $config): void
    {
        $this->baseUrl = Env::string("APP_URL", "http://127.0.0.1:8042");
        $config->set(self::errorPages(Env::bool("APP_DEBUG")));
    }

    private static function errorPages(bool $debug = false): ErrorPagesOptions
    {
        return new ErrorPagesOptions(
            debug: $debug,
            pages: [404 => NotFoundPage::class],
            defaultPage: DefaultErrorPage::class
        );
    }

    protected function services(ServiceProviderRegistry $providers): void
    {
        $providers->add(PageServices::class)
            ->add(CacheServices::class)
            ->add(SessionServices::class)
            ->add(SecurityServices::class)
            ->add(IdentityServices::class)
            ->add(AuthorizationServices::class)
            ->add(MailServices::class)
            ->add(QueueServices::class)
            ->add(DatabaseServices::fromConfig($this->getConfig(), $this->getPaths()));
    }

    protected function modules(ModuleRegistry $modules): void
    {
        $modules->add(new AccountsModule(), "/account");

        if (self::localDebug()) {
            $modules->add(new MailPreviewModule(), "/_atom/mail");
            if (Env::bool("ATOM_DEVTOOLS")) {
                $modules->add(DevTools::module());
            }
            if (Env::bool("ATOM_API_EXPLORER")) {
                $modules->add(ApiExplorer::module("/api"), "/atom/api");
            }
        }
    }

    protected function pages(PageRegistry $pages): void
    {
        $pages->directory("@app/Pages");
    }

    protected function bootstrap(Injector $injector): void
    {
        Route::get("/api/notes", static fn(Response $response): Response => $response->json(Notes::ALL))
            ->api()->title("List notes");

        if (self::localDebug()) {
            Route::get("/preview/errors/{status}", static function (string $status, Request $request): Response {
                $handler = new DefaultErrorPageHandler(self::errorPages());
                $code = preg_match('/^[45][0-9]{2}$/D', $status) ? (int) $status : 404;
                return $handler->forStatus($code, $request);
            });
        }
    }

    public static function localDebug(): bool
    {
        return Env::string("APP_ENV") === "local" && Env::bool("APP_DEBUG");
    }
}
