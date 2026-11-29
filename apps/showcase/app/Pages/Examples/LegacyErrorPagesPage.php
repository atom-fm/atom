<?php

declare(strict_types=1);

namespace Showcase\Pages\Examples;

use Atom\Http\Request;
use Atom\Http\Response;
use Atom\Page\PageRoute;
use Showcase\Pages\AppPage;

#[PageRoute("/components/error-pages", name: "showcase.components.error-pages")]
final class LegacyErrorPagesPage extends AppPage
{
    public function get(Request $request): Response
    {
        $query = http_build_query($request->query()->toArray(), encoding_type: PHP_QUERY_RFC3986);
        $target = "/examples/error-pages" . ($query === "" ? "" : "?" . $query);

        return (new Response())->redirect($target, 301);
    }
}
