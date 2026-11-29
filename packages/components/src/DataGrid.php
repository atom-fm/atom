<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Component\AttributeBag;
use Atom\View\Component\ComponentInterface;
use Atom\View\Component\Fragment;
use Atom\View\Html;

final class DataGrid implements ComponentInterface
{
    public AttributeBag $attributes;
    public ?Fragment $content = null;
    public bool $horizontal = false;
    public int $columns = 0;
    public string $class = "";

    public function render(): string
    {
        return Html::tag("dl", Html::mergeAttributes([
            "class" => Html::classes(
                "datagrid mb-0",
                ["datagrid-horizontal" => $this->horizontal],
                $this->columns >= 1 && $this->columns <= 4 ? "datagrid-cols-" . $this->columns : "",
                $this->class,
            ),
        ], $this->attributes->all()), $this->content?->render() ?? "");
    }
}
