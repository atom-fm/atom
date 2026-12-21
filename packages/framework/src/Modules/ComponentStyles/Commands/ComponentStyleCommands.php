<?php

declare(strict_types=1);

namespace Atom\Modules\ComponentStyles\Commands;

use Atom\Console\Attributes\ConsoleCommand;
use Atom\Console\ConsoleInput;
use Atom\Console\ConsoleOutput;
use Atom\Support\Paths;
use Atom\View\Style\StyleComposer;

final readonly class ComponentStyleCommands
{
    public function __construct(private StyleComposer $composer, private Paths $paths, private ConsoleOutput $output)
    {
    }

    #[ConsoleCommand("styles:build", "Build adjacent component styles into one stylesheet")]
    public function build(ConsoleInput $input): int
    {
        $output = $input->option("output", $input->argument(0) ?? "@public/assets/components.css");
        if (!is_string($output) || trim($output) === "") {
            $this->output->errorLine("Specify a file path with --output=path/to/components.css.");
            return 1;
        }

        $destination = $this->paths->resolve($output);
        $this->composer->build($destination);
        $this->output->line("Component styles written to {$destination}");
        return 0;
    }
}
