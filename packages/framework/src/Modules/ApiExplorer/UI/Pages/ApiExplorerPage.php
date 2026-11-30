<?php

declare(strict_types=1);

namespace Atom\Modules\ApiExplorer\UI\Pages;

use Atom\Api\ApiDescription;
use Atom\Modules\ApiExplorer\ApiExplorerOptions;
use Atom\Api\ApiModelBuilder;
use Atom\Modules\ApiExplorer\UI\Models\ApiOperationDescriptor;
use Atom\Modules\ApiExplorer\ApiExplorerRequestRunner;
use Atom\Http\Request;
use Atom\Page\Page;
use Atom\Page\PageAction;
use Atom\Page\PageRoute;
use Atom\Router\MatchedRoute;
use Atom\Router\Router;

#[PageRoute("/explorer")]
final class ApiExplorerPage extends Page
{
    public string $title = "API Explorer";
    public ApiDescription $description;
    /** @var ApiOperationDescriptor[] */
    public array $operations = [];
    public int $selectedId = 0;
    public ?string $requestUrl = null;
    public ?string $requestBody = null;
    public ?string $responsePreview = null;

    public function __construct(
        private Router $router,
        private ApiModelBuilder $builder,
        private ApiExplorerRequestRunner $runner,
        private ?MatchedRoute $route = null,
        private ?Request $request = null
    ) {
    }

    public function get(): void
    {
        $this->description = $this->builder->describe($this->router, $this->apiPathPrefix());
        $this->operations = $this->operations($this->description);
        $this->selectedId = $this->normalizeSelectedId($this->request?->query()->int("id", 0) ?? 0);
    }

    #[PageAction("try")]
    public function submitTryRequest(): void
    {
        $this->description = $this->builder->describe($this->router, $this->apiPathPrefix());
        $this->operations = $this->operations($this->description);
        $this->selectedId = $this->normalizeSelectedId($this->request?->post()->int("id", 0) ?? 0);
        $this->requestBody = $this->request?->post()->string("body", "{}") ?? "{}";

        $operation = $this->selectedOperation();
        if ($operation === null || $this->request === null) {
            return;
        }

        $method = strtoupper($this->request->post()->string("method", $operation->method));
        $url = $this->request->post()->string("url", $operation->path());
        $this->requestUrl = $url;
        $this->responsePreview = $this->runner->preview($method, $url, $this->requestBody);
    }

    public function selectedOperation(): ?ApiOperationDescriptor
    {
        return $this->operations[$this->selectedId] ?? null;
    }

    public function resourcePath(): string
    {
        return $this->options()->resourcePath;
    }

    private function normalizeSelectedId(int $id): int
    {
        if ($this->operations === []) {
            return 0;
        }

        return max(0, min($id, count($this->operations) - 1));
    }

    /**
     * @return ApiOperationDescriptor[]
     */
    private function operations(ApiDescription $description): array
    {
        $operations = [];

        foreach ($description->endpoints as $endpoint) {
            foreach ($endpoint->methods as $method) {
                $operations[] = new ApiOperationDescriptor($method, $endpoint);
            }
        }

        return $operations;
    }

    private function apiPathPrefix(): ?string
    {
        return $this->options()->apiPathPrefix;
    }

    private function options(): ApiExplorerOptions
    {
        $options = $this->route?->getRouteEntry()->getMetadataOfType(ApiExplorerOptions::class);

        return $options instanceof ApiExplorerOptions
            ? $options
            : new ApiExplorerOptions("/atom/api/resources", "/atom/api/explorer");
    }
}
