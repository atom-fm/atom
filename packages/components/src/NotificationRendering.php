<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\Page\Page;
use Atom\View\Html;

/** @internal */
trait NotificationRendering
{
    private function renderBody(string $message, string $bodyClass, string $actionsClass): string
    {
        $body = Html::tag("div", ["class" => $bodyClass], $message);
        if ($this->actions !== null) {
            $body .= Html::tag("div", ["class" => $actionsClass], $this->actions->render());
        }

        return $body;
    }

    private function message(): string
    {
        $text = Html::escape($this->text);

        return $this->content?->renderOr($text) ?? $text;
    }

    private function shouldShow(): bool
    {
        if ($this->show !== null) {
            return $this->show;
        }

        if ($this->hasExplicitContent()) {
            return true;
        }

        return $this->page()?->hasFlash() === true;
    }

    private function page(): ?Page
    {
        return isset($this->page) ? $this->page : null;
    }
}
