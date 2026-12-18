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

    /** @var list<array{title: string, description: string, image: string, alt: string}> */
    public array $natureSlides = [
        ["title" => "Moraine Lake", "description" => "Banff National Park", "image" => "/nature/moraine-lake.jpg",
            "alt" => "Turquoise water below rocky mountain peaks"],
        ["title" => "Forest waterfall", "description" => "A cascade surrounded by trees", "image" => "/nature/forest-waterfall.jpg",
            "alt" => "Water cascading down a forested cliff"],
        ["title" => "Geroldsee", "description" => "Bavarian Alps", "image" => "/nature/alpine-lake.jpg",
            "alt" => "An alpine lake reflecting snow-capped peaks"],
    ];
}
