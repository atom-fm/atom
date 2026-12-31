<?php

declare(strict_types=1);

namespace Atom\Page;

use Atom\Http\HttpException;
use Atom\Session\SessionInterface;

final readonly class SessionPageStateStore implements PageStateStoreInterface
{
    private const string KEY = "_atom_page_snapshots";

    public function __construct(private SessionInterface $session, private ?BrowserPageStateStore $protection = null) {}

    public function save(string $scope, string $state): string
    {
        $token = "r1." . bin2hex(random_bytes(24));
        $entries = $this->session->get(self::KEY, []);
        $entries[$token] = [$scope, $this->protection?->save($scope, $state) ?? $state];
        $this->session->put(self::KEY, array_slice($entries, -32, null, true));
        return $token;
    }

    public function load(string $scope, string $token): string
    {
        $entry = $this->session->get(self::KEY, [])[$token] ?? null;
        if ($entry === null || $entry[0] !== $scope) {
            throw new HttpException(400, "Page state expired. Reload the page.");
        }
        return $this->protection?->load($scope, $entry[1]) ?? $entry[1];
    }
}
