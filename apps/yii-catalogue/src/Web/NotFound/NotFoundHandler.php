<?php

declare(strict_types=1);

namespace App\Web\NotFound;

use App\Shared\View\AtomView;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\UrlGeneratorInterface;

final readonly class NotFoundHandler implements RequestHandlerInterface
{
    private AtomView $view;

    public function __construct(
        private UrlGeneratorInterface $urls,
        AtomView $view,
    ) {
        $this->view = $view->relativeTo($this);
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return $this->view->render('template', [
            'path' => $request->getUri()->getPath(),
            'homeUrl' => $this->urls->generate('home'),
        ], status: Status::NOT_FOUND);
    }
}
