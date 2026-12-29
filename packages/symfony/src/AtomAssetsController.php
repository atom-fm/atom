<?php

declare(strict_types=1);

namespace Atom\Symfony;

use Atom\Client\Assets;
use Atom\Components\Components;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\Routing\Attribute\Route;

final class AtomAssetsController
{
    #[Route("/assets/{name}", name: "atom_asset", requirements: ["name" => "atom\.js|morphdom\.js|atom-morphdom\.js|tabler\.min\.css|atom-dialog\.css"], methods: ["GET"])]
    public function __invoke(string $name): BinaryFileResponse
    {
        [$path, $type] = match ($name) {
            "tabler.min.css" => [Components::resourceDirectory() . "/tabler/tabler.min.css", "text/css"],
            "atom-dialog.css" => [Components::resourceDirectory() . "/css/dialog.css", "text/css"],
            "atom.js", "morphdom.js", "atom-morphdom.js" => [Assets::DIRECTORY . "/" . $name, "application/javascript"],
            default => throw new \Symfony\Component\HttpKernel\Exception\NotFoundHttpException(),
        };

        return new BinaryFileResponse($path, headers: ["Content-Type" => $type . "; charset=UTF-8"]);
    }
}
