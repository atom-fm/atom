<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Component\AttributeBag;
use Atom\View\Component\FromContext;
use Atom\View\Html;
use Atom\View\Component\ComponentInterface;

final class FieldError implements ComponentInterface
{
    #[FromContext("page")]
    public ?object $page = null;
    public AttributeBag $attributes;
    public string $name;
    public ?string $id = null;
    public string $class = "invalid-feedback d-block";

    public function render(): string
    {
        $message = FieldErrors::from($this->page)?->first($this->name);
        if ($message === null || $message === "") {
            return "";
        }

        $id = $this->id ?? FieldId::fromName($this->name) . "-error";

        return Html::tag("p", Html::mergeAttributes([
            "id" => $id,
            "class" => $this->class,
        ], isset($this->attributes) ? $this->attributes->all() : []), Html::escape($message));
    }
}
