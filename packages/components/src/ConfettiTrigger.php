<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Component\AttributeBag;
use Atom\View\Component\ComponentInterface;
use Atom\View\Component\Fragment;

final class ConfettiTrigger implements ComponentInterface
{
    public AttributeBag $attributes;
    public ?Fragment $content = null;
    public string $text = "Celebrate";
    public string $variant = "primary";
    public string $colors = "";
    public int $count = 80;
    public int $duration = 1800;

    public function render(): string
    {
        $button = new Button();
        $button->text = $this->text;
        $button->variant = $this->variant;
        $button->content = $this->content;
        $button->attributes = new AttributeBag([
            ...$this->attributes->all(),
            "data-atom-confetti" => true,
            "data-atom-confetti-count" => $this->count,
            "data-atom-confetti-duration" => $this->duration,
            "data-atom-confetti-colors" => $this->colors,
        ]);

        return $button->render();
    }
}
