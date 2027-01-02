<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\Page\Form as PageForm;
use Atom\View\Ast\AttributeNode;
use Atom\View\Ast\AttributeSpreadNode;
use Atom\View\Ast\ElementNode;
use Atom\View\Ast\ExpressionNode;
use Atom\View\Ast\TemplateNode;
use Atom\View\Ast\ViewNodeInterface;
use Atom\View\Component\StructuralComponent;
use Atom\View\Component\StructuralComponentContext;
use Atom\View\Parser\ViewParser;
use Atom\View\Render\ViewRenderException;
use Atom\View\Templates;
use ReflectionObject;
use ReflectionProperty;

/** Renders a form's template or declared fields in the current page/component registry. */
final class FormView extends StructuralComponent
{
    public function renderStructure(ElementNode $node, StructuralComponentContext $context): string
    {
        $attributes = $context->attributes($node);
        $form = $attributes["form"] ?? null;
        if (!$form instanceof PageForm) {
            throw new ViewRenderException("FormView requires a form extending " . PageForm::class . ".");
        }
        if ($node->children !== []) {
            throw new ViewRenderException("FormView renders the form content; use a self-closing FormView element.");
        }
        unset($attributes["form"]);
        $attributes = ["method" => "post", "csrf" => true, ...$attributes, "model" => $form];
        $fields = $this->content($form);

        return $context->render([
            new ElementNode("Form", [new AttributeSpreadNode('$formViewAttributes')], $fields),
        ], [
            "this" => $form,
            "form" => $form,
            "model" => $form,
            "formViewAttributes" => $attributes,
        ]);
    }

    /** @return list<ViewNodeInterface> */
    private function content(PageForm $form): array
    {
        $reflection = new ReflectionObject($form);
        $file = $reflection->getFileName();
        if ($file === false) {
            throw new ViewRenderException("Cannot locate template for form '{$reflection->getName()}'.");
        }
        $explicitTemplate = $form->template();
        $path = $explicitTemplate ?? $reflection->getShortName() . ".atom.html";
        if (!str_starts_with($path, DIRECTORY_SEPARATOR) && preg_match('/^[A-Za-z]:[\\\\\/]/', $path) !== 1) {
            $path = dirname($file) . DIRECTORY_SEPARATOR . $path;
        }
        if (!is_file($path)) {
            if ($explicitTemplate === null) {
                $fields = $this->generatedFields($form, $reflection);
                if ($fields !== null) {
                    return $fields;
                }
            }

            throw new ViewRenderException("Cannot find form template '{$path}' for '{$reflection->getName()}'.");
        }

        return Templates::rememberComponent($path, $reflection->getName(), static function () use ($path): TemplateNode {
            $source = file_get_contents($path);
            if ($source === false) {
                throw new ViewRenderException("Cannot read form template '{$path}'.");
            }
            return (new ViewParser())->parse($source);
        })->children;
    }

    /** @return list<ElementNode>|null */
    private function generatedFields(PageForm $form, ReflectionObject $reflection): ?array
    {
        $fields = null;
        foreach ($reflection->getProperties(ReflectionProperty::IS_PUBLIC) as $property) {
            $attribute = $property->getAttributes(FormField::class)[0] ?? null;
            if ($attribute === null || $property->isStatic() || $property->isReadOnly()) {
                continue;
            }

            $fields ??= [];
            $field = $attribute->newInstance();
            if ($field->visibleWhen !== null && (get_object_vars($form)[$field->visibleWhen] ?? null) !== true) {
                continue;
            }

            $attributes = [];
            foreach ($field->attributes as $name => $value) {
                $attributes[] = new AttributeNode($name, $value);
            }
            $attributes[] = new AttributeNode("name", $property->getName());
            $attributes[] = new AttributeNode("label", $field->label);
            if ($field->optionsFrom !== null) {
                if (preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*(?:\(\))?$/D', $field->optionsFrom) !== 1) {
                    throw new ViewRenderException("FormField optionsFrom must name a form property or a no-argument method.");
                }
                $attributes[] = new AttributeNode("options", new ExpressionNode('$form->' . $field->optionsFrom));
            }
            $fields[] = new ElementNode($field->component, $attributes, selfClosing: true);
        }

        return $fields;
    }
}
