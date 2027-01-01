<?php

declare(strict_types=1);

namespace Atom\Page;

use Atom\Di\InjectionContext;
use Atom\Di\Injector;
use Atom\Http\HttpException;
use Atom\Http\Request;
use Atom\Session\SessionInterface;
use RuntimeException;

final readonly class PageStateTransport
{
    public function __construct(private Injector $injector, private InjectionContext $context) {}

    public function load(string $page, Request $request, ?string $token): ?string
    {
        if ($token === null || $token === "") return null;
        try {
            return $this->store()->load($page . "\0" . $request->getPath(), $token);
        } catch (InvalidPageStateException $error) {
            throw new HttpException(400, $error->getMessage(), previous: $error);
        }
    }

    public function capture(Page $page, ?Request $request, PageStateSerializerInterface $serializer): string
    {
        $raw = $serializer instanceof JsonPageStateSerializer
            && !$this->injector->has(PageStateStoreInterface::class)
            && PageStateOptions::fromEnvironment()->encrypt;
        $state = $raw ? $serializer->serializeForEncryption($page) : $serializer->serialize($page);
        return $this->save($page, $request, $state);
    }

    public function save(Page $page, ?Request $request, string $state): string
    {
        if ($state === "") return "";
        return $this->store()->save($page::class . "\0" . ($request?->getPath() ?? ""), $state);
    }

    private function store(): PageStateStoreInterface
    {
        if ($this->injector->has(PageStateStoreInterface::class)) {
            return $this->injector->get(PageStateStoreInterface::class, $this->context);
        }

        return (new PageStateManager(new StateSession(
            fn(string $name) => $this->session()->get($name),
            fn(string $name, mixed $value) => $this->session()->put($name, $value),
        )))->store();
    }

    private function session(): SessionInterface
    {
        $session = $this->context->get(SessionInterface::class);
        if ($session instanceof SessionInterface) return $session;
        if (!$this->injector->has(SessionInterface::class)) {
            throw new RuntimeException("Configure ATOM_STATE_KEY for page state or register SessionServices.");
        }
        return $this->injector->get(SessionInterface::class, $this->context);
    }
}
