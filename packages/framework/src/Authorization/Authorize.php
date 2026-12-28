<?php

declare(strict_types=1);

namespace Atom\Authorization;

use Atom\Http\AccessFailure;
use Atom\Http\MiddlewareInterface;
use Atom\Http\Request;
use Atom\Http\RequestHandlerInterface;
use Atom\Http\Response;

final readonly class Authorize implements MiddlewareInterface
{
    /**
     * @param class-string|array{class-string, string} $ability
     * @param array<array-key, mixed> $arguments
     */
    private function __construct(private string|array $ability, private array $arguments) {}

    /** @param class-string|array{class-string, string} $ability */
    public static function gate(string|array $ability, mixed ...$arguments): self
    {
        return new self($ability, $arguments);
    }

    public function process(Request $request, RequestHandlerInterface $handler): Response
    {
        if (Gate::current()->denies($this->ability, ...$this->arguments)) {
            return AccessFailure::PermissionDenied->response($request);
        }
        return $handler->handle($request);
    }
}
