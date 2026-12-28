<?php

declare(strict_types=1);

namespace Atom\Modules\ErrorPages;

use Atom\Config\Options;

#[Options(prefix: "APP_")]
final readonly class ErrorPagesOptions
{
    /**
     * @param array<int, class-string<StatusPage>> $pages
     * @param class-string<StatusPage>|null $defaultPage
     */
    public function __construct(
        public bool $debug = false,
        public array $pages = [],
        public ?string $defaultPage = null
    ) {
    }
}
