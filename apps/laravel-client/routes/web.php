<?php

declare(strict_types=1);

use App\Pages\NotesPage;
use Atom\Laravel\AtomAssets;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

AtomAssets::routes();

if (getenv("ATOM_BROWSER_TESTS") === "1" && PHP_SAPI === "cli-server") {
    require_once dirname(__DIR__, 2) . "/tests/state/Laravel.php";
    Route::match(["GET", "POST"], "/browser-state", static fn () => new \BrowserTests\Laravel\StatePage());
}

Route::match(["GET", "POST"], "/", static fn (Request $request) => new NotesPage($request))->name("notes");
Route::get("/archive", static fn (Request $request) => new NotesPage($request, archive: true))->name("archive");
