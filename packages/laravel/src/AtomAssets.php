<?php

declare(strict_types=1);

namespace Atom\Laravel;

use Atom\Client\Assets;
use Atom\Components\Components;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class AtomAssets
{
    private const SCRIPTS = ["atom.js", "morphdom.js", "atom-morphdom.js"];
    private const STYLES = [
        "tabler.min.css" => "/tabler/tabler.min.css",
        "atom-dialog.css" => "/css/dialog.css",
    ];

    public static function routes(): void
    {
        Route::get("/assets/{name}", self::class)
            ->whereIn("name", array_map(static fn (string $name): string => preg_quote($name), [
                ...self::SCRIPTS, ...array_keys(self::STYLES),
            ]))
            ->name("atom.asset");
    }

    public function __invoke(string $name): BinaryFileResponse
    {
        if (isset(self::STYLES[$name])) {
            return response()->file(Components::resourceDirectory() . self::STYLES[$name], ["Content-Type" => "text/css"]);
        }
        if (in_array($name, self::SCRIPTS, true)) {
            return response()->file(Assets::DIRECTORY . "/" . $name, ["Content-Type" => "application/javascript"]);
        }
        throw new NotFoundHttpException();
    }
}
