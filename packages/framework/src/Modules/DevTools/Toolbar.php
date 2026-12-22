<?php

declare(strict_types=1);

namespace Atom\Modules\DevTools;

use Atom\Application;
use Atom\Diagnostics\RequestProfile;
use Atom\Http\ContentStream;
use Atom\Http\HttpStatus;
use Atom\Http\Request;
use Atom\Http\Response;

/** @internal */
final readonly class Toolbar
{
    public function __construct(private Application $app) {}

    public function inject(Request $request, Response $response, RequestProfile $profile): Response
    {
        if (!$this->supports($request, $response)) {
            return $response;
        }

        $html = $response->getContent();
        $offset = ToolbarPlacement::offset($html);
        if ($offset === null) {
            return $response;
        }

        try {
            $toolbar = (new ToolbarRenderer($this->app))->render($request, $response, $profile);
        } catch (\Throwable) {
            return $response;
        }

        $headers = $response->headers();
        foreach (["Content-Length", "ETag", "Last-Modified", "Content-MD5", "Digest", "Content-Digest"] as $header) {
            $headers->remove($header);
        }
        return $response->header("Cache-Control", "private, no-store")
            ->content(substr_replace($html, $toolbar, $offset, 0));
    }

    private function supports(Request $request, Response $response): bool
    {
        $headers = $response->headers();
        $type = trim(explode(";", $headers->get("Content-Type") ?? "", 2)[0]);
        $status = $response->getStatus();

        return $request->getMethod() !== "HEAD"
            && $response->body() instanceof ContentStream
            && !$this->app->getCurrentRoute()?->getRouteEntry()->isApi()
            && ($type === "" || strcasecmp($type, "text/html") === 0)
            && $status >= 200 && ($status < 300 || $status >= 400)
            && !in_array($status, [HttpStatus::NoContent->value, HttpStatus::ResetContent->value, HttpStatus::PartialContent->value], true)
            && !$headers->has("Content-Disposition") && !$headers->has("Content-Encoding")
            && !$headers->has("Content-Range") && !$headers->has("Location");
    }
}
