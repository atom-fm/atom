<?php

declare(strict_types=1);

namespace Atom\Yii2;

use yii\web\Controller;

/** @internal Yii retains its normal controller filters and CSRF checks. */
final class PageController extends Controller
{
    public ?string $templateDirectory = null;
    public array $pages = [];

    public function actions(): array
    {
        return $this->pages;
    }
}
