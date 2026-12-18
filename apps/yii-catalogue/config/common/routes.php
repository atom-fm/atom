<?php

declare(strict_types=1);

use App\Web\Assets\AtomAssets;
use App\Web\Catalogue\CatalogueController;
use Yiisoft\Router\Group;
use Yiisoft\Router\Route;

return [
    Group::create()->routes(
        Route::get('/assets/morphdom.js')->action([AtomAssets::class, 'morphdom'])->name('assets.morphdom'),
        Route::get('/assets/atom-morphdom.js')->action([AtomAssets::class, 'morphdomAdapter'])->name('assets.atom-morphdom'),
        Route::get('/assets/atom.js')->action([AtomAssets::class, 'client'])->name('assets.atom'),
        Route::get('/assets/tabler.min.css')->action([AtomAssets::class, 'tabler'])->name('assets.tabler'),
        Route::get('/assets/atom-dialog.css')->action([AtomAssets::class, 'dialog'])->name('assets.atom-dialog'),
        Route::get('/products/{id:[0-9]+}/edit')->action([CatalogueController::class, 'edit'])->name('products.edit'),
        Route::post('/products/{id:[0-9]+}/edit')->action([CatalogueController::class, 'update'])->name('products.update'),
        Route::get('/products/{id:[0-9]+}/delete')->action([CatalogueController::class, 'confirmDelete'])->name('products.confirm-delete'),
        Route::post('/products/{id:[0-9]+}/delete')->action([CatalogueController::class, 'delete'])->name('products.delete'),
        Route::get('/')->action([CatalogueController::class, 'index'])->name('home'),
        Route::get('/products')->action([CatalogueController::class, 'index'])->name('products'),
        Route::get('/products/new')->action([CatalogueController::class, 'create'])->name('products.create'),
        Route::post('/products/new')->action([CatalogueController::class, 'store'])->name('products.store'),
    ),
];
