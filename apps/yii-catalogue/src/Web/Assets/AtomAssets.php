<?php

declare(strict_types=1);

namespace App\Web\Assets;

use Atom\Client\Assets;
use Atom\Components\Components;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;

final readonly class AtomAssets
{
    public function __construct(
        private ResponseFactoryInterface $responses,
        private StreamFactoryInterface $streams,
    ) {}

    public function client(): ResponseInterface
    {
        return $this->file(Assets::DIRECTORY . '/atom.js', 'application/javascript');
    }

    public function morphdom(): ResponseInterface
    {
        return $this->file(Assets::DIRECTORY . '/morphdom.js', 'application/javascript');
    }

    public function morphdomAdapter(): ResponseInterface
    {
        return $this->file(Assets::DIRECTORY . '/atom-morphdom.js', 'application/javascript');
    }

    public function tabler(): ResponseInterface
    {
        return $this->file(Components::resourceDirectory() . '/tabler/tabler.min.css', 'text/css');
    }

    public function dialog(): ResponseInterface
    {
        return $this->file(Components::resourceDirectory() . '/css/dialog.css', 'text/css');
    }

    private function file(string $path, string $contentType): ResponseInterface
    {
        return $this->responses->createResponse()
            ->withHeader('Content-Type', $contentType . '; charset=UTF-8')
            ->withBody($this->streams->createStreamFromFile($path));
    }
}
