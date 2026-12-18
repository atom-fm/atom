<?php

declare(strict_types=1);

namespace Atom\Console\Commands;

use Atom\Application;
use Atom\Console\Attributes\ConsoleCommand;
use Atom\Console\ConsoleOutput;
use Atom\Page\PageRouteCache;

final readonly class PageRouteCommands
{
    public function __construct(private Application $application, private ConsoleOutput $output)
    {
    }

    #[ConsoleCommand("routes:cache", "Cache page routes for production")]
    public function cache(): int
    {
        $file = (new PageRouteCache())->build($this->application->getPages(), $this->application->getPaths());
        $this->output->line("Generated page route cache: {$file}");

        return 0;
    }

    #[ConsoleCommand("routes:clear", "Clear the page route cache")]
    public function clear(): int
    {
        PageRouteCache::clear($this->application->getPaths());
        $this->output->line("Page route cache cleared.");

        return 0;
    }
}
