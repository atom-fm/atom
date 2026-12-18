<?php

declare(strict_types=1);

namespace Atom\Sql\Compiler;

use Atom\Sql\Command;

/** @internal One binding scope for a statement and all of its subqueries. */
final class ParameterBindings
{
    /** @var array<string, mixed> */
    private array $values = [];
    /** @var array<string, true> */
    private array $reserved = [];
    private int $index = 0;
    private bool $collision = false;

    public function bind(mixed $value): string
    {
        do {
            $name = ":p" . ++$this->index;
        } while (isset($this->reserved[$name]));

        $this->values[$name] = $value;
        return $name;
    }

    /** @param array<string, mixed> $parameters */
    public function fragment(string $sql, array $parameters): string
    {
        if ($parameters === []) {
            return $sql;
        }

        $bindings = [];
        foreach ($parameters as $name => $value) {
            $bindings[":" . ltrim((string) $name, ":")] = $value;
        }

        $renamed = [];
        foreach ($bindings as $name => $value) {
            if (array_key_exists($name, $this->values)) {
                if (isset($this->reserved[$name])) {
                    // A previous fragment used this name. Only rename the current fragment.
                    $renamed[$name] = $this->bind($value);
                    continue;
                }
                // A generated placeholder claimed a name that belongs to the caller.
                $this->collision = true;
            }
            $this->reserved[$name] = true;
            $this->values[$name] = $value;
        }

        return $renamed === [] ? $sql : Command::renamePlaceholders($sql, $renamed);
    }

    /** Retry only after discovering a collision, keeping every caller name reserved. */
    public function restartIfNeeded(): bool
    {
        if (!$this->collision) {
            return false;
        }

        $this->values = [];
        $this->index = 0;
        $this->collision = false;
        return true;
    }

    public function command(string $sql): Command
    {
        return new Command($sql, $this->values);
    }
}
