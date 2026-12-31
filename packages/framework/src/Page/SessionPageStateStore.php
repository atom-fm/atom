<?php

declare(strict_types=1);

namespace Atom\Page;

use Atom\Http\HttpException;
use Atom\Session\SessionInterface;
use InvalidArgumentException;
use LengthException;

final readonly class SessionPageStateStore implements PageStateStoreInterface
{
    public const int DEFAULT_COUNT = 32;
    public const int DEFAULT_BYTES = 1048576;

    private const string KEY = "_atom_page_snapshots";

    public function __construct(
        private SessionInterface $session,
        private ?BrowserPageStateStore $protection = null,
        private int $maxCount = self::DEFAULT_COUNT,
        private int $maxBytes = self::DEFAULT_BYTES
    ) {
        if ($maxCount < 1 || $maxBytes < 1) {
            throw new InvalidArgumentException("Page history limits must be positive.");
        }
    }

    public function save(string $scope, string $state): string
    {
        $token = "r1." . bin2hex(random_bytes(24));
        $entries = $this->session->get(self::KEY, []);
        $entries[$token] = [$scope, $this->protection?->save($scope, $state) ?? $state];
        $this->session->put(self::KEY, $this->retain($entries));
        return $token;
    }

    /**
     * @param array<string, array{string, string}> $entries
     * @return array<string, array{string, string}>
     */
    private function retain(array $entries): array
    {
        $bytes = 0;
        $count = 0;
        foreach (array_reverse($entries, true) as $token => [$scope, $state]) {
            // Count PHP serialization framing without copying large snapshot strings.
            $length = strlen($state);
            $bytes += strlen(serialize($token)) + strlen(serialize([$scope, ""]))
                + $length + strlen((string) $length) - 1;
            $header = strlen("a:" . ($count + 1) . ":{}");
            if ($bytes + $header > $this->maxBytes) break;
            if (++$count === $this->maxCount) break;
        }
        if ($count === 0) {
            throw new LengthException("Page snapshot exceeds ATOM_STATE_HISTORY_BYTES.");
        }
        return array_slice($entries, -$count, null, true);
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
