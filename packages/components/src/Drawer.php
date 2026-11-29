<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Component\AttributeBag;
use Atom\View\Component\ComponentInterface;
use Atom\View\Component\Fragment;
use Atom\View\Html;

final class Drawer implements ComponentInterface
{
    use OverlayHeader;

    public ?Fragment $content = null;

    public ?Fragment $actions = null;

    public ?DrawerModel $model = null;

    public AttributeBag $attributes;

    public ?bool $show = null;

    public string $title = "";

    public string $description = "";

    public string $label = "";

    public string $position = "end";
    public bool $floating = false;

    public string $size = "md";

    public string $class = "";

    public bool $closable = true;

    public string $closeAction = "closeDrawer";

    public string $closeLabel = "Close drawer";

    public function render(): string
    {
        $this->bindModel();

        if ($this->show !== true) {
            return "";
        }

        $labelId = $this->labelId();
        $descriptionId = $labelId . "-description";
        $drawer = Html::tag("section", Html::mergeAttributes([
            "class" => Html::classes("atom-drawer offcanvas show position-relative", $this->class),
            "role" => "dialog",
            "aria-modal" => "true",
            "tabindex" => "-1",
            "aria-labelledby" => $this->title === "" ? null : $labelId,
            "aria-describedby" => $this->description === "" ? null : $descriptionId,
            "aria-label" => $this->title === "" ? $this->label : null,
            "data-size" => $this->size,
        ], $this->attributes->all()), $this->body($labelId, $descriptionId));

        return Html::tag("div", [
            "class" => Html::classes("atom-drawer-backdrop", ["atom-drawer-floating" => $this->floating]),
            "data-position" => $this->position,
            "atom:transition" => true,
        ], $drawer);
    }

    private function body(string $labelId, string $descriptionId): string
    {
        $content = $this->renderHeader(
            $labelId,
            $descriptionId,
            "offcanvas-header align-items-start gap-2 border-bottom",
            "offcanvas-title",
            "btn-close ms-auto flex-shrink-0",
        );

        $content .= Html::tag("div", ["class" => "offcanvas-body"], $this->content?->render() ?? "");

        if ($this->actions !== null) {
            $content .= Html::tag("footer", ["class" => "border-top p-3 d-flex flex-wrap justify-content-end gap-2"], $this->actions->render());
        }

        return $content;
    }

    private function labelId(): string
    {
        return "drawer-" . substr(md5($this->title . "|" . $this->description), 0, 10);
    }

    private function bindModel(): void
    {
        if ($this->model !== null && $this->show === null) {
            $this->show = $this->model->show;
        }
    }
}
