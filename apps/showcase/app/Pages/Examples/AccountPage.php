<?php

declare(strict_types=1);

namespace Showcase\Pages\Examples;

use Atom\Http\Request;
use Atom\Page\PageRoute;
use Showcase\Pages\AppPage;

#[PageRoute("/examples/account", name: "showcase.examples.account")]
final class AccountPage extends AppPage
{
    public string $title = "Account - Atom Components";

    public string $contentWidth = "full";
    public string $tab = "sign-in";

    public function get(Request $request): void
    {
        $tab = $request->query()->string("tab", "sign-in");
        $this->tab = in_array($tab, ["sign-in", "sign-up", "password-reset"], true) ? $tab : "sign-in";
    }
}
