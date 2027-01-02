<?php

declare(strict_types=1);

namespace Atom\Tests\View\FormViewFixtures;

use Atom\Components\FormField;
use Atom\Page\Form;
use Atom\Validation\Rules\Required;

final class RenderedForm extends Form
{
    #[FormField("TextField", "Generated label")]
    #[Required]
    public string $name = "";

    public function heading(): string { return "Form heading"; }
}
