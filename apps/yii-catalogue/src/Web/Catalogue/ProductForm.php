<?php

declare(strict_types=1);

namespace App\Web\Catalogue;

use App\Catalogue\Product;
use App\Catalogue\ProductInput;
use App\Catalogue\Products;
use Atom\Page\PageAction;
use Psr\Http\Message\ResponseInterface;
use Yiisoft\Session\Flash\FlashInterface;
use Yiisoft\Validator\Validator;

final class ProductForm
{
    public array $errors = [];
    public int $status = 200;

    public function __construct(
        private readonly Products $products,
        private readonly FlashInterface $flash,
        private readonly ResponseInterface $redirect,
        private readonly ?Product $product,
        private readonly Validator $validator,
        public readonly ProductInput $input,
    ) {}

    #[PageAction]
    public function submit(bool $commit): ?ResponseInterface
    {
        $result = $this->validator->validate($this->input);
        if (!$result->isValid()) {
            $this->errors = $result->getErrorMessagesIndexedByProperty();
            $this->status = 422;
            return null;
        }

        if (!$commit) {
            return null;
        }

        $this->products->save($this->input->name, $this->input->description, $this->input->priceCents(), $this->product);
        $this->flash->set($this->product === null ? "product-saved" : "product-updated");
        return $this->redirect;
    }
}
