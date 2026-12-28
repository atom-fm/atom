<?php

declare(strict_types=1);

namespace Atom\Authorization;

use Atom\Application;
use Atom\Identity\AuthenticatorInterface;
use Atom\Identity\IdentityInterface;
use Closure;
use LogicException;
use ReflectionMethod;

final readonly class Gate
{
    /** @var Closure(class-string): object */
    private Closure $resolve;

    /** @param (Closure(class-string): object)|null $resolve */
    public function __construct(
        private AuthenticatorInterface $authenticator,
        ?Closure $resolve,
        private ?IdentityInterface $user = null
    ) {
        $this->resolve = $resolve ?? throw new LogicException(
            "Register AuthorizationServices in Application::services() before checking permissions."
        );
    }

    public static function current(): self
    {
        $app = Application::$app ?? throw new LogicException("Authorization requires an initialized application.");
        return $app->getGate();
    }

    public function forUser(IdentityInterface $user): self
    {
        return new self($this->authenticator, $this->resolve, $user);
    }

    /** @param class-string|array{class-string, string} $ability */
    public function allows(string|array $ability, mixed ...$arguments): bool
    {
        $user = $this->user ?? $this->authenticator->identity();
        if ($user === null) {
            return false;
        }

        [$class, $method] = is_string($ability) ? [$ability, "__invoke"] : $ability;
        $policy = ($this->resolve)($class);
        if (!method_exists($policy, $method) || !(new ReflectionMethod($policy, $method))->isPublic()) {
            throw new LogicException("Authorization method {$class}::{$method} must be public and callable.");
        }

        $result = $policy->$method($user, ...$arguments);
        if (!is_bool($result)) {
            throw new LogicException("Authorization method {$class}::{$method} must return a boolean.");
        }
        return $result;
    }

    /** @param class-string|array{class-string, string} $ability */
    public function denies(string|array $ability, mixed ...$arguments): bool
    {
        return !$this->allows($ability, ...$arguments);
    }

    /** @param class-string|array{class-string, string} $ability */
    public function authorize(string|array $ability, mixed ...$arguments): void
    {
        if ($this->denies($ability, ...$arguments)) {
            throw new AuthorizationException();
        }
    }
}
