<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Component\AttributeBag;
use Atom\View\Component\ComponentInterface;
use Atom\View\Component\Fragment;
use Atom\View\Html;

final class Dialog implements ComponentInterface
{
    use OverlayHeader;

    public ?Fragment $content = null;
    public ?Fragment $actions = null;
    public ?DialogModel $model = null;
    public AttributeBag $attributes;
    public ?bool $show = null;
    public string $title = "";
    public string $description = "";
    public string $class = "";
    public string $label = "";
    public string $size = "";
    public bool $closable = false;
    public string $closeAction = "closeDialog";
    public string $closeLabel = "Close dialog";

    public function render(): string
    {
        $this->bindModel();

        if (!$this->shouldShow()) {
            return "";
        }

        $labelId = $this->labelId();
        $descriptionId = $this->descriptionId();
        $content = Html::tag("section", Html::mergeAttributes([
            "class" => Html::classes("atom-dialog modal-content", $this->class),
            "role" => "dialog",
            "aria-modal" => "true",
            "tabindex" => "-1",
            "aria-labelledby" => $this->title === "" ? null : $labelId,
            "aria-describedby" => $this->description === "" ? null : $descriptionId,
            "aria-label" => $this->title === "" ? $this->label : null,
            "data-size" => $this->size,
        ], $this->attributes->all()), $this->body($labelId, $descriptionId));

        return Html::tag("div", [
            "class" => "atom-dialog-backdrop modal",
            "atom:transition" => true,
        ], $content);
    }

    private function body(string $labelId, string $descriptionId): string
    {
        $content = $this->renderHeader(
            $labelId,
            $descriptionId,
            "modal-header align-items-start gap-2",
            "modal-title",
            "btn-close flex-shrink-0",
        );

        $content .= Html::tag("div", ["class" => "modal-body"], $this->content?->render() ?? "");

        if ($this->actions !== null) {
            $content .= Html::tag("footer", ["class" => "modal-footer"], $this->actions->render());
        }

        return $content;
    }

    private function labelId(): string
    {
        return "dialog-" . substr(md5($this->title . "|" . $this->description), 0, 10);
    }

    private function descriptionId(): string
    {
        return $this->labelId() . "-description";
    }

    private function bindModel(): void
    {
        if ($this->model !== null && $this->show === null) {
            $this->show = $this->model->show;
        }
    }

    private function shouldShow(): bool
    {
        return $this->show === true;
    }
}
