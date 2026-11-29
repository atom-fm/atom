<?php

declare(strict_types=1);

namespace Showcase\Pages\Components;

use Atom\Http\Request;
use Atom\Http\Response;
use Atom\Page\PageRoute;
use Showcase\Pages\AppPage;

#[PageRoute("/components/forms", name: "showcase.components.forms")]
final class LegacyFormsPage extends AppPage
{
    public function get(Request $request): Response
    {
        $query = http_build_query($request->query()->toArray(), encoding_type: PHP_QUERY_RFC3986);
        $target = "/components/form-binding" . ($query === "" ? "" : "?" . $query);

        return (new Response())->redirect($target, 301);
    }
}
