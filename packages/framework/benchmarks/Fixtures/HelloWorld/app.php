<?php

declare(strict_types=1);

use Atom\Application;
use Atom\Router\Route;

$app = new Application();
Route::get("/", static fn(): string => "Hello world");

return $app;
