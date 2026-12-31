<?php

declare(strict_types=1);

namespace Workshop\Catalogue;

use Atom\Page\PageAction;
use Atom\Page\Uri;

trait BrowsesProducts
{
    #[Uri("q")]
    public string $search = "";

    #[Uri]
    public string $sort = "newest";

    #[Uri]
    public int $page = 1;

    public readonly ProductFilters $form;
    public readonly array $sortOptions;
    public readonly ProductList $products;

    public function template(): string
    {
        return "index.atom.html";
    }

    protected function loadProducts(array $products): void
    {
        $this->sortOptions = ProductFilters::SORTS;
        $this->form = new ProductFilters();
        $this->search = trim($this->search);
        $this->sort = isset($this->sortOptions[$this->sort]) ? $this->sort : "newest";
        $this->products = new ProductList($products, $this->search, $this->sort, $this->page);
        $this->page = $this->products->page;
    }

    #[PageAction]
    public function apply(): void
    {
        $this->search = $this->form->search;
        $this->sort = isset($this->sortOptions[$this->form->sort]) ? $this->form->sort : "newest";
        $this->page = 1;
    }

    #[PageAction]
    public function clear(): void
    {
        $this->search = "";
        $this->sort = "newest";
        $this->page = 1;
    }

    #[PageAction]
    public function previous(): void
    {
        $this->page = max(1, $this->page - 1);
    }

    #[PageAction]
    public function next(): void
    {
        $this->page = min($this->products->pages, $this->page + 1);
    }
}
