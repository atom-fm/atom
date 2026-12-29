<?php

declare(strict_types=1);

namespace Atom\Page;

use Closure;
use LogicException;

final readonly class PageLifecycle
{
    public string $key;

    public function __construct(
        private object $page,
        ?string $scope = null,
        private StateSerializerInterface $serializer = new JsonStateSerializer(),
    ) {
        $identity = [$page::class];
        if ($scope !== null) {
            $identity[] = $scope;
        }
        $identity[] = (new UriBindings())->collect($page)["values"];
        $this->key = hash("sha256", serialize($identity));
    }

    /** Restore for a host error view without dispatching or saving. */
    public function restore(?string $state): void
    {
        $this->serializer->deserialize($this->page, $state);
    }

    /**
     * @param class-string $responseType Native action response class or interface
     * @param Closure(): (object|string) $render
     * @param Closure(?string): void $persist Null removes the session entry.
     */
    public function run(
        PageRequest $request,
        ?string $state,
        string $responseType,
        Closure $render,
        Closure $persist,
    ): object|string {
        if (!$request->isSupported()) {
            throw new InvalidPageActionInputException("Unsupported page request method.");
        }

        $this->restore($state);
        $result = null;
        if ($request->method === "POST") {
            if (!is_string($request->action)) {
                throw new InvalidPageActionInputException("Expected a page action expression.");
            }
            $dispatcher = new PageActionDispatcher();
            $call = $dispatcher->parse($request->action);
            $result = $dispatcher->dispatch($this->page, $call, $request->method)?->result;
            if ($result !== null && !$result instanceof $responseType) {
                throw new LogicException("Page actions must return {$responseType} or null.");
            }
        }

        $result ??= $render();
        $next = $this->serializer->serialize($this->page);
        if ($next !== "" || $state !== null) {
            $persist($next === "" ? null : $next);
        }
        return $result;
    }
}
