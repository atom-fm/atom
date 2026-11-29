<?php

declare(strict_types=1);

namespace Showcase\Pages\Components;

use Atom\Components\TabsModel;
use Atom\Hydrator\Attributes\FromBody;
use Atom\Page\PageAction;
use Atom\Page\PageRoute;
use Atom\Page\State;
use Showcase\Pages\AppPage;

#[PageRoute("/components/all-elements", name: "showcase.components.all-elements")]
final class AllElementsPage extends AppPage
{
    use ReportDropdownState;
    use ReportModalState;

    public string $title = "All Elements - Atom Components";

    #[State]
    public TabsModel $views;

    #[State]
    public TabsModel $reportSections;

    #[State]
    public TabsModel $reportLayouts;

    #[State]
    public TabsModel $calendarPeriods;

    #[State]
    public TabsModel $reportSources;

    #[State]
    public int $samplePage = 1;

    #[State]
    public int $currentStep = 2;

    #[State]
    #[FromBody]
    public int $exampleRating = 4;

    #[State]
    #[FromBody]
    public int $exampleVolume = 50;

    #[State]
    #[FromBody]
    public string $density = "comfortable";

    /** @var list<array{value: string, label: string}> */
    public array $densityOptions = [
        ["value" => "compact", "label" => "Compact"],
        ["value" => "comfortable", "label" => "Comfortable"],
        ["value" => "spacious", "label" => "Spacious"],
    ];

    /** @var list<string> */
    public array $steps = ["Draft", "Review", "Approve", "Publish"];

    /** @var list<array{title: string, description: string}> */
    public array $reportSlides = ReportCarouselSamples::SLIDES;

    #[State]
    #[FromBody]
    public string $displayName = "Sam Rivera";

    #[State]
    #[FromBody]
    public string $contact = "email";

    #[State]
    #[FromBody]
    public bool $updates = false;

    /** @var list<array{value: string, text: string}> */
    public array $contactOptions = [
        ["value" => "email", "text" => "Email"],
        ["value" => "in-app", "text" => "In-app messages"],
    ];

    public function __construct()
    {
        $this->views = new TabsModel("overview");
        $this->reportSections = new TabsModel("summary");
        $this->reportLayouts = new TabsModel("list");
        $this->calendarPeriods = new TabsModel("day");
        $this->reportSources = new TabsModel("sales");
        $this->initializeReportModals();
    }

    #[PageAction]
    public function changeSamplePage(int $page): void
    {
        $this->samplePage = min(5, max(1, $page));
    }

    #[PageAction]
    public function selectDensity(): void
    {
        if (!in_array($this->density, array_column($this->densityOptions, "value"), true)) {
            $this->density = "comfortable";
        }
    }

    #[PageAction]
    public function changeStep(int $step): void
    {
        $this->currentStep = min(count($this->steps), max(1, $step));
    }

    #[PageAction]
    public function updatePreviewControls(): void
    {
        $this->exampleRating = max(1, min(5, $this->exampleRating));
        $this->exampleVolume = max(0, min(100, $this->exampleVolume));
    }

    #[PageAction]
    public function savePreferences(): void
    {
        $this->displayName = trim($this->displayName);
        if ($this->displayName === "" || !in_array($this->contact, ["email", "in-app"], true)) {
            $this->flash("Enter a display name and choose a contact method.", "warning", "Check your preferences");
            return;
        }

        $this->flash("Preferences saved for this preview.", "success", "Preferences saved");
    }
}
