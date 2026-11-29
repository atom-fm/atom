<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\Page\Page;
use Atom\View\Component\AttributeBag;
use Atom\View\Component\ComponentInterface;
use Atom\View\Component\FromContext;
use Atom\View\Html;
use Atom\View\Render\ViewRenderException;

final class Pagination implements ComponentInterface
{
    public AttributeBag $attributes;
    #[FromContext("source")]
    public mixed $source = null;
    #[FromContext("page")]
    public mixed $ownerPage = null;
    public int $page = 1;
    public int $total = 1;
    public int $window = 5;
    public bool $numbered = true;
    public string $previousDescription = "";
    public string $nextDescription = "";
    public string $href = "?page={page}";
    public string $queryKey = "";
    /** @var array<string, mixed> */
    public array $uriOverrides = [];
    public string $action = "";
    public bool $navigate = false;
    public bool $preserveState = false;
    public bool $preserveScroll = false;
    public string $label = "Pagination";
    public string $class = "";

    public function render(): string
    {
        $total = $this->sourceTotalPages();
        $page = $this->sourcePage($total);
        $items = $this->pageItem("Previous", $page - 1, $page === 1, description: $this->previousDescription);

        if ($this->numbered) {
            foreach ($this->pageRange($page, $total) as $number) {
                $items .= $this->pageItem((string) $number, $number, false, $number === $page);
            }
        }

        $items .= $this->pageItem("Next", $page + 1, $page === $total, description: $this->nextDescription);

        return Html::tag("nav", Html::mergeAttributes([
            "class" => $this->class,
            "aria-label" => $this->label,
        ], $this->attributes->all()), Html::tag("ul", [
            "class" => Html::classes("pagination flex-wrap mb-0", ["justify-content-between gap-2" => !$this->numbered]),
        ], $items));
    }

    private function sourcePage(int $total): int
    {
        $page = $this->sourceValue(["page", "getCurrentPage"], $this->page);

        return min(max(1, $page), $total);
    }

    private function sourceTotalPages(): int
    {
        return max(1, $this->sourceValue(["totalPages", "getTotalPages"], $this->total));
    }

    /**
     * @param string[] $methods
     */
    private function sourceValue(array $methods, int $fallback): int
    {
        if (!is_object($this->source)) {
            return $fallback;
        }

        foreach ($methods as $method) {
            if (method_exists($this->source, $method)) {
                return (int) $this->source->{$method}();
            }
        }

        return $fallback;
    }

    /**
     * @return int[]
     */
    private function pageRange(int $page, int $total): array
    {
        $window = max(1, $this->window);
        $half = intdiv($window, 2);
        $start = max(1, $page - $half);
        $end = min($total, $start + $window - 1);
        $start = max(1, $end - $window + 1);

        return range($start, $end);
    }

    private function pageItem(string $label, int $page, bool $disabled = false, bool $active = false, string $description = ""): string
    {
        $attributes = [
            "class" => Html::classes("page-link", ["d-block" => $description !== ""]),
            "aria-current" => $active ? "page" : null,
            "aria-disabled" => $disabled ? "true" : null,
        ];

        $tag = "span";
        if (!$disabled && $this->action !== "") {
            $tag = "button";
            $attributes["type"] = "button";
            $attributes["atom:action"] = str_replace("{page}", (string) $page, $this->action);
        } elseif (!$disabled) {
            $tag = "a";
            $attributes["href"] = $this->pageUrl($page);
            $attributes["atom:navigate"] = $this->navigate;
            $attributes["atom:preserve-state"] = $this->preserveState;
            $attributes["atom:preserve-scroll"] = $this->navigate && $this->preserveScroll;
        }

        $content = Html::escape($label);
        if ($description !== "") {
            $content = Html::tag("span", ["class" => "page-item-subtitle d-block"], $content)
                . Html::tag("span", ["class" => "page-item-title d-block"], Html::escape($description));
        }

        return Html::tag("li", [
            "class" => Html::classes("page-item", ["active" => $active, "disabled" => $disabled]),
        ], Html::tag($tag, $attributes, $content));
    }

    private function pageUrl(int $page): string
    {
        if ($this->queryKey === "") {
            return str_replace("{page}", (string) $page, $this->href);
        }

        if (!$this->ownerPage instanceof Page) {
            throw new ViewRenderException("Pagination with a query key requires a Page context.");
        }

        return $this->ownerPage->url([...$this->uriOverrides, $this->queryKey => $page]);
    }
}
