<?php

declare(strict_types=1);

namespace Showcase\Pages\Components;

use Atom\Page\PageRoute;
use Showcase\Pages\AppPage;

#[PageRoute("/components/password-strength", name: "showcase.components.password-strength")]
final class PasswordStrengthPage extends AppPage
{
    public string $title = "Password Strength - Atom Components";
}
