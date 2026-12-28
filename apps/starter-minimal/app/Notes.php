<?php

declare(strict_types=1);

namespace App;

final class Notes
{
    public const array ALL = [
        "pages" => [
            "title" => "Make a page",
            "body" => "Open HomePage.atom.html and change the heading. Refresh the home page to see your edit. Its companion class, HomePage.php, defines the route and supplies the notes.",
        ],
        "routes" => [
            "title" => "Read a route parameter",
            "body" => "The last part of this URL is a slug. Atom passes it to NotePage::get(), which looks up the matching note. Try changing the slug to pages or api.",
        ],
        "api" => [
            "title" => "Return JSON",
            "body" => "Open /api/notes to see the same notes as JSON. The route in Application.php passes the collection to Response::json(). Add a note in Notes.php to update both the home page and the API.",
        ],
    ];
}
