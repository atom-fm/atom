<?php

declare(strict_types=1);

namespace Atom\Page;

use RuntimeException;

final readonly class PageStateManager
{
    private const REDIRECT = "_atom_page_redirect";
    public PageStateOptions $options;

    public function __construct(private StateSessionInterface $session, ?PageStateOptions $options = null)
    {
        $this->options = $options ?? PageStateOptions::fromEnvironment();
    }

    public function store(): PageStateStoreInterface
    {
        $options = $this->options;
        $browser = null;
        if ($options->store === "page" || $options->encrypt) {
            $key = $options->key;
            if ($key === null || $key === "") {
                if ($options->store === "session") {
                    throw new RuntimeException("Encrypted session storage requires an independent ATOM_STATE_KEY.");
                }
                $key = $this->session->get("_atom_state_key");
                if ($key === null) {
                    $key = bin2hex(random_bytes(32));
                    $this->session->put("_atom_state_key", $key);
                }
            }
            if (!is_string($key) || !preg_match('/\A[0-9a-fA-F]{64}\z/', $key)) {
                throw new RuntimeException("ATOM_STATE_KEY must contain 64 hexadecimal characters.");
            }
            $browser = new BrowserPageStateStore(pack("H*", $key), $options->encrypt);
        }
        return $options->store === "session"
            ? new SessionPageStateStore($this->session, $browser, $options->historyCount, $options->historyBytes)
            : $browser;
    }

    public function load(string $scope, PageRequest $request): ?string
    {
        $token = $request->body["_state"] ?? null;
        if ($request->method === "GET") {
            $pending = $this->session->get(self::REDIRECT);
            if (($pending[0] ?? null) !== $scope) return null;
            $this->session->put(self::REDIRECT, null);
            $token = $pending[1];
        }
        if ($token === null || $token === "") return null;
        if (!is_string($token)) throw new InvalidPageStateException("Expected a page state token.");
        return $this->store()->load($scope, $token);
    }

    /** Carry a protected snapshot across a single non-XHR URI redirect. */
    public function redirect(string $scope, string $state): void
    {
        $this->session->put(self::REDIRECT, $state === "" ? null : [$scope, $this->store()->save($scope, $state)]);
    }

    public static function serialize(object $page, StateSerializerInterface $serializer, bool $encrypt): string
    {
        return $encrypt && $serializer instanceof RawJsonStateSerializerInterface
            ? $serializer->serializeJson($page) : $serializer->serialize($page);
    }

    public static function deserialize(object $page, StateSerializerInterface $serializer, ?string $state): void
    {
        // Older encrypted snapshots and internal navigation use Base64URL.
        if ($state !== null && str_starts_with($state, "{") && $serializer instanceof RawJsonStateSerializerInterface) {
            $serializer->deserializeJson($page, $state);
            return;
        }
        $serializer->deserialize($page, $state);
    }

    public function capture(string $scope, string $html, object $page, StateSerializerInterface $serializer): string
    {
        $state = self::serialize($page, $serializer, $this->options->encrypt);
        return $state === "" ? $html : self::inject($html, $this->store()->save($scope, $state));
    }

    public static function inject(string $html, string $state): string
    {
        if ($state === "") {
            return $html;
        }

        $meta = '<meta name="atom-state" content="' . htmlspecialchars($state, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8") . '">';

        if (str_contains($html, 'name="atom-state"')) {
            return preg_replace_callback('/<meta\s+name="atom-state"\s+content="[^"]*"\s*\/?>/i', static fn(): string => $meta, $html, 1) ?? $html;
        }

        $headEnd = stripos($html, "</head>");
        if ($headEnd !== false) {
            return substr_replace($html, "    {$meta}\n", $headEnd, 0);
        }

        return $meta . $html;
    }
}
