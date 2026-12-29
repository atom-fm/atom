<?php

declare(strict_types=1);

namespace Atom\Page;

/** Opt-in binding for flat HTML text fields. Keep services and record IDs off the list. */
abstract class BoundForm
{
    private FormErrors $validation;

    /** @return list<string> Names of writable string properties. */
    abstract protected function fields(): array;

    /** @param array<string, mixed> $body */
    final public function bind(array $body): void
    {
        $this->validation = new FormErrors();
        foreach ($this->fields() as $name) {
            $value = $body[$name] ?? null;
            $this->{$name} = is_string($value) ? trim($value) : "";
        }
    }

    final public function errors(): FormErrors
    {
        return $this->validation ??= new FormErrors();
    }

    /** @param array<string, list<string>> $messages */
    final protected function validationResult(array $messages): bool
    {
        $this->validation = new FormErrors($messages);
        return !$this->validation->failed();
    }
}
