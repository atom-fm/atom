<?php

declare(strict_types=1);

namespace Atom\Yii3;

use Atom\Client\Assets;
use Atom\Components\Components;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Yiisoft\Router\Route;

final readonly class AtomAssets
{
    public function __construct(
        private ResponseFactoryInterface $responses,
        private StreamFactoryInterface $streams,
    ) {}

    /** @return list<Route> */
    public static function routes(): array
    {
        return [
            Route::get("/assets/morphdom.js")->action([self::class, "morphdom"])->name("assets.morphdom"),
            Route::get("/assets/atom-morphdom.js")->action([self::class, "morphdomAdapter"])->name("assets.atom-morphdom"),
            Route::get("/assets/atom.js")->action([self::class, "client"])->name("assets.atom"),
            Route::get("/assets/tabler.min.css")->action([self::class, "tabler"])->name("assets.tabler"),
            Route::get("/assets/atom-dialog.css")->action([self::class, "dialog"])->name("assets.atom-dialog"),
        ];
    }

    public function client(): ResponseInterface
    {
        return $this->file(Assets::DIRECTORY . "/atom.js", "application/javascript");
    }

    public function morphdom(): ResponseInterface
    {
        return $this->file(Assets::DIRECTORY . "/morphdom.js", "application/javascript");
    }

    public function morphdomAdapter(): ResponseInterface
    {
        return $this->file(Assets::DIRECTORY . "/atom-morphdom.js", "application/javascript");
    }

    public function tabler(): ResponseInterface
    {
        return $this->file(Components::resourceDirectory() . "/tabler/tabler.min.css", "text/css");
    }

    public function dialog(): ResponseInterface
    {
        return $this->file(Components::resourceDirectory() . "/css/dialog.css", "text/css");
    }

    private function file(string $path, string $contentType): ResponseInterface
    {
        return $this->responses->createResponse()
            ->withHeader("Content-Type", $contentType . "; charset=UTF-8")
            ->withBody($this->streams->createStreamFromFile($path));
    }
}
