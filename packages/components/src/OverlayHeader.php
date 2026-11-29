<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Html;

/** @internal */
trait OverlayHeader
{
    private function renderHeader(
        string $labelId,
        string $descriptionId,
        string $headerClass,
        string $titleClass,
        string $closeClass,
    ): string {
        $heading = "";
        if ($this->title !== "") {
            $heading .= Html::tag("h2", ["id" => $labelId, "class" => $titleClass], Html::escape($this->title));
        }

        if ($this->description !== "") {
            $heading .= Html::tag("p", ["id" => $descriptionId, "class" => "text-secondary mb-0"], Html::escape($this->description));
        }

        $content = $heading === "" ? "" : Html::tag("div", ["class" => "d-grid gap-2"], $heading);
        if ($this->closable) {
            $content .= Html::tag("button", [
                "type" => "button",
                "class" => $closeClass,
                "aria-label" => $this->closeLabel,
                "atom:action" => $this->closeAction,
                "data-atom-overlay-close" => true,
            ]);
        }

        return $content === "" ? "" : Html::tag("header", ["class" => $headerClass], $content);
    }
}
