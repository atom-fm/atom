<?php

declare(strict_types=1);

namespace Atom\Security;

use Atom\View\Component\ComponentInterface;
use Atom\View\Html;

final readonly class CsrfField implements ComponentInterface
{
    public function __construct(private CsrfTokenManagerInterface $tokens)
    {
    }

    public function render(): string
    {
        return Html::voidTag("input", [
            "type" => "hidden",
            "name" => CsrfTokenManagerInterface::FIELD_NAME,
            "value" => $this->tokens->token(),
        ]);
    }
}
