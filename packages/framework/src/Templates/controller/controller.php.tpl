<?php

declare(strict_types=1);

namespace {{ namespace }};

use Atom\Router\Attributes\ApiController as ApiControllerAttribute;
use Atom\Router\Attributes\Get;

#[ApiControllerAttribute("{{ route }}")]
final class {{ class }}
{
    #[Get("")]
    public function index(): array
    {
        return [];
    }
}
