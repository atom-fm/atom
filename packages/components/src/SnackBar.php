<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\Page\Page;
use Atom\View\Component\AttributeBag;
use Atom\View\Component\ComponentInterface;
use Atom\View\Component\Fragment;
use Atom\View\Html;

final class SnackBar implements ComponentInterface
{
    use NotificationRendering;

    public ?Fragment $content = null;
    public ?Fragment $actions = null;
    public ?Page $page;
    public AttributeBag $attributes;
    public ?bool $show = null;
    public bool $flash = true;
    public string $text = "";
    public string $variant = "neutral";
    public string $position = "bottom-center";
    public string $role = "status";
    public string $class = "";

    public function render(): string
    {
        $this->bindFlash();

        if (!$this->shouldShow()) {
            return "";
        }

        return Html::tag("div", [
            "class" => "atom-snackbar-region",
            "data-position" => $this->position,
            "atom:transition" => true,
        ], Html::tag("div", Html::mergeAttributes([
            "class" => Html::classes("atom-snackbar toast show w-100 d-flex align-items-center justify-content-between", match ($this->variant) {
                "success", "info", "warning", "danger" => "bg-" . $this->variant . " text-" . $this->variant . "-fg",
                default => "bg-dark text-dark-fg",
            }, $this->class),
            "role" => $this->role,
        ], $this->attributes->all()), $this->renderBody(
            $this->message(),
            "toast-body",
            "atom-snackbar__actions d-flex flex-wrap align-items-center gap-2 p-2",
        )));
    }

    private function bindFlash(): void
    {
        $page = $this->page();
        if (
            !$this->flash ||
            $page === null ||
            !$page->hasFlash() ||
            $this->hasExplicitContent()
        ) {
            return;
        }

        $this->text = $page->flashMessage() !== "" ? $page->flashMessage() : $page->flashTitle();
        $this->variant = $page->flashVariant();
    }

    private function hasExplicitContent(): bool
    {
        return $this->text !== "" || $this->content !== null;
    }

}
