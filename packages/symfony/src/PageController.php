<?php

declare(strict_types=1);

namespace Atom\Symfony;

use Atom\Page\CompiledPageRoute;
use Atom\Page\InvalidPageParameterException;
use Atom\Page\PageLifecycle;
use Atom\Page\PageStateManager;
use Atom\Page\StateSession;
use Closure;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/** @internal One service per route, with a fresh page for every render. */
final readonly class PageController
{
    /** @param Closure(): Page $create */
    public function __construct(
        private CompiledPageRoute $plan,
        private Closure $create,
        private PageResponder $responder,
        private UrlGeneratorInterface $router,
    ) {}

    public function __invoke(Request $request): Response
    {
        $name = $request->attributes->get("_route");
        $page = ($this->create)();
        try {
            $parameters = $this->plan->parameters($page, $request->attributes->all(), $request->query->all());
        } catch (InvalidPageParameterException $error) {
            if ($error->source === "route") {
                throw new NotFoundHttpException($error->getMessage(), $error);
            }
            throw new BadRequestHttpException($error->getMessage(), $error);
        }
        $page->useRoute($parameters, $this->router, $name);
        return $this->responder->respond(
            $request, $page, $name, $parameters,
            onUri: function (array $values, string $state) use ($page, $name, $request): ?Response {
                if ($page->status !== 200) {
                    return null;
                }
                $url = $this->router->generate($name, $values);
                $next = ($this->create)();
                $input = $this->plan->parameters(
                    $next,
                    array_intersect_key($values, $this->plan->placeholders),
                    array_diff_key($values, $this->plan->placeholders),
                );
                if ($request->headers->get("X-Requested-With") !== "Atom") {
                    $key = (new PageLifecycle($next, $name, parameters: $input))->key;
                    $session = $request->getSession();
                    $manager = new PageStateManager(new StateSession($session->get(...), $session->set(...)));
                    $manager->redirect($key, $state);
                    return new RedirectResponse($url, 303);
                }
                $next->useRoute($input, $this->router, $name);
                $response = $this->responder->respond($request, $next, $name, $input, snapshot: $state);
                $response->headers->set("X-Atom-Uri", $url);
                $response->headers->set("Cache-Control", "no-store");
                return $response;
            },
        );
    }
}
