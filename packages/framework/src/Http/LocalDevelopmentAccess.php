<?php

declare(strict_types=1);

namespace Atom\Http;

final class LocalDevelopmentAccess implements MiddlewareInterface
{
    public function process(Request $request, RequestHandlerInterface $handler): Response
    {
        $local = in_array($request->getClientIp(), ["127.0.0.1", "::1"], true)
            && !$request->headers()->has("Forwarded")
            && !$request->headers()->has("X-Real-IP")
            && !$request->headers()->has("X-Forwarded-For");

        $response = $local ? $handler->handle($request)
            : (new Response())->status(HttpStatus::Forbidden)->content("Forbidden");

        return $response->header("Cache-Control", "private, no-store")
            ->header("X-Robots-Tag", "noindex, nofollow")
            ->header("X-Frame-Options", "DENY");
    }
}
