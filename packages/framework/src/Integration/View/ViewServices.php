<?php

declare(strict_types=1);

namespace Atom\Integration\View;

use Atom\Di\Bindings;
use Atom\Di\InjectionContext;
use Atom\Di\Injector;
use Atom\Di\ServiceProviderInterface;
use Atom\Security\CsrfField;
use Atom\View\Component\ComponentFactoryInterface;
use Atom\View\Component\ComponentHydrator;
use Atom\View\Component\ComponentRegistry;
use Atom\View\Parser\ViewParser;
use Atom\View\Render\ExpressionEvaluatorInterface;
use Atom\View\Render\PhpExpressionEvaluator;
use Atom\View\Render\ViewRenderer;
use Atom\View\Style\ComponentStyleScanner;
use Atom\View\TemplateCache;

final readonly class ViewServices implements ServiceProviderInterface
{
    public function register(Bindings $bindings): void
    {
        $bindings->type(ExpressionEvaluatorInterface::class, PhpExpressionEvaluator::class)->singleton();

        $bindings->type(ComponentStyleScanner::class)->singleton();

        $bindings->factory(ComponentRegistry::class, static fn(): ComponentRegistry => (new ComponentRegistry())->register("CsrfField", CsrfField::class))
            ->singleton();

        $bindings->factory(ComponentFactoryInterface::class,
            static fn(Injector $injector, InjectionContext $context): ComponentFactoryInterface =>
                new InjectorComponentFactory($injector, $context)
        )->scoped();

        $bindings->type(ComponentHydrator::class)->scoped();

        $bindings->type(ViewParser::class)->singleton();

        $bindings->type(TemplateCache::class)->singleton();

        $bindings->type(ViewRenderer::class)->scoped();
    }
}
