<?php

declare(strict_types=1);

namespace DesignSystem\Components;

use Atom\View\Component\TemplateComponent;
use Atom\View\Component\TemplateFragment;

final class SampleSource extends TemplateComponent
{
    public ?string $id = null;

    public ?TemplateFragment $sample = null;

    public function sourceMarkup(): string
    {
        $source = trim($this->sample?->source() ?? "", "\r\n");
        if (!preg_match_all('/^[ \t]*(?=[^ \t\r\n])/m', $source, $lines)) {
            return $source;
        }

        $indent = min(array_map("strlen", $lines[0]));

        return preg_replace('/^[ \t]{' . $indent . '}/m', "", $source) ?? $source;
    }
}
