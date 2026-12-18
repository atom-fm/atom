<?php

declare(strict_types=1);

namespace DesignSystem\Pages;

use Atom\Page\PageRoute;

#[PageRoute("/", name: "design-system.foundations")]
#[PageRoute("/{slug}", name: "design-system.view")]
final class ViewPage extends AppPage
{
    private string $slug = "component-index";

    public function get(string $slug = "component-index"): void
    {
        if (preg_match("/^[a-z0-9]+(?:-[a-z0-9]+)*$/D", $slug) !== 1) {
            $this->notFound();
        }

        if ($slug === "foundations") {
            $slug = "component-index";
        }

        $this->slug = $slug;
        if (!is_file($this->template())) {
            $this->notFound();
        }

        $this->title = ucwords(str_replace("-", " ", $slug));
    }

    public function currentNavPage(string $slug): ?string
    {
        return $this->slug === $slug ? "page" : null;
    }

    public function template(): string
    {
        return dirname(__DIR__) . "/Views/" . $this->slug . ".atom.html";
    }
}
