<?php

declare(strict_types=1);

use Atom\Yii3\AtomAssets;
use App\Web\Catalogue\CatalogueController;
use Yiisoft\Router\Group;
use Yiisoft\Router\Route;

$tests = [];
if (getenv("ATOM_BROWSER_TESTS") === "1" && PHP_SAPI === "cli-server") {
    require_once dirname(__DIR__, 3) . "/tests/state/Yii3.php";
    $state = static fn (
        \Psr\Http\Message\ServerRequestInterface $request,
        \Atom\Yii3\PageResponder $pages,
    ) => $pages->respond($request, new \BrowserTests\Yii3\StatePage());
    $tests[] = Route::get("/browser-state")->action($state);
    $tests[] = Route::post("/browser-state")->action($state);
}

return [
    ...$tests,
    Group::create()->routes(...AtomAssets::routes()),
    Group::create()->routes(
        Route::get('/products/{id:[0-9]+}/edit')->action([CatalogueController::class, 'edit'])->name('products.edit'),
        Route::post('/products/{id:[0-9]+}/edit')->action([CatalogueController::class, 'edit'])->name('products.update'),
        Route::get('/products/{id:[0-9]+}/delete')->action([CatalogueController::class, 'delete'])->name('products.confirm-delete'),
        Route::post('/products/{id:[0-9]+}/delete')->action([CatalogueController::class, 'delete'])->name('products.delete'),
        Route::get('/')->action([CatalogueController::class, 'index'])->name('home'),
        Route::get('/products')->action([CatalogueController::class, 'index'])->name('products'),
        Route::get('/products/new')->action([CatalogueController::class, 'create'])->name('products.create'),
        Route::post('/products/new')->action([CatalogueController::class, 'create'])->name('products.store'),
    ),
];
