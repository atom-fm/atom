<?php

declare(strict_types=1);

namespace Atom\Page;

use Atom\Http\Request;
use Atom\Hydrator\Exception\HydrationException;
use Atom\Hydrator\HydrationContext;
use Atom\Hydrator\HydrationPlanFactory;
use Atom\Hydrator\RequestHydrator;
use Atom\Hydrator\ValueCoercer;
use Atom\Router\MatchedRoute;

/** Bind only explicitly attributed request inputs; leave services to DI. */
final readonly class PageConstructorParameterBinder
{
    private RequestHydrator $hydrator;

    public function __construct(
        ValueCoercer $coercer = new ValueCoercer(),
        private HydrationPlanFactory $plans = new HydrationPlanFactory()
    ) {
        $this->hydrator = new RequestHydrator($plans, $coercer);
    }

    /**
     * @param class-string<Page> $pageClass
     * @return array<string, mixed>
     */
    public function bind(string $pageClass, Request $request, ?MatchedRoute $route = null): array
    {
        $context = null;
        $parameters = [];
        foreach ($this->plans->for($pageClass)->constructorParameters as $target) {
            if ($target->source === null) {
                continue;
            }

            $context ??= HydrationContext::fromRequest($request, $route?->getRouteParams() ?? []);
            try {
                $parameters[$target->name] = $this->hydrator->bindParameter($target, $context, $pageClass);
            } catch (HydrationException $exception) {
                throw new PageActionException(
                    "Unable to bind constructor parameter '{$target->name}' on {$pageClass}. " . $exception->getMessage(),
                    previous: $exception
                );
            }
        }
        return $parameters;
    }
}
