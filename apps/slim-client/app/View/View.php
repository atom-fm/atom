<?php

declare(strict_types=1);

namespace App\View;

use Atom\View\Render\ViewRenderer;
use InvalidArgumentException;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;

final readonly class View
{
    public function __construct(private ViewRenderer $renderer, private ResponseFactoryInterface $responses)
    {
    }

    /** @param array<string, mixed> $data */
    public function render(string $name, array $data = [], int $status = 200): ResponseInterface
    {
        if (!preg_match('~\A[A-Za-z0-9_-]+(?:/[A-Za-z0-9_-]+)*\z~', $name)) {
            throw new InvalidArgumentException("Invalid view name: {$name}");
        }

        $response = $this->responses->createResponse($status);
        $response->getBody()->write($this->renderer->renderFile(dirname(__DIR__) . "/Views/{$name}.atom.html", $data));

        return $response->withHeader("Content-Type", "text/html; charset=utf-8");
    }
}
