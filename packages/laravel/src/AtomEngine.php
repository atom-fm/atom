<?php

declare(strict_types=1);

namespace Atom\Laravel;

use Atom\View\Render\ViewRenderer;
use Illuminate\Contracts\View\Engine;

final readonly class AtomEngine implements Engine
{
    public function __construct(private ViewRenderer $renderer) {}

    public function get($path, array $data = []): string
    {
        return $this->renderer->renderFile($path, $data);
    }

    public static function compileBlocks(string $source): string
    {
        // Hide literal Atom expressions from Blade until the compiled view runs.
        return preg_replace_callback(
            '/^[ \t]*@atom[ \t]*\R(.*?)^[ \t]*@endatom[ \t]*(?=\r?$)/ms',
            static fn (array $match): string => "@php echo app(\\" . ViewRenderer::class
                . "::class)->renderString(base64_decode('" . base64_encode($match[1]) . "'), get_defined_vars()); @endphp",
            $source,
        );
    }
}
