<?php

declare(strict_types=1);

namespace Showcase\Pages\Components;

use Atom\Page\PageRoute;
use Showcase\Pages\AppPage;

#[PageRoute("/components/carousel", name: "showcase.components.carousel")]
final class CarouselPage extends AppPage
{
    public string $title = "Carousel - Atom Components";

    /** @var list<array{title: string, description: string}> */
    public array $reportSlides = ReportCarouselSamples::SLIDES;

    /** @var list<array{title: string, description: string, image: string}> */
    public array $contributors = [
        ["title" => "Sam Rivera", "description" => "Sales reporting", "image" => "/activity-avatars/001m.jpg"],
        ["title" => "Jamie Chen", "description" => "Traffic analysis", "image" => "/activity-avatars/001f.jpg"],
        ["title" => "Alex Morgan", "description" => "Subscription reporting", "image" => "/activity-avatars/002m.jpg"],
    ];
}
