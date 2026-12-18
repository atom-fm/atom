<?php

declare(strict_types=1);

namespace Atom\Page;

use Atom\Di\Attributes\Inject;
use Atom\Http\Request;
use Atom\Hydrator\Exception\HydrationException;
use Atom\Hydrator\HydrationContext;
use Atom\Hydrator\HydrationTarget;
use Atom\Hydrator\RequestHydrator;
use Atom\Hydrator\ValueCoercer;
use Atom\Router\MatchedRoute;
use ReflectionMethod;

final readonly class PageActionParameterBinder
{
    private RequestHydrator $hydrator;

    public function __construct(
        private ValueCoercer $coercer = new ValueCoercer(),
        ?RequestHydrator $hydrator = null
    ) {
        $this->hydrator = $hydrator ?? new RequestHydrator(coercer: $coercer);
    }

    /**
     * @return array<string, mixed>
     */
    public function bind(
        Page $page,
        Request $request,
        MatchedRoute $route,
        PageActionCall $call,
        ReflectionMethod $method
    ): array {
        $this->assertArgumentCount($call, $method);

        $context = null;
        $parameters = [];

        foreach ($method->getParameters() as $index => $parameter) {
            if ($parameter->getAttributes(Inject::class) !== []) {
                continue;
            }

            $context ??= HydrationContext::fromRequest($request, $route->getRouteParams());
            $target = HydrationTarget::fromParameter($parameter);
            try {
                if (array_key_exists($index, $call->arguments)) {
                    $value = $call->arguments[$index];
                } elseif ($target->source !== null) {
                    $parameters[$target->name] = $this->hydrator->bindParameter($target, $context, $page::class);
                    continue;
                } else {
                    $source = $context->handlerSource($target, includeBody: true);
                    if ($source === null) {
                        continue;
                    }
                    $value = $context->get($source, $target->name);
                    if ($value === null && $target->hasDefaultValue) {
                        continue;
                    }
                }

                $parameters[$target->name] = $this->coercer->coerce($value, $target, $page::class);
            } catch (HydrationException $exception) {
                throw new InvalidPageActionInputException(
                    "Unable to bind parameter '{$target->name}' for page action " .
                    $method->getDeclaringClass()->getName() . "::" . $method->getName() . "(). " .
                    $exception->getMessage(),
                    previous: $exception
                );
            }
        }

        return $parameters;
    }

    private function assertArgumentCount(PageActionCall $call, ReflectionMethod $method): void
    {
        if (count($call->arguments) <= $method->getNumberOfParameters()) {
            return;
        }

        throw new InvalidPageActionInputException(
            "Page action '{$call->fullName()}' was called with " . count($call->arguments) .
            " argument(s), but " . $method->getDeclaringClass()->getName() . "::" . $method->getName() .
            "() accepts " . $method->getNumberOfParameters() . "."
        );
    }
}
