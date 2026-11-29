<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Component\AttributeBag;
use Atom\View\Component\FromContext;

trait FieldComponent
{
    use FieldControlAttributes;

    #[FromContext("page")]
    public ?object $page = null;
    public string $name;
    public ?string $id = null;
    public ?string $value = null;
    public string $class = "";
    public string $invalidClass = "is-invalid";
    public AttributeBag $attributes;

    private function fieldValue(): string
    {
        if ($this->value !== null) {
            return $this->value;
        }

        if ($this->page === null || !property_exists($this->page, $this->name)) {
            return "";
        }

        $value = $this->page->{$this->name};

        return is_scalar($value) || $value === null ? (string) $value : "";
    }

    private function fieldClass(): string
    {
        $classes = trim($this->class);
        if ($this->hasError()) {
            $classes = trim($classes . " " . $this->invalidClass);
        }

        return $classes;
    }

    protected function hasError(): bool
    {
        return FieldErrors::from($this->page)?->has($this->name) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    private function extraAttributes(): array
    {
        return isset($this->attributes) ? $this->attributes->all() : [];
    }
}
