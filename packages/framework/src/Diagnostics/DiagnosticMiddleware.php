<?php

declare(strict_types=1);

namespace Atom\Diagnostics;

use Atom\Application;
use Atom\Http\HttpException;
use Atom\Http\HttpStatus;
use Atom\Http\MiddlewareInterface;
use Atom\Http\MiddlewareRegistry;
use Atom\Http\Request;
use Atom\Http\RequestHandlerInterface;
use Atom\Http\Response;
use Atom\Module\ModuleContext;
use Atom\Modules\DevTools\Toolbar;
use Atom\Modules\Diagnostics\DiagnosticsModule;
use Atom\Orm\PdoConnection;
use Throwable;

/** @internal */
final readonly class DiagnosticMiddleware implements MiddlewareInterface
{
    private ?DiagnosticStore $store;
    private ?Toolbar $toolbar;

    public static function register(ModuleContext $context): void
    {
        if (!$context->bindings->has(DiagnosticCapture::class)) {
            $context->bindings->value(DiagnosticCapture::class, new DiagnosticCapture());
            $context->injector->get(MiddlewareRegistry::class)->add(self::class);
        }
    }

    public function __construct(private Application $app, private DiagnosticCapture $capture)
    {
        $bindings = $app->getBindings();
        $injector = $app->getInjector();
        $capture->install($bindings, $injector);
        $this->store = $bindings->has(DiagnosticStore::class) ? $injector->get(DiagnosticStore::class) : null;
        $this->toolbar = $bindings->has(Toolbar::class) ? $injector->get(Toolbar::class) : null;
    }

    public function process(Request $request, RequestHandlerInterface $handler): Response
    {
        $profile = $this->createProfile();
        $status = HttpStatus::InternalServerError->value;
        try {
            $response = $this->capture->run($profile, $request, $handler);
            $status = $response->getStatus();
        } catch (Throwable $exception) {
            $status = HttpException::statusFor($exception);
            throw $exception;
        } finally {
            // The matched route is known only after dispatch.
            $entry = $this->app->getCurrentRoute()?->getRouteEntry();
            $internal = $entry?->getMetadataOfType(DiagnosticsModule::class) !== null;
            if (!$internal) {
                $this->store?->record(
                    $profile,
                    $request->getMethod(),
                    $entry?->getFullPath(),
                    $status
                );
            }
        }

        if ($internal || $this->toolbar === null) {
            return $response;
        }
        return $this->toolbar->inject($request, $response, $profile);
    }

    private function createProfile(): RequestProfile
    {
        $root = $this->app->getPaths()->get("root");
        $withToolbar = $this->toolbar !== null;
        $queries = $this->app->getBindings()->has(PdoConnection::class)
            ? new QueryLog($root, $this->store?->slowQueryMs, $withToolbar) : null;

        return new RequestProfile($root, $queries, $withToolbar);
    }
}
