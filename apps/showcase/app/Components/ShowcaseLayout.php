<?php

declare(strict_types=1);

namespace Showcase\Components;

use Atom\Config\Env;
use Atom\Page\Page;
use Atom\View\Component\Fragment;
use Atom\View\Component\TemplateComponent;
use Atom\View\Component\TemplateFragment;

final class ShowcaseLayout extends TemplateComponent
{
    public Page $page;

    public Fragment|TemplateFragment|null $content = null;

    public function devReloadEnabled(): bool
    {
        return Env::string("APP_ENV", "local") === "local";
    }

    public function title(): string
    {
        return property_exists($this->page, "title") ? (string) $this->page->title : "Atom Components";
    }

    public function contentWidth(): string
    {
        return property_exists($this->page, "contentWidth") ? (string) $this->page->contentWidth : "";
    }

}
