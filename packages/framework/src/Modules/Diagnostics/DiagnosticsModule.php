<?php

declare(strict_types=1);

namespace Atom\Modules\Diagnostics;

use Atom\Diagnostics\DiagnosticMiddleware;
use Atom\Diagnostics\DiagnosticStore;
use Atom\Http\LocalDevelopmentAccess;
use Atom\Module\ModuleContext;
use Atom\Module\ModuleInterface;
use Atom\Modules\Client\Client;
use Atom\Modules\Diagnostics\Components\Filters;
use Atom\Modules\Diagnostics\Components\Layout;
use Atom\Modules\Diagnostics\Components\LogEntries;
use Atom\Modules\Diagnostics\Components\QueryEntries;
use Atom\Modules\Diagnostics\Components\RequestTable;
use Atom\Modules\Diagnostics\Pages\ExceptionsPage;
use Atom\Modules\Diagnostics\Pages\LogsPage;
use Atom\Modules\Diagnostics\Pages\OverviewPage;
use Atom\Modules\Diagnostics\Pages\RequestDetailsPage;
use Atom\Modules\Diagnostics\Pages\RequestsPage;
use Atom\Modules\Diagnostics\Pages\SlowQueriesPage;
use Atom\Modules\Tabler\Tabler;
use Atom\Page\PageDescriptor;
use Atom\Support\Paths;

final readonly class DiagnosticsModule implements ModuleInterface
{
    public function __construct(
        private string $database,
        private int $slowQueryMs,
        private int $retentionDays
    ) {}

    public function register(ModuleContext $context): void
    {
        $path = $this->database === ":memory:" ? $this->database
            : $context->injector->get(Paths::class)->resolveFrom("@root", $this->database);
        $store = new DiagnosticStore($path, $this->slowQueryMs, $this->retentionDays);
        $context->bindings->value(DiagnosticStore::class, $store);
        DiagnosticMiddleware::register($context);

        if ($context->mountedPath() === "/") {
            return;
        }

        $context->importComponents(Client::definitions());
        $context->component("Diagnostics.Layout", Layout::class);
        $context->component("Diagnostics.Filters", Filters::class);
        $context->component("Diagnostics.RequestTable", RequestTable::class);
        $context->component("Diagnostics.LogEntries", LogEntries::class);
        $context->component("Diagnostics.QueryEntries", QueryEntries::class);
        $routes = [
            Tabler::register($context),
            ...Client::resources($context->root()),
            ...$context->resources("/resources", __DIR__ . "/Resources"),
            ...$context->pageRoutes([
                new PageDescriptor("/", OverviewPage::class),
                new PageDescriptor("/requests", RequestsPage::class),
                new PageDescriptor("/requests/{id}", RequestDetailsPage::class),
                new PageDescriptor("/slow-queries", SlowQueriesPage::class),
                new PageDescriptor("/logs", LogsPage::class),
                new PageDescriptor("/exceptions", ExceptionsPage::class),
            ], [LocalDevelopmentAccess::class]),
        ];
        foreach ($routes as $route) {
            $route->metadata($this);
        }
    }
}
