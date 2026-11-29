<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\Page\Page;
use Atom\View\Component\AttributeBag;
use Atom\View\Html;
use Atom\View\Component\ComponentInterface;

final class ValidationSummary implements ComponentInterface
{
    public Page $page;
    public AttributeBag $attributes;
    public string $class = "alert alert-danger mb-0";
    public string $title = "";
    public string $only = "";
    public string $except = "";

    public function render(): string
    {
        $errors = $this->filteredErrors();
        if ($errors === []) {
            return "";
        }

        $content = "";
        if ($this->title !== "") {
            $content .= Html::tag("p", ["class" => "alert-heading fw-semibold"], Html::escape($this->title));
        }

        $items = "";
        foreach ($errors as $error) {
            $items .= Html::tag("li", content: Html::escape($error->message));
        }

        $content .= Html::tag("ul", ["class" => "mb-0"], $items);

        return Html::tag("div", Html::mergeAttributes(
            ["class" => $this->class],
            isset($this->attributes) ? $this->attributes->all() : [],
        ), $content);
    }

    /**
     * @return list<object{field: string, message: string}>
     */
    private function filteredErrors(): array
    {
        $only = $this->fieldList($this->only);
        $except = $this->fieldList($this->except);

        return array_values(array_filter(
            $this->page->errors()->all(),
            static function (object $error) use ($only, $except): bool {
                if ($only !== [] && !in_array($error->field, $only, true)) {
                    return false;
                }

                return !in_array($error->field, $except, true);
            }
        ));
    }

    /**
     * @return list<string>
     */
    private function fieldList(string $value): array
    {
        if (trim($value) === "") {
            return [];
        }

        return array_values(array_filter(
            array_map(static fn(string $field): string => trim($field), explode(",", $value)),
            static fn(string $field): bool => $field !== ""
        ));
    }
}
