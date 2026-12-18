<?php

declare(strict_types=1);

namespace Showcase\Pages\Components;

use Atom\Hydrator\Attributes\FromBody;
use Atom\Page\PageAction;
use Atom\Page\PageRoute;
use Atom\Page\State;
use Showcase\Pages\AppPage;

#[PageRoute("/components/form-elements", name: "showcase.components.form-elements")]
final class FormElementsPage extends AppPage
{
    public function hasLookupField(): bool
    {
        return class_exists(\Atom\Components\LookupField::class);
    }

    public string $title = "Form Elements - Atom Components";

    /** @var list<array{value: string, text: string, disabled?: bool}> */
    public array $formats = [
        ["value" => "pdf", "text" => "PDF"],
        ["value" => "csv", "text" => "CSV"],
        ["value" => "markdown", "text" => "Markdown"],
        ["value" => "xlsx", "text" => "Excel", "disabled" => true],
    ];

    #[State]
    public string $scope = "All reports";

    #[State]
    #[FromBody]
    public string $query = "";

    #[State]
    public ?int $matches = null;

    /** @var list<array{value: string, label: string}> */
    public array $customers = [
        ["value" => "aster", "label" => "Aster Studio"],
        ["value" => "birch", "label" => "Birch & Co."],
        ["value" => "cedar", "label" => "Cedar Works"],
    ];

    #[State]
    #[FromBody]
    public string $customer = "aster";

    #[State]
    public ?string $submittedCustomer = null;

    #[State]
    public int $lookupRefreshes = 0;

    #[PageAction]
    public function submitLookup(): void
    {
        $this->submittedCustomer = $this->customer;
    }

    #[PageAction]
    public function refreshLookup(): void
    {
        $this->lookupRefreshes++;
    }

    #[PageAction]
    public function searchReports(): void
    {
        $query = trim($this->query);
        $this->matches = count(array_filter(
            ["Weekly sales", "Traffic overview", "Subscription activity"],
            static fn (string $report): bool => $query === "" || stripos($report, $query) !== false,
        ));
    }

    #[PageAction]
    public function selectScope(string $scope): void
    {
        if (in_array($scope, ["All reports", "Published", "Drafts"], true)) {
            $this->scope = $scope;
        }
    }
}
