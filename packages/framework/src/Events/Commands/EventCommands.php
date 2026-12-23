<?php

declare(strict_types=1);

namespace Atom\Events\Commands;

use Atom\Console\Attributes\ConsoleCommand;
use Atom\Console\ConsoleOutput;
use Atom\Events\EventRegistry;
use Closure;

final readonly class EventCommands
{
    public function __construct(private EventRegistry $events, private ConsoleOutput $output)
    {
    }

    #[ConsoleCommand("events:list", "List registered events and listeners")]
    public function list(): int
    {
        $rows = [];
        foreach ($this->events->all() as $event => $listeners) {
            foreach ($listeners as $listener) {
                $rows[] = [$event, $listener instanceof Closure ? "Closure" : implode("::", $listener)];
            }
        }
        if ($rows === []) {
            $this->output->line("No event listeners registered.");
        } else {
            $this->output->table(["EVENT", "LISTENER"], $rows);
        }
        return 0;
    }
}
