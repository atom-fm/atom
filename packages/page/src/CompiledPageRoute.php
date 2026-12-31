<?php

declare(strict_types=1);

namespace Atom\Page;

final readonly class CompiledPageRoute
{
    /**
     * @param array<string, string> $placeholders Path parameter name to scalar type
     * @param list<string> $actionMethods
     * @param array<string, PageParameter> $bindings
     */
    public function __construct(
        public PageDescriptor $descriptor,
        public array $placeholders,
        public array $actionMethods,
        public array $bindings,
        private ?string $pageFile = null,
    ) {}

    /** Load only the matched page when discovery was skipped. @return class-string */
    public function pageClass(): string
    {
        $class = $this->descriptor->pageClass;
        if ($this->pageFile !== null && !class_exists($class, false)) {
            require_once $this->pageFile;
        }
        return $class;
    }

    /**
     * @param array<string, mixed> $path
     * @param array<string, mixed> $query
     */
    public function parameters(object $page, array $path, array $query = []): PageParameters
    {
        $values = $identity = $fixed = [];
        foreach ($this->bindings as $name => $field) {
            if (isset($this->placeholders[$name])) {
                $value = $field->parse($path[$name] ?? null, "route");
            } elseif ($field->source !== "route" && array_key_exists($name, $query)) {
                $value = $field->parse($query[$name], "query");
            } elseif ($field->required) {
                throw new InvalidPageParameterException("query", $name);
            } else {
                $value = $page->{$field->property} ?? null;
            }
            if (($field->source === "route" && isset($this->placeholders[$name]))
                || ($field->source === "query" && array_key_exists($name, $query))) {
                $fixed[$name] = $value;
            }
            $values[$field->property] = $identity[$name] = $value;
        }
        return new PageParameters($values, $identity, $this, $fixed);
    }

    /** Only #[Uri] values can be changed by an action or URL override. */
    public function urlValues(object $page, array $fixed, array $overrides): array
    {
        ["values" => $values, "defaults" => $defaults] = (new UriBindings())->collect($page, [], $overrides);
        foreach ($values as $name => $value) {
            $field = $this->bindings[$name];
            $path = isset($this->placeholders[$name]);
            if (!$path && !$field->required && ($value === null || $value === ($defaults[$name] ?? null))) {
                continue;
            }
            if ($path && is_string($value) && (in_array($value, [".", ".."], true) || strpbrk($value, "/\\") !== false)) {
                throw new InvalidPageParameterException("route", $name);
            }
            $fixed[$name] = $field->parse($value, $path ? "route" : "query");
        }
        return $fixed;
    }
}
