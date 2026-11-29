<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\Page\Page;
use Atom\View\Component\AttributeBag;
use Atom\View\Component\ComponentInterface;
use Atom\View\Component\Fragment;
use Atom\View\Html;

final class Toast implements ComponentInterface
{
    use NotificationRendering;

    public ?Fragment $content = null;
    public ?Fragment $actions = null;
    public ?Page $page;
    public ?ToastModel $model = null;
    public AttributeBag $attributes;
    public ?bool $show = null;
    public bool $flash = true;
    public string $title = "";
    public string $description = "";
    public string $text = "";
    public string $variant = "neutral";
    public string $position = "top-end";
    public string $role = "status";
    public string $class = "";

    public function render(): string
    {
        $this->bindModel();
        $this->bindFlash();

        if (!$this->shouldShow()) {
            return "";
        }

        return Html::tag("div", [
            "class" => "atom-toast-region",
            "data-position" => $this->position,
            "atom:transition" => true,
        ], Html::tag("div", Html::mergeAttributes([
            "class" => Html::classes("atom-toast toast show w-100 d-flex flex-wrap align-items-start", match ($this->variant) {
                "success", "info", "warning", "danger" => "bg-" . $this->variant . "-subtle text-" . $this->variant . "-emphasis",
                default => "",
            }, $this->class),
            "role" => $this->role,
        ], $this->attributes->all()), $this->renderBody(
            $this->contentHtml(),
            "toast-body flex-grow-1",
            "atom-toast__actions d-flex flex-wrap align-items-center gap-2 p-2 ms-auto",
        )));
    }

    private function contentHtml(): string
    {
        $content = "";

        if ($this->title !== "") {
            $content .= Html::tag("strong", ["class" => "d-block fw-bold"], Html::escape($this->title));
        }

        if ($this->description !== "") {
            $content .= Html::tag("p", ["class" => "mb-0 text-reset"], Html::escape($this->description));
        }

        if ($this->content !== null || $this->text !== "") {
            $content .= Html::tag("div", [], $this->message());
        }

        return $content;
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

        $this->title = $page->flashTitle();
        $this->description = $page->flashMessage();
        $this->variant = $page->flashVariant();
    }

    private function hasExplicitContent(): bool
    {
        return $this->title !== "" || $this->description !== "" || $this->text !== "" || $this->content !== null;
    }

    private function bindModel(): void
    {
        if ($this->model === null) {
            return;
        }

        if ($this->show === null) {
            $this->show = $this->model->show;
        }

        if ($this->hasExplicitContent()) {
            return;
        }

        $this->title = $this->model->title;
        $this->description = $this->model->description;
        $this->text = $this->model->text;
        $this->variant = $this->model->variant;
    }
}
