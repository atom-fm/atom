<?php

declare(strict_types=1);

use App\Pages\NotesPage;
use App\Pages\ProductFormPage;
use App\Pages\ProductsPage;
use Atom\Laravel\AtomAssets;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Workshop\Products;

AtomAssets::routes();

if (getenv("ATOM_BROWSER_TESTS") === "1" && PHP_SAPI === "cli-server") {
    require_once dirname(__DIR__, 2) . "/tests/state/Laravel.php";
    Route::match(["GET", "POST"], "/browser-state", static fn () => new \BrowserTests\Laravel\StatePage());
}

Route::match(["GET", "POST"], "/", static fn (Request $request) => new NotesPage($request))->name("notes");
Route::get("/archive", static fn (Request $request) => new NotesPage($request, archive: true))->name("archive");

view()->addNamespace("catalogue", dirname(__DIR__, 2) . "/yii-catalogue/src/Web/Catalogue");
Route::prefix("products")->group(static function (): void {
    $products = static fn () => new Products(session("products"), static function (array $items): void {
        session()->put("products", $items);
    });
    Route::get("/", static fn () => new ProductsPage($products()));
    Route::match(["GET", "POST"], "/new", static fn () => new ProductFormPage($products()));
    Route::match(["GET", "POST"], "/{id}/{operation}", static function (int $id, string $operation) use ($products) {
        $store = $products();
        $product = $store->find($id) ?? abort(404);
        return $operation === "edit" ? new ProductFormPage($store, $product) : new ProductsPage($store, $product);
    })->whereNumber("id")->whereIn("operation", ["edit", "delete"]);
});
