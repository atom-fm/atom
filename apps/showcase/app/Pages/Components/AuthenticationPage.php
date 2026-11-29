<?php

declare(strict_types=1);

namespace Showcase\Pages\Components;

use Atom\Http\Response;
use Atom\Page\PageRoute;
use Showcase\Pages\AppPage;

#[PageRoute("/components/authentication/{example}", name: "showcase.components.authentication")]
final class AuthenticationPage extends AppPage
{
    public function get(string $example): Response
    {
        if (!in_array($example, ["sign-in", "sign-up", "password-reset"], true)) {
            return (new Response())->status(404)->content("Authentication example not found.");
        }

        return (new Response())->redirect("/examples/account?tab=" . $example, 301);
    }
}
