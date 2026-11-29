<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\Validation\Rules\MaxLength;
use Atom\View\Component\AttributeBag;
use Atom\View\Component\ComponentInterface;
use Atom\View\Component\FromContext;
use Atom\View\Html;
use ReflectionClass;

abstract class FieldEntry implements ComponentInterface
{
    use FieldControlAttributes;

    #[FromContext("page")]
    public ?object $page = null;
    public AttributeBag $attributes;
    public string $name;
    public string $label = "";
    public ?string $id = null;
    public ?string $bind = null;
    public string $help = "";
    public string $class = "";
    public ?string $errorMessage = null;
    public ?string $errorRole = null;
    public string $invalidClass = "is-invalid";
    #[FromContext("model")]
    public mixed $model = null;

    public function render(): string
    {
        return $this->field($this->renderControl() . $this->help() . $this->error());
    }

    abstract protected function renderControl(): string;

    protected function field(string $content): string
    {
        $label = $this->label === "" ? "" : Html::tag("span", ["class" => "form-label"], Html::escape($this->label));

        return Html::tag("label", [
            "class" => "d-block",
            "for" => $this->fieldId(),
        ], $label . $content);
    }

    private function errors(): ?object
    {
        return FieldErrors::from($this->model) ?? FieldErrors::from($this->page);
    }

    protected function error(): string
    {
        $message = $this->errorMessage ?? $this->errors()?->first($this->boundName());

        return $message === null || $message === ""
            ? ""
            : Html::tag("p", ["id" => $this->fieldId() . "-error", "class" => "invalid-feedback d-block", "role" => $this->errorRole], Html::escape($message));
    }

    protected function help(): string
    {
        return $this->help === ""
            ? ""
            : Html::tag("p", ["id" => $this->fieldId() . "-help", "class" => "form-text"], Html::escape($this->help));
    }

    protected function fieldValue(): string
    {
        $value = $this->boundValue();
        return is_scalar($value) ? (string) $value : "";
    }

    protected function boundValue(): mixed
    {
        $property = $this->boundName();
        $field = $this->readField($this->model, $property);
        if (!$field["found"]) {
            $field = $this->readField($this->page, $property);
        }

        return $field["value"];
    }

    protected function floatingField(string $control): string
    {
        $label = Html::tag("label", ["for" => $this->fieldId()], Html::escape($this->label));
        return Html::tag("div", ["class" => "form-floating"], $control . $label) . $this->help() . $this->error();
    }

    protected function fieldClass(): string
    {
        return Html::classes($this->class, [$this->invalidClass => $this->hasError()]);
    }

    protected function hasError(): bool
    {
        if ($this->errorMessage !== null) {
            return $this->errorMessage !== "";
        }

        return $this->errors()?->has($this->boundName()) ?? false;
    }

    protected function describedBy(): ?string
    {
        $ids = [];

        if ($this->help !== "") {
            $ids[] = $this->fieldId() . "-help";
        }

        if ($this->hasError()) {
            $ids[] = $this->fieldId() . "-error";
        }

        return $ids === [] ? null : implode(" ", $ids);
    }

    protected function boundName(): string
    {
        return $this->bind ?? rtrim(str_replace(["[", "]"], [".", ""], $this->name), ".");
    }

    protected function inferredMaxLength(): ?int
    {
        if (array_key_exists("maxlength", array_change_key_case($this->attributes->all()))) {
            return null;
        }

        $target = $this->model ?? $this->page;
        $name = $this->boundName();
        if (!is_object($target)) {
            return null;
        }

        $class = new ReflectionClass($target);
        if (!$class->hasProperty($name)) {
            return null;
        }
        $property = $class->getProperty($name);
        if (!$property->isPublic() || $property->isStatic()) {
            return null;
        }

        $rule = $property->getAttributes(MaxLength::class)[0] ?? null;
        $limit = $rule?->newInstance()->value;

        return $limit !== null && $limit >= 0 ? $limit : null;
    }

    /** @return array{found: bool, value: mixed} */
    private function readField(mixed $target, string $path): array
    {
        // An array model may already use a literal dotted key.
        if (is_array($target) && array_key_exists($path, $target)) {
            return ["found" => true, "value" => $target[$path]];
        }

        foreach (explode(".", $path) as $property) {
            if (is_array($target) && array_key_exists($property, $target)) {
                $target = $target[$property];
            } elseif (is_object($target) && isset($target->{$property})) {
                $target = $target->{$property};
            } else {
                return ["found" => false, "value" => null];
            }
        }

        return ["found" => true, "value" => $target];
    }
}
