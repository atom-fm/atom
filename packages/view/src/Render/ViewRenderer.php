<?php

declare(strict_types=1);

namespace Atom\View\Render;

use Atom\View\Ast\AttributeNode;
use Atom\View\Ast\AttributeSpreadNode;
use Atom\View\Ast\ElementNode;
use Atom\View\Ast\ExpressionNode;
use Atom\View\Ast\FragmentNode;
use Atom\View\Ast\ForEachNode;
use Atom\View\Ast\IfNode;
use Atom\View\Ast\RawTextNode;
use Atom\View\Ast\TemplateNode;
use Atom\View\Ast\TextNode;
use Atom\View\Ast\ViewNodeInterface;
use Atom\View\Component\ComponentFactoryInterface;
use Atom\View\Component\ComponentHydrator;
use Atom\View\Component\ComponentInterface;
use Atom\View\Component\ComponentRegistry;
use Atom\View\Component\FragmentOutlet;
use Atom\View\Component\Slot;
use Atom\View\Component\NameSuggestion;
use Atom\View\Component\NewComponentFactory;
use Atom\View\Component\TemplateOnlyComponent;
use Atom\View\Component\StructuralComponentContext;
use Atom\View\Component\StructuralComponentInterface;
use Atom\View\Html;
use Atom\View\Parser\ViewParser;
use Atom\View\Templates;
use ReflectionObject;
use ReflectionProperty;

