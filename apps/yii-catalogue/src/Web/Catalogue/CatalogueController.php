<?php

declare(strict_types=1);

namespace App\Web\Catalogue;

use App\Catalogue\Product;
use App\Catalogue\ProductInput;
use App\Catalogue\Products;
use Atom\Yii3\PageResponder;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Router\CurrentRoute;
use Yiisoft\Router\UrlGeneratorInterface;
use Yiisoft\Session\Flash\FlashInterface;
use Yiisoft\Validator\Validator;

final readonly class CatalogueController
{
    public function __construct(
        private Products $products,
        private PageResponder $pages,
        private Validator $validator,
        private UrlGeneratorInterface $urls,
        private CurrentRoute $route,
        private ResponseFactoryInterface $responses,
        private FlashInterface $flash,
    ) {}

    public function index(ServerRequestInterface $request): ResponseInterface
    {
        return $this->listing($request);
    }

    public function delete(ServerRequestInterface $request): ResponseInterface
    {
        $product = $this->requestedProduct();
        return $product === null ? $this->redirect() : $this->listing($request, $product);
    }

    public function create(ServerRequestInterface $request): ResponseInterface
    {
        return $this->form($request);
    }

    public function edit(ServerRequestInterface $request): ResponseInterface
    {
        $product = $this->requestedProduct();
        return $product === null ? $this->redirect() : $this->form($request, $product);
    }

    private function requestedProduct(): ?Product
    {
        $id = filter_var($this->route->getArgument("id"), FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
        return $id === false ? null : $this->products->find($id);
    }

    private function listing(ServerRequestInterface $request, ?Product $product = null): ResponseInterface
    {
        $page = new ProductsPage(
            $this->products, $this->flash, $this->redirect(), $product,
            $product === null ? "" : $this->urls->generate("products.delete", ["id" => $product->id]),
        );
        return $this->pages->respond($request, $page, "index");
    }

    private function form(ServerRequestInterface $request, ?Product $product = null): ResponseInterface
    {
        $input = match (true) {
            $request->getMethod() === "POST" => ProductInput::fromBody((array) $request->getParsedBody()),
            $product === null => new ProductInput(),
            default => new ProductInput($product->name, $product->description, number_format($product->price_cents / 100, 2, ".", "")),
        };
        $page = new ProductFormPage(
            $this->products, $this->flash, $this->redirect(), $product, $this->validator, $input,
            $product === null ? $this->urls->generate("products.store") : $this->urls->generate("products.update", ["id" => $product->id]),
        );
        return $this->pages->respond($request, $page, "form");
    }

    private function redirect(): ResponseInterface
    {
        return $this->responses->createResponse(303)->withHeader("Location", $this->urls->generate("products"));
    }
}
