<?php

declare(strict_types=1);

namespace Atom\Components;

/** @internal */
trait FieldControlAttributes
{
    abstract protected function hasError(): bool;

    protected function fieldId(): string
    {
        return $this->id ?? FieldId::fromName($this->name);
    }

    protected function describedBy(): ?string
    {
        return $this->hasError() ? $this->fieldId() . "-error" : null;
    }

    /** @return array{aria-invalid: "true"|null, aria-describedby: string|null} */
    protected function validationAttributes(?string $additionalDescriptionId = null): array
    {
        $description = $this->describedBy();
        if ($additionalDescriptionId !== null) {
            $description = trim(($description ?? "") . " " . $additionalDescriptionId);
        }

        return [
            "aria-invalid" => $this->hasError() ? "true" : null,
            "aria-describedby" => $description,
        ];
    }
}
