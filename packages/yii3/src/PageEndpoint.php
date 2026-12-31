<?php

declare(strict_types=1);

namespace Atom\Yii3;

use Atom\Page\CompiledPageRoute;
use Atom\Page\InvalidPageParameterException;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Injector\Injector;
use Yiisoft\Router\CurrentRoute;
use Yiisoft\Router\UrlGeneratorInterface;

/** @internal Translates the current Yii route into a fresh page. */
final readonly class PageEndpoint
{
    private Injector $injector;

    public function __construct(
        ContainerInterface $container,
        private CurrentRoute $route,
        private UrlGeneratorInterface $urls,
        private PageResponder $responder,
        private ResponseFactoryInterface $responses,
    ) {
        $this->injector = new Injector($container);
    }

    public function handle(ServerRequestInterface $request, CompiledPageRoute $plan): ResponseInterface
    {
        $name = $this->route->getName() ?? throw new \LogicException("Expected a named Yii route.");
        /** @var RoutedPage $page */
        $page = $this->injector->make($plan->descriptor->pageClass);
        try {
            $parameters = $plan->parameters($page, $this->route->getArguments(), $request->getQueryParams());
        } catch (InvalidPageParameterException $error) {
            return $this->responses->createResponse($error->source === "route" ? 404 : 400);
        }
        $page->useRoute($parameters, $this->urls, $name);
        return $this->responder->respond(
            $request, $page, scope: $name, parameters: $parameters,
            onUri: function (array $values, string $state) use ($page, $plan, $request, $name): ?ResponseInterface {
                if ($page->status !== 200) {
                    return null;
                }
                $url = $this->urls->generate($name, $values);
                /** @var RoutedPage $next */
                $next = $this->injector->make($plan->descriptor->pageClass);
                $input = $plan->parameters(
                    $next,
                    array_intersect_key($values, $plan->placeholders),
                    array_diff_key($values, $plan->placeholders),
                );
                $next->useRoute($input, $this->urls, $name);
                return $this->responder->navigate($request, $next, $name, $input, $state, $url);
            },
        );
    }
}
