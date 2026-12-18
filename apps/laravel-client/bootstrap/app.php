<?php

declare(strict_types=1);

use Atom\Components\Components;
use Illuminate\Foundation\Application;
use Illuminate\View\Compilers\BladeCompiler;

$app = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(web: __DIR__ . "/../routes/web.php")
    ->withMiddleware()
    ->withExceptions()
    ->create();

$app->afterResolving("blade.compiler", static function (BladeCompiler $blade): void {
    // Protect Atom expressions from Blade. Only literal view source is encoded at compile time.
    $blade->prepareStringsForCompilationUsing(static fn (string $source): string => preg_replace_callback(
        '/^[ \t]*@atom[ \t]*\R(.*?)^[ \t]*@endatom[ \t]*(?=\r?$)/ms',
        static fn (array $match): string => "@php echo \\" . Components::class
            . "::renderer()->renderString(base64_decode('" . base64_encode($match[1]) . "'), get_defined_vars()); @endphp",
        $source
    ));
});

return $app;
