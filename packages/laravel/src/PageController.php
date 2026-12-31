<?php

declare(strict_types=1);

namespace Atom\Laravel;

use Atom\Page\CompiledPageRoute;
use Atom\Page\InvalidPageParameterException;
use Atom\Page\PageDescriptor;
use Atom\Page\PageParameter;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** @internal */
final class PageController
{
    public function __invoke(Request $request): Response
    {
        $route = $request->route();
        $metadata = $route->getAction("atomPage");
        $plan = new CompiledPageRoute(
            new PageDescriptor(...$metadata["descriptor"]),
            $metadata["placeholders"],
            $metadata["actionMethods"],
            array_map(static fn(array $field) => new PageParameter(...$field), $metadata["bindings"]),
        );
        /** @var RoutedPage $page */
        $page = app()->make($plan->descriptor->pageClass);
        try {
            $parameters = $plan->parameters($page, $route->parameters(), $request->query->all());
        } catch (InvalidPageParameterException $error) {
            if ($error->source === "route") {
                throw new NotFoundHttpException($error->getMessage(), $error);
            }
            throw new BadRequestHttpException($error->getMessage(), $error);
        }
        return $page->handlePage($request, $route->getName(), $parameters);
    }
}
