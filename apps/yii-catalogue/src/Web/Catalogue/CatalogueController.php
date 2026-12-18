<?php

declare(strict_types=1);

namespace App\Web\Catalogue;

use App\Catalogue\Product;
use App\Catalogue\ProductInput;
use App\Catalogue\Products;
use App\Shared\View\AtomView;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Csrf\CsrfTokenInterface;
use Yiisoft\Router\CurrentRoute;
use Yiisoft\Router\UrlGeneratorInterface;
use Yiisoft\Session\Flash\FlashInterface;
use Yiisoft\Validator\Validator;

final readonly class CatalogueController
{
    private AtomView $view;

    public function __construct(
        private Products $products,
        AtomView $view,
        private Validator $validator,
        private CsrfTokenInterface $csrf,
        private UrlGeneratorInterface $urls,
        private CurrentRoute $route,
        private ResponseFactoryInterface $responses,
        private FlashInterface $flash,
    ) {
        $this->view = $view->relativeTo($this);
    }

    public function index(): ResponseInterface
    {
        return $this->catalogue();
    }

    public function confirmDelete(): ResponseInterface
    {
        $product = $this->requestedProduct();

        return $product === null ? $this->redirectToCatalogue() : $this->catalogue($product);
    }

    public function delete(): ResponseInterface
    {
        $product = $this->requestedProduct();
        if ($product !== null && $product->delete() > 0) {
            $this->flash->set('product-deleted');
        }

        return $this->redirectToCatalogue();
    }

    private function requestedProduct(): ?Product
    {
        $id = filter_var($this->route->getArgument('id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return $id === false ? null : $this->products->find($id);
    }

    private function catalogue(?Product $deleteProduct = null): ResponseInterface
    {
        return $this->view->render('index', [
            'products' => $this->products->all(),
            'saved' => $this->flash->get('product-saved') === true,
            'updated' => $this->flash->get('product-updated') === true,
            'deleted' => $this->flash->get('product-deleted') === true,
            'deleteProduct' => $deleteProduct,
            'deleteUrl' => $deleteProduct === null ? '' : $this->urls->generate('products.delete', ['id' => $deleteProduct->id]),
            'csrfToken' => $deleteProduct === null ? '' : $this->csrf->getValue(),
        ]);
    }

    public function create(): ResponseInterface
    {
        return $this->form(new ProductInput());
    }

    public function store(ServerRequestInterface $request): ResponseInterface
    {
        return $this->save($request);
    }

    public function edit(): ResponseInterface
    {
        $product = $this->requestedProduct();
        if ($product === null) {
            return $this->redirectToCatalogue();
        }

        return $this->form(
            new ProductInput($product->name, $product->description, number_format($product->price_cents / 100, 2, '.', '')),
            product: $product,
        );
    }

    public function update(ServerRequestInterface $request): ResponseInterface
    {
        $product = $this->requestedProduct();

        return $product === null ? $this->redirectToCatalogue() : $this->save($request, $product);
    }

    private function save(ServerRequestInterface $request, ?Product $product = null): ResponseInterface
    {
        $input = ProductInput::fromBody((array) $request->getParsedBody());
        $result = $this->validator->validate($input);
        if (!$result->isValid()) {
            return $this->form($input, $result->getErrorMessagesIndexedByProperty(), 422, $product);
        }

        $this->products->save($input->name, $input->description, $input->priceCents(), $product);
        $this->flash->set($product === null ? 'product-saved' : 'product-updated');

        return $this->redirectToCatalogue();
    }

    private function redirectToCatalogue(): ResponseInterface
    {
        return $this->responses->createResponse(303)->withHeader('Location', $this->urls->generate('products'));
    }

    private function form(ProductInput $input, array $errors = [], int $status = 200, ?Product $product = null): ResponseInterface
    {
        return $this->view->render('form', [
            'title' => $product === null ? 'Add product' : 'Edit product',
            'formUrl' => $product === null
                ? $this->urls->generate('products.store')
                : $this->urls->generate('products.update', ['id' => $product->id]),
            'input' => $input,
            'errors' => $errors,
            'csrfToken' => $this->csrf->getValue(),
        ], $status);
    }
}
