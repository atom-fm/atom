<?php

declare(strict_types=1);

use Atom\Client\Assets;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Validator;

Route::get("/assets/atom.js", fn () => response()->file(Assets::DIRECTORY . "/atom.js", [
    "Content-Type" => "application/javascript",
]));

Route::view("/", "notes", ["title" => "Field notes"]);

Route::post("/", function (Request $request) {
    $validator = Validator::make($request->all(), ["note" => ["required", "string", "min:3"]], [
        "note.min" => "Enter at least 3 characters.",
    ]);
    if ($validator->fails()) {
        return response()->view("notes", [
            "title" => "Field notes",
            "note" => is_string($request->input("note")) ? $request->input("note") : "",
            "validation" => $validator,
        ], 422);
    }

    $request->session()->push("notes", $validator->validated()["note"]);
    return redirect("/archive", 303)->with("savedNotice", "saved-note-" . count($request->session()->get("notes")));
});

Route::view("/archive", "notes", ["title" => "Archive"]);
