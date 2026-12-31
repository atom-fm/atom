<?php

declare(strict_types=1);

namespace Atom\Page;

use Atom\Config\Env;
use Atom\Di\InjectionContext;
use Atom\Di\Injector;
use Atom\Http\Request;
use Atom\Session\SessionInterface;
use RuntimeException;

final readonly class PageStateTransport
{
    public function __construct(private Injector $injector, private InjectionContext $context) {}

    public function load(string $page, Request $request, ?string $token): ?string
    {
        if ($token === null || $token === "") return null;
        return $this->store()->load($page . "\0" . $request->getPath(), $token);
    }

    public function capture(Page $page, ?Request $request, PageStateSerializerInterface $serializer): string
    {
        $raw = $serializer instanceof JsonPageStateSerializer && Env::get("ATOM_STATE_ENCRYPT") === "1"
            && !$this->injector->has(PageStateStoreInterface::class);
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

        $mode = Env::get("ATOM_STATE_STORE", "page");
        $encrypt = Env::get("ATOM_STATE_ENCRYPT", "0");
        if (!in_array($mode, ["page", "session"], true) || !in_array($encrypt, ["0", "1"], true)) {
            throw new RuntimeException("Expected ATOM_STATE_STORE=page|session and ATOM_STATE_ENCRYPT=0|1.");
        }
        if ($mode === "session" && $encrypt === "0") {
            return $this->history();
        }

        $key = Env::get("ATOM_STATE_KEY");
        if ($key === null || $key === "") {
            if ($mode === "session") {
                throw new RuntimeException("Encrypted session storage requires an independent ATOM_STATE_KEY.");
            }
            $session = $this->session();
            $key = $session->get("_atom_state_key");
            if ($key === null) {
                $key = bin2hex(random_bytes(32));
                $session->put("_atom_state_key", $key);
            }
        }
        if (!is_string($key) || !preg_match('/\A[0-9a-fA-F]{64}\z/', $key)) {
            throw new RuntimeException("ATOM_STATE_KEY must contain 64 hexadecimal characters.");
        }
        $browser = new BrowserPageStateStore(pack("H*", $key), $encrypt === "1");
        return $mode === "session" ? $this->history($browser) : $browser;
    }

    private function history(?BrowserPageStateStore $protection = null): SessionPageStateStore
    {
        return new SessionPageStateStore(
            $this->session(),
            $protection,
            $this->limit("ATOM_STATE_HISTORY_COUNT", SessionPageStateStore::DEFAULT_COUNT),
            $this->limit("ATOM_STATE_HISTORY_BYTES", SessionPageStateStore::DEFAULT_BYTES)
        );
    }

    private function limit(string $name, int $default): int
    {
        $value = Env::get($name);
        if ($value === null) return $default;
        $limit = filter_var($value, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
        if ($limit === false) throw new RuntimeException("$name must be a positive integer.");
        return $limit;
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
