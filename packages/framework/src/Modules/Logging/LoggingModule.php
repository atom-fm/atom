<?php

declare(strict_types=1);

namespace Atom\Modules\Logging;

use Atom\Logging\FileLogger;
use Atom\Module\ModuleContext;
use Atom\Module\ModuleInterface;
use Psr\Log\LoggerInterface;

final readonly class LoggingModule implements ModuleInterface
{
    public function __construct(private ?LoggingOptions $options = null)
    {
    }

    public function register(ModuleContext $context): void
    {
        if ($this->options !== null) {
            $context->config->set($this->options);
        }
        $options = $context->config->options(LoggingOptions::class);

        $context->bind(LoggerInterface::class)
            ->toFactory(fn(): LoggerInterface => new FileLogger($options->path))
            ->singleton();
    }
}
