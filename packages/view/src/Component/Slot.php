<?php

declare(strict_types=1);

namespace Atom\View\Component;

use Atom\View\Ast\ElementNode;
use Atom\View\Render\ViewRenderException;

/** Opt-in, case-sensitive shorthand for a fragment on the enclosing component. */
final class Slot extends StructuralComponent
{
    public function renderStructure(ElementNode $node, StructuralComponentContext $context): string
    {
        $attributes = $context->attributes($node);
        $name = $attributes["name"] ?? "content";
        $variables = $attributes["variables"] ?? [];
        $unknown = array_diff_key($attributes, ["name" => true, "variables" => true]);
        if (!is_string($name) || trim($name) === "" || !is_array($variables) || $unknown !== []) {
            throw new ViewRenderException("Slot expects a non-empty name and optional variables array.");
        }

        $owner = $context->component() ?? throw new ViewRenderException("Slot requires an enclosing component.");
        $inputs = $owner instanceof TemplateOnlyComponent ? $owner->variables() : get_object_vars($owner);
        $fragment = $inputs[ComponentHydrator::propertyName($name)] ?? null;
        if ($fragment === null) {
            return $context->render($node->children);
        }
        if (!$fragment instanceof Fragment && !$fragment instanceof TemplateFragment) {
            throw new ViewRenderException("Slot '{$name}' expects a Fragment or TemplateFragment.");
        }

        return $fragment->render($variables);
    }
}
