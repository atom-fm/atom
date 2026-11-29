<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Component\Fragment;
use Atom\View\Html;

/** @internal */
trait CardSections
{
    private function headerText(string $headingTag, ?string $href = null): string
    {
        $content = "";
        if ($this->title !== "") {
            $title = Html::escape($this->title);
            if ($href !== null) {
                $title = Html::tag("a", ["href" => $href, "class" => "link-primary"], $title);
            }

            $content .= Html::tag($headingTag, ["class" => "card-title mb-0"], $title);
        }

        if ($this->description !== "") {
            $content .= Html::tag("p", ["class" => "text-secondary mb-0"], Html::escape($this->description));
        }

        return $content;
    }

    private function renderBody(string $class): string
    {
        return Html::tag("div", ["class" => Html::classes("card-body", $class)], $this->content?->render() ?? "");
    }

    private function renderFooter(?Fragment $footer, string $alignment = ""): string
    {
        return $footer === null ? "" : Html::tag("footer", [
            "class" => Html::classes("card-footer d-flex flex-wrap", $alignment, "gap-2"),
        ], $footer->render());
    }
}
