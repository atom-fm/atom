<?php

declare(strict_types=1);

namespace Atom\View\Component;

use Atom\View\Ast\TemplateNode;
use Atom\View\Parser\ViewParser;
use Atom\View\Render\ViewRenderException;
use Atom\View\Templates;

/** @internal Created from a registered file, never from a caller-supplied attribute. */
final class TemplateOnlyComponent implements ComponentInterface
{
    /** @var array<string, mixed> */
    private array $inputs = [];

    public function __construct(private readonly string $path)
    {
    }

    public function set(string $name, mixed $value): void
    {
        if (!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/D', $name)) {
            throw new ViewRenderException("Invalid component input '{$name}'.");
        }
        if (in_array($name, ["this", "context", "component"], true) || array_key_exists($name, $this->inputs)) {
            throw new ViewRenderException("Reserved or duplicate component input '{$name}'.");
        }
        $this->inputs[$name] = $value;
    }

    /** @return array<string, mixed> */
    public function variables(): array
    {
        return $this->inputs + ["content" => null];
    }

    public function render(): TemplateNode
    {
        return Templates::rememberComponent(
            $this->path,
            self::class,
            fn(): TemplateNode => (new ViewParser())->parseFile($this->path)
        );
    }
}
