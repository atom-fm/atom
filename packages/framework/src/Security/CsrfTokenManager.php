<?php

declare(strict_types=1);

namespace Atom\Security;

use Atom\Session\SessionInterface;

final readonly class CsrfTokenManager implements CsrfTokenManagerInterface
{
    private const SESSION_KEY = "_atom_csrf_token";
    private const TOKEN_PATTERN = '/^[a-f0-9]{64}$/D';

    public function __construct(private SessionInterface $session)
    {
    }

    public function token(): string
    {
        $token = $this->currentToken();
        return $token ?? $this->refresh();
    }

    public function refresh(): string
    {
        $token = bin2hex(random_bytes(32));
        $this->session->put(self::SESSION_KEY, $token);
        return $token;
    }

    public function validate(?string $token): bool
    {
        if ($token === null || preg_match(self::TOKEN_PATTERN, $token) !== 1) {
            return false;
        }

        $current = $this->currentToken();
        return $current !== null && hash_equals($current, $token);
    }

    public function clear(): void
    {
        $this->session->remove(self::SESSION_KEY);
    }

    private function currentToken(): ?string
    {
        $token = $this->session->get(self::SESSION_KEY);
        return is_string($token) && preg_match(self::TOKEN_PATTERN, $token) === 1 ? $token : null;
    }
}