final readonly class ViewRenderer
{
    public function __construct(
        private ExpressionEvaluatorInterface $evaluator = new PhpExpressionEvaluator(),
        private ComponentRegistry $components = new ComponentRegistry(),
        private ComponentFactoryInterface $componentFactory = new NewComponentFactory(),
        private ?ComponentHydrator $componentHydrator = null,
        private bool $strictComponents = false
    )
    {
    }

    /**
     * @param array<string, mixed>|ViewContext $variables
     */
    public function render(TemplateNode $template, array|ViewContext $variables = []): string
    {
        $context = $variables instanceof ViewContext ? $variables : new ViewContext($variables);

        $observer = Templates::observer();
        if ($observer === null || $template->path === null) {
            return $this->renderNodes($template->children, $context);
        }
        $start = hrtime(true);
        $html = $this->renderNodes($template->children, $context);
        $observer->templateRendered($template->path, (hrtime(true) - $start) / 1_000_000);
        return $html;
    }

    /** @param array<string, mixed>|ViewContext $variables */
    public function renderString(string $source, array|ViewContext $variables = []): string
    {
        return $this->render((new ViewParser())->parse($source), $variables);
    }

    /**
     * @param array<string, mixed>|ViewContext $variables
     */
    public function renderFile(string $path, array|ViewContext $variables = []): string
    {
        return $this->render((new ViewParser())->parseFile($path), $variables);
    }

    /**
     * @param class-string<ComponentInterface> $className
     * @param array<string, mixed> $properties
     */
    public function renderComponent(string $className, array $properties = []): string
    {
        $node = new ElementNode($className, [new AttributeSpreadNode('$properties')], selfClosing: true);

        return $this->renderComponentElement($node, new ViewContext(["properties" => $properties]), $className);
    }

    public function withComponents(ComponentRegistry $components): self
    {
        return new self(
            $this->evaluator,
            $components,
            $this->componentFactory,
            $this->componentHydrator,
            $this->strictComponents
        );
    }

    /**
     * @param ViewNodeInterface[] $nodes
     */
    private function renderNodes(array $nodes, ViewContext $context): string
    {
        $output = "";

        foreach ($nodes as $node) {
            try {
                $output .= $this->renderNode($node, $context);
            } catch (ViewRenderException $error) {
                throw $error->at($node->location ?? null);
            }
        }

        return $output;
    }

    private function renderNode(ViewNodeInterface $node, ViewContext $context): string
    {
        return match (true) {
            $node instanceof TextNode => $node->text,
            $node instanceof RawTextNode => $node->text,
            $node instanceof ExpressionNode => $this->escape($this->evaluator->evaluate($node->expression, $context)),
            $node instanceof ElementNode => $this->renderElement($node, $context),
            $node instanceof FragmentNode => throw new ViewRenderException("Fragment '{$node->owner}.{$node->name}' cannot be rendered outside a component."),
            $node instanceof IfNode => $this->renderIf($node, $context),
            $node instanceof ForEachNode => $this->renderForEach($node, $context),
            default => throw new ViewRenderException("Unsupported view node " . $node::class . "."),
        };
    }

    private function renderElement(ElementNode $node, ViewContext $context): string
    {
        $componentClass = $this->resolveComponentClass($node);
        if ($componentClass !== null) {
            return $this->renderComponentElement($node, $context, $componentClass);
        }

        if ($node->name === "Fragment") {
            throw new ViewRenderException("A named Fragment must be a direct child of a component.");
        }

        if ($this->strictComponents && preg_match('/^[A-Z](?=[A-Z0-9_]*[a-z])[a-zA-Z0-9_]*$/D', $node->name)) {
            $names = [...array_keys($this->components->all()), "FragmentOutlet", "Slot"];
            throw new ViewRenderException(rtrim(
                "Unknown component <{$node->name}>. " . NameSuggestion::for($node->name, $names)
            ));
        }

        $attributes = $this->renderAttributes($node, $context);

        if ($node->selfClosing) {
            return "<{$node->name}{$attributes} />";
        }

        return "<{$node->name}{$attributes}>"
            . $this->renderNodes($node->children, $context)
            . "</{$node->name}>";
    }

    /**
     * @return class-string<ComponentInterface>|null
     */
    private function resolveComponentClass(ElementNode $node): ?string
    {
        if ($this->components->has($node->name)) {
            $class = $this->components->get($node->name);
            if (!is_a($class, ComponentInterface::class, true)) {
                throw new ViewRenderException("Component <{$node->name}> ({$class}) must implement " . ComponentInterface::class . ".");
            }
            return $class;
        }

        if ($node->name === "Slot") {
            return Slot::class;
        }

        if ($node->name === "FragmentOutlet") {
            return FragmentOutlet::class;
        }

        if (is_a($node->name, ComponentInterface::class, true)) {
            return $node->name;
        }

        return null;
    }

    /**
     * @param class-string<ComponentInterface> $className
     */
    private function renderComponentElement(ElementNode $node, ViewContext $context, string $className): string
    {
        $observer = Templates::observer();
        $start = $observer === null ? 0 : hrtime(true);
        $html = $this->renderComponentContent($node, $context, $className);
        $observer?->componentRendered($className, (hrtime(true) - $start) / 1_000_000);
        return $html;
    }

    /** @param class-string<ComponentInterface> $className */
    private function renderComponentContent(ElementNode $node, ViewContext $context, string $className): string
    {
        if ($className === TemplateOnlyComponent::class) {
            $path = $this->components->templatePath($node->name)
                ?? throw new ViewRenderException("Register <{$node->name}> with registerTemplate().");
            $component = new TemplateOnlyComponent($path);
        } else {
            $component = $this->componentFactory->create($className);
        }

        if ($component instanceof StructuralComponentInterface) {
            return $component->renderStructure(
                $node,
                new StructuralComponentContext(
                    $this->componentHydrator(),
                    $context,
                    fn(array $nodes, ViewContext $context): string => $this->renderNodes($nodes, $context)
                )
            );
        }

        $this->componentHydrator()->hydrate(
            $component,
            $node,
            $context,
            fn(array $nodes, ViewContext $context): string => $this->renderNodes($nodes, $context)
        );

        return $this->renderComponentResult($component, $component->render(), $context);
    }

    private function renderComponentResult(ComponentInterface $component, mixed $result, ViewContext $context): string
    {
        $componentClass = $component::class;

        if (is_string($result)) {
            return $result;
        }

        $componentContext = $this->componentContext($component, $context);

        if ($result instanceof TemplateNode) {
            return $this->render($result, $componentContext);
        }

        if ($result instanceof ViewNodeInterface) {
            return $this->renderNode($result, $componentContext);
        }

        if (is_array($result)) {
            foreach ($result as $index => $node) {
                if (!$node instanceof ViewNodeInterface) {
                    throw new ViewRenderException(
                        "Component {$componentClass} returned an array with unsupported value at index '{$index}': "
                        . get_debug_type($node) . ". Expected every item to implement " . ViewNodeInterface::class . "."
                    );
                }
            }

            return $this->renderNodes($result, $componentContext);
        }

        throw new ViewRenderException(
            "Component {$componentClass} returned unsupported render result " . get_debug_type($result)
            . ". Expected string, " . TemplateNode::class . ", " . ViewNodeInterface::class . ", or array<ViewNodeInterface>."
        );
    }

    private function componentContext(ComponentInterface $component, ViewContext $context): ViewContext
    {
        // Template-only components receive explicit inputs. Fragments retain their caller.
        $templateOnly = $component instanceof TemplateOnlyComponent;
        $scope = $templateOnly ? new ViewContext() : $context;
        return $scope->with([
            "this" => $component,
            "component" => $component,
            "context" => new \Atom\View\Component\ComponentTemplateContext(),
            ...($templateOnly ? $component->variables() : $this->publicProperties($component)),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function publicProperties(ComponentInterface $component): array
    {
        $reflection = new ReflectionObject($component);
        $variables = [];

        foreach ($reflection->getProperties(ReflectionProperty::IS_PUBLIC) as $property) {
            if ($property->isStatic() || !$property->isInitialized($component)) {
                continue;
            }

            $variables[$property->getName()] = $property->getValue($component);
        }

        return $variables;
    }

    private function renderIf(IfNode $node, ViewContext $context): string
    {
        foreach ($node->branches as $branch) {
            try {
                $matches = $this->evaluator->evaluate($branch->condition, $context);
            } catch (ViewRenderException $error) {
                throw $error->at($branch->location);
            }
            if ($matches) {
                return $this->renderNodes($branch->children, $context);
            }
        }

        return $this->renderNodes($node->else, $context);
    }

    private function renderForEach(ForEachNode $node, ViewContext $context): string
    {
        $source = $this->evaluator->evaluate($node->source, $context);
        if (!is_iterable($source)) {
            throw new ViewRenderException("Expression '{$node->source}' must be iterable.");
        }

        $output = "";
        $hasItems = false;
        foreach ($source as $key => $value) {
            $hasItems = true;
            $variables = [$this->variableName($node->value) => $value];
            if ($node->key !== null) {
                $variables[$this->variableName($node->key)] = $key;
            }

            $output .= $this->renderNodes($node->children, $context->with($variables));
        }

        return $hasItems ? $output : $this->renderNodes($node->empty, $context);
    }

    private function renderAttributes(ElementNode $node, ViewContext $context): string
    {
        $attributes = $this->componentHydrator()->evaluateAttributes($node, $context);
        if ($node->name === "button" && isset($attributes["atom:action"])
            && strtolower((string) ($attributes["type"] ?? "submit")) === "submit"
            && !array_key_exists("name", $attributes) && !array_key_exists("value", $attributes)) {
            $attributes["name"] = "_action";
            $attributes["value"] = $attributes["atom:action"];
        }

        return Html::attributes($attributes);
    }

    private function variableName(string $name): string
    {
        return ltrim($name, "$");
    }

    private function componentHydrator(): ComponentHydrator
    {
        return $this->componentHydrator ?? new ComponentHydrator($this->evaluator, $this->componentFactory);
    }

    private function escape(mixed $value): string
    {
        if ($value instanceof HtmlString) {
            return $value->toHtml();
        }

        return Html::escape($value);
    }
}
