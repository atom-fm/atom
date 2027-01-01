<?php

declare(strict_types=1);

namespace Atom\Page;

use Closure;
use LogicException;
use ReflectionClass;
use ReflectionProperty;

final readonly class PageLifecycle
{
    public string $key;

    public function __construct(
        private object $page,
        ?string $scope = null,
        private StateSerializerInterface $serializer = new JsonStateSerializer(),
        private ?PageParameters $parameters = null,
    ) {
        $identity = [$page::class];
        if ($scope !== null) {
            $identity[] = $scope;
        }
        $identity[] = $parameters?->identity ?? (new UriBindings())->collect($page)["values"];
        $this->key = hash("sha256", serialize($identity));
    }

    /** Restore for a host error view without dispatching or saving. */
    public function restore(?string $state): void
    {
        PageStateManager::deserialize($this->page, $this->serializer, $state);
    }

    /**
     * The host applies the supplied HTML filter only to rendered pages.
     * A snapshot passed directly by the host is trusted internal URI navigation.
     */
    public function respond(
        PageRequest $request,
        ?string $snapshot,
        string $responseType,
        Closure $render,
        PageStateManager $manager,
        ?Closure $onInvalidForm = null,
        ?Closure $onSaved = null,
        ?Closure $initialize = null,
        ?Closure $onUri = null,
    ): object|string {
        try {
            $state = $snapshot ?? $manager->load($this->key, $request);
        } catch (InvalidPageStateException $error) {
            throw new InvalidPageActionInputException($error->getMessage(), previous: $error);
        }
        $finish = fn(string $html) => $manager->capture($this->key, $html, $this->page, $this->serializer);
        return $this->run($request, $state, $responseType, fn() => $render($finish), null,
            $onInvalidForm, $onSaved, $initialize, $onUri);
    }

    /**
     * @param null|Closure(): void $initialize Runs after state and request properties, before action dispatch.
     * @param null|Closure(array, string): (object|string|null) $onUri Render or redirect with the new URL values and snapshot.
     * @param class-string $responseType Native action response class or interface
     * @param Closure(): (object|string) $render
     * @param null|Closure(?string): void $persist Null removes the session entry.
     * @param null|Closure(ActionResult): object $onSaved Translate the outcome into a native response.
     * @param null|Closure(): void $onInvalidForm Set the host response status before rendering.
     */
    public function run(
        PageRequest $request,
        ?string $state,
        string $responseType,
        Closure $render,
        ?Closure $persist,
        ?Closure $onInvalidForm = null,
        ?Closure $onSaved = null,
        ?Closure $initialize = null,
        ?Closure $onUri = null,
    ): object|string {
        if (!$request->isSupported()) {
            throw new InvalidPageActionInputException("Unsupported page request method.");
        }

        $this->restore($state);
        $this->parameters?->bind($this->page);
        $initialize?->__invoke();
        $result = null;
        if ($request->method === "POST") {
            if (!is_string($request->action)) {
                throw new InvalidPageActionInputException("Expected a page action expression.");
            }
            $dispatcher = new PageActionDispatcher();
            $call = $dispatcher->parse($request->action);
            $forms = [];
            $result = $dispatcher->dispatch(
                $this->page,
                $call,
                $request->method,
                beforeInvoke: function (object $target) use ($request, &$forms): void {
                    $forms = $this->formsForAction($target);
                    foreach ($forms as $form) {
                        $form->bind($request->body);
                    }
                },
            )?->result;
            $invalid = array_any($forms, static fn(BoundForm $form) => $form->errors()->failed());
            if ($result === null && $invalid) {
                $onInvalidForm?->__invoke();
            }
            if ($result instanceof ActionResult && $onSaved !== null) {
                $result = $onSaved($result);
            }
            if ($result !== null && !$result instanceof $responseType) {
                throw new LogicException("Page actions must return {$responseType} or null.");
            }
            if ($result === null && !$invalid && $onUri !== null && $this->parameters?->route !== null
                && (new UriBindings())->hasBindings($this->page)) {
                $navigation = $onUri(
                    $this->parameters->urlValues($this->page),
                    $this->serializer->serialize($this->page),
                );
                if ($navigation !== null) {
                    // The host persists the fresh snapshot under the destination identity.
                    return $navigation;
                }
            }
        }

        $result ??= $render();
        if ($persist === null) return $result;
        $next = $this->serializer->serialize($this->page);
        if ($next !== "" || $state !== null) {
            $persist($next === "" ? null : $next);
        }
        return $result;
    }

    /** @return list<BoundForm> */
    private function formsForAction(object $target): array
    {
        if ($target !== $this->page) {
            return $target instanceof BoundForm ? [$target] : [];
        }

        static $properties = [];
        $models = $properties[$target::class] ??= array_filter(
            (new ReflectionClass($target))->getProperties(ReflectionProperty::IS_PUBLIC),
            static fn(ReflectionProperty $property): bool => !$property->isStatic()
                && $property->getAttributes(FormModel::class) !== [],
        );
        if ($models === []) {
            // Preserve the original convention for pages without explicit form models.
            $form = get_object_vars($target)["form"] ?? null;
            return $form instanceof BoundForm ? [$form] : [];
        }

        $forms = [];
        foreach ($models as $property) {
            if (!$property->isInitialized($target)) {
                throw new LogicException("Initialize form model " . $target::class . "::{$property->name} before dispatch.");
            }
            $model = $property->getValue($target);
            if ($model === null) {
                continue;
            }
            if (!$model instanceof BoundForm) {
                throw new LogicException("Form model " . $target::class . "::{$property->name} must extend BoundForm.");
            }
            $forms[] = $model;
        }
        return $forms;
    }
}
