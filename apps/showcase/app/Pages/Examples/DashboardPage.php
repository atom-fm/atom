<?php

declare(strict_types=1);

namespace Showcase\Pages\Examples;

use Atom\Collections\PagedCollection;
use Atom\Hydrator\Attributes\FromBody;
use Atom\Page\PageAction;
use Atom\Page\PageRoute;
use Atom\Page\State;
use DateTimeImmutable;
use Showcase\Pages\AppPage;

#[PageRoute("/examples/dashboard", name: "showcase.examples.dashboard")]
final class DashboardPage extends AppPage
{
    private const INVOICE_PAGE_SIZES = [2, 4, 8];
    private const METRIC_LABELS = [
        "sales" => "Sales",
        "revenue" => "Revenue",
        "new-clients" => "New clients",
        "active-subscriptions" => "Active subscriptions",
    ];

    public string $title = "Dashboard - Atom Components";

    /** @var list<int> */
    public array $metricRangeOptions = [7, 30, 90];

    /** @var array<string, int> */
    #[State]
    public array $metricRanges = [];

    #[State]
    #[FromBody]
    public string $invoiceQuery = "";

    #[State]
    public int $invoicePage = 1;

    #[State]
    public int $invoicePageSize = 4;

    #[FromBody]
    public ?int $requestedInvoicePageSize = null;

    #[State]
    public string $selectedInvoice = "";

    /** @var list<string> */
    #[State]
    public array $paidInvoices = [];

    #[State]
    public string $invoiceNotice = "";

    /** @var list<int> */
    public array $visitors = [76, 75, 75, 81, 78, 84, 85, 83, 89, 85, 94, 97, 93, 99, 86, 90, 81, 98, 105, 108, 103, 93];

    /** @var list<int> */
    public array $previousVisitors = [86, 94, 84, 97, 87, 83, 80, 89, 98, 86, 90, 95, 81, 85, 80, 83, 87, 94, 98, 84, 82, 90];

    /** @var list<int> */
    public array $revenue = [28, 30, 26, 31, 24, 40, 29, 33, 47, 35, 38, 24, 35, 30, 42, 36, 28, 41, 48, 43];

    /** @var list<int> */
    public array $newClients = [15, 13, 17, 16, 15, 18, 17, 22, 14, 19, 18, 15, 17, 21, 19, 23, 15, 16, 20, 21];

    /** @var list<int> */
    public array $previousClients = [18, 15, 17, 12, 16, 17, 19, 18, 13, 16, 20, 16, 18, 17, 19, 17, 21, 18, 19, 20];

    /** @var list<int> */
    public array $subscriptions = [14, 18, 13, 20, 15, 22, 18, 29, 19, 25, 21, 31, 18, 23, 26, 20, 28, 25, 22, 30];

    /** @return list<array{id: string, label: string, days: int, value: string, trend: string, trendVariant: string, values: list<int>, comparison: list<int>}> */
    public function dashboardMetrics(): array
    {
        $samples = [
            "sales" => [
                7 => ["75%", "+7%", [75]],
                30 => ["71%", "+3%", [71]],
                90 => ["68%", "−2%", [68]],
            ],
            "revenue" => [
                7 => ["$4,300", "+8%", $this->revenue],
                30 => ["$18,640", "+12%", [21, 29, 23, 37, 32, 41, 35, 52, 46, 57]],
                90 => ["$52,180", "+5%", [30, 40, 38, 46, 37, 45, 50, 44, 49, 62]],
            ],
            "new-clients" => [
                7 => ["6,782", "0%", $this->newClients, $this->previousClients],
                30 => ["24,610", "+6%", [14, 17, 16, 20, 21, 16, 23, 19, 24, 26], [16, 18, 14, 19, 18, 17, 21, 20, 19, 22]],
                90 => ["70,204", "+3%", [17, 21, 24, 19, 23, 26, 28, 25, 30, 29], [16, 20, 23, 22, 21, 25, 23, 27, 26, 27]],
            ],
            "active-subscriptions" => [
                7 => ["2,986", "+4%", $this->subscriptions],
                30 => ["2,910", "+7%", [12, 18, 16, 22, 25, 19, 28, 23, 30, 33]],
                90 => ["2,740", "+11%", [10, 12, 11, 18, 17, 22, 24, 21, 28, 31]],
            ],
        ];

        $metrics = [];
        foreach (self::METRIC_LABELS as $id => $label) {
            $days = $this->metricRanges[$id] ?? 7;
            [$value, $trend, $values] = $samples[$id][$days];
            $metrics[] = [
                "id" => $id,
                "label" => $label,
                "days" => $days,
                "value" => $value,
                "trend" => $trend,
                "trendVariant" => match ($trend[0]) {
                    "+" => "success",
                    "0" => "neutral",
                    default => "danger",
                },
                "values" => $values,
                "comparison" => $samples[$id][$days][3] ?? [],
            ];
        }

        return $metrics;
    }

    #[PageAction]
    public function setMetricRange(string $metric, int $days): void
    {
        if (isset(self::METRIC_LABELS[$metric]) && in_array($days, $this->metricRangeOptions, true)) {
            $this->metricRanges[$metric] = $days;
        }
    }

    /** @var array<string, int> */
    public array $locationVisits = [
        "AE" => 500, "AF" => 200, "AL" => 200, "AM" => 100, "AO" => 300, "AR" => 500, "AT" => 500, "AU" => 700,
        "AZ" => 300, "BA" => 200, "BD" => 400, "BE" => 500, "BF" => 100, "BG" => 200, "BI" => 100, "BJ" => 100,
        "BN" => 200, "BO" => 200, "BR" => 800, "BS" => 100, "BT" => 100, "BW" => 200, "BY" => 300, "BZ" => 100,
        "CA" => 700, "CD" => 200, "CF" => 100, "CG" => 200, "CH" => 600, "CI" => 200, "CL" => 400, "CM" => 200,
        "CN" => 900, "CO" => 500, "CR" => 200, "CY" => 200, "CZ" => 400, "DE" => 800, "DJ" => 100, "DK" => 500,
        "DO" => 300, "DZ" => 400, "EC" => 300, "EE" => 200, "EG" => 500, "ER" => 100, "ES" => 700, "ET" => 200,
        "FI" => 500, "FJ" => 100, "FR" => 800, "GA" => 200, "GB" => 800, "GE" => 200, "GH" => 200, "GM" => 100,
        "GN" => 100, "GQ" => 200, "GR" => 500, "GT" => 200, "GW" => 100, "GY" => 100, "HN" => 200, "HR" => 300,
        "HT" => 100, "HU" => 400, "ID" => 600, "IE" => 500, "IL" => 500, "IN" => 700, "IQ" => 300, "IR" => 500,
        "IS" => 200, "IT" => 800, "JM" => 200, "JO" => 200, "JP" => 900, "KE" => 200, "KG" => 100, "KH" => 200,
        "KR" => 600, "KW" => 400, "KZ" => 400, "LA" => 100, "LB" => 200, "LK" => 200, "LR" => 100, "LS" => 100,
        "LT" => 200, "LU" => 300, "LV" => 200, "LY" => 300, "MA" => 300, "MD" => 100, "ME" => 100, "MG" => 100,
        "MK" => 100, "ML" => 100, "MM" => 200, "MN" => 100, "MR" => 100, "MW" => 100, "MX" => 700, "MY" => 500,
        "MZ" => 200, "NA" => 200, "NE" => 100, "NG" => 500, "NI" => 100, "NL" => 600, "NO" => 500, "NP" => 200,
        "NZ" => 400, "OM" => 300, "PA" => 200, "PE" => 400, "PG" => 100, "PH" => 400, "PK" => 400, "PL" => 1000,
        "PT" => 500, "PY" => 200, "QA" => 400, "RO" => 400, "RS" => 200, "RU" => 700, "RW" => 100, "SA" => 500,
        "SB" => 100, "SD" => 300, "SE" => 500, "SI" => 200, "SK" => 300, "SL" => 100, "SN" => 200, "SR" => 100,
        "SV" => 200, "SY" => 300, "SZ" => 100, "TD" => 100, "TG" => 100, "TH" => 500, "TJ" => 100, "TL" => 100,
        "TM" => 100, "TN" => 200, "TR" => 600, "TT" => 200, "TW" => 500, "TZ" => 200, "UA" => 400, "UG" => 200,
        "US" => 1000, "UY" => 200, "UZ" => 200, "VE" => 500, "VN" => 400, "VU" => 100, "YE" => 200, "ZA" => 500,
        "ZM" => 200, "ZW" => 100, "AG" => 100, "BB" => 100, "BH" => 200, "CV" => 100, "DM" => 100, "GD" => 100,
        "HK" => 500, "KI" => 100, "KM" => 100, "KN" => 100, "LC" => 100, "MT" => 100, "MU" => 100, "MV" => 100,
        "SC" => 100, "SG" => 500, "ST" => 100, "TO" => 100, "VC" => 100, "WS" => 100,
    ];

    public int $storageCapacity = 8000;

    /** @var list<array{label: string, color: string, value: int}> */
    public array $storage = [
        ["label" => "Regular", "color" => "primary", "value" => 3520],
        ["label" => "System", "color" => "info", "value" => 1520],
        ["label" => "Shared", "color" => "success", "value" => 720],
    ];

    public function storageUsed(): int
    {
        return array_sum(array_column($this->storage, "value"));
    }

    /** @return list<array{label: string, color: string}> */
    public function storageLegend(): array
    {
        $legend = array_map(static fn (array $item): array => [
            "label" => $item["label"] . " " . number_format($item["value"]) . " MB",
            "color" => $item["color"],
        ], $this->storage);
        $legend[] = [
            "label" => "Free " . number_format($this->storageCapacity - $this->storageUsed()) . " MB",
            "color" => "secondary",
        ];

        return $legend;
    }

    /** @var list<array{person: string, action: string, subject: string, time: string, unread: bool, photo?: string}> */
    public array $activity = [
        ["person" => "Maya Chen", "action" => "published", "subject" => "the reporting update", "time" => "12 minutes ago", "unread" => true, "photo" => "/activity-avatars/001f.jpg"],
        ["person" => "Noah Reed", "action" => "merged", "subject" => "the dashboard filters", "time" => "34 minutes ago", "unread" => true, "photo" => "/activity-avatars/001m.jpg"],
        ["person" => "Leo Martin", "action" => "exported", "subject" => "the monthly sales report", "time" => "1 hour ago", "unread" => true, "photo" => "/activity-avatars/002m.jpg"],
        ["person" => "Ava Patel", "action" => "resolved", "subject" => "the billing notification issue", "time" => "3 hours ago", "unread" => true, "photo" => "/activity-avatars/002f.jpg"],
        ["person" => "Sofia Kim", "action" => "reviewed", "subject" => "the mobile layouts", "time" => "5 hours ago", "unread" => false, "photo" => "/activity-avatars/003f.jpg"],
        ["person" => "Owen Ellis", "action" => "updated", "subject" => "the onboarding checklist", "time" => "1 day ago", "unread" => false, "photo" => "/activity-avatars/003m.jpg"],
        ["person" => "Isabel Duarte", "action" => "shared", "subject" => "the weekly metrics", "time" => "1 day ago", "unread" => false],
        ["person" => "Amir Hassan", "action" => "completed", "subject" => "the invoice review", "time" => "2 days ago", "unread" => false],
    ];

    /** @var list<int> */
    public array $purchases = [3, 5, 4, 6, 8, 7, 22, 8, 12, 6, 9, 5, 14, 29, 17, 19, 16, 25, 34, 40, 54, 60, 48, 53, 70];

    /** @var list<array{author: string, description: string, date: string}> */
    public array $commits = [
        ["author" => "Maya Chen", "description" => "Polish the reporting dashboard", "date" => "Jun 23"],
        ["author" => "Noah Reed", "description" => "Add period filters to reports", "date" => "Jun 23"],
        ["author" => "Ava Patel", "description" => "Improve billing notifications", "date" => "Jun 22"],
        ["author" => "Leo Martin", "description" => "Update export validation", "date" => "Jun 21"],
        ["author" => "Maya Chen", "description" => "Add dashboard smoke checks", "date" => "Jun 20"],
    ];

    /** @var list<array{path: string, visitors: string, unique: string, bounce: string, trend: list<int>}> */
    public array $visitedPages = [
        ["path" => "/", "visitors" => "5,896", "unique" => "3,710", "bounce" => "37.5%", "trend" => [35, 36, 34, 40, 38, 39, 37]],
        ["path" => "/pricing", "visitors" => "3,667", "unique" => "2,556", "bounce" => "23.4%", "trend" => [31, 28, 26, 27, 24, 25, 23]],
        ["path" => "/docs", "visitors" => "3,109", "unique" => "2,011", "bounce" => "19.2%", "trend" => [20, 19, 22, 21, 18, 20, 19]],
        ["path" => "/blog", "visitors" => "2,798", "unique" => "1,632", "bounce" => "44.1%", "trend" => [38, 42, 39, 41, 43, 42, 44]],
        ["path" => "/examples", "visitors" => "2,043", "unique" => "1,382", "bounce" => "31.8%", "trend" => [34, 31, 35, 33, 34, 30, 32]],
        ["path" => "/changelog", "visitors" => "1,470", "unique" => "928", "bounce" => "28.6%", "trend" => [26, 29, 27, 30, 28, 27, 29]],
    ];

    /** @var list<array{network: string, visitors: int}> */
    public array $socialTraffic = [
        ["network" => "Instagram", "visitors" => 3550],
        ["network" => "X", "visitors" => 1798],
        ["network" => "Facebook", "visitors" => 1245],
        ["network" => "TikTok", "visitors" => 986],
        ["network" => "Pinterest", "visitors" => 854],
        ["network" => "VK", "visitors" => 650],
        ["network" => "LinkedIn", "visitors" => 420],
    ];

    /** @var list<array{id: int, title: string, due: string, progress: string, comments: int, assignee: string}> */
    public array $tasks = [
        ["id" => 1, "title" => "Review dashboard filters", "due" => "Jun 24", "progress" => "3/5", "comments" => 4, "assignee" => "Maya Chen"],
        ["id" => 2, "title" => "Update billing notifications", "due" => "Jun 25", "progress" => "2/7", "comments" => 2, "assignee" => "Ava Patel"],
        ["id" => 3, "title" => "Test the export workflow", "due" => "Jun 26", "progress" => "5/6", "comments" => 3, "assignee" => "Leo Martin"],
        ["id" => 4, "title" => "Publish the reporting notes", "due" => "Jun 27", "progress" => "1/4", "comments" => 1, "assignee" => "Noah Reed"],
        ["id" => 5, "title" => "Check mobile layouts", "due" => "Jun 28", "progress" => "2/6", "comments" => 5, "assignee" => "Maya Chen"],
    ];

    /** @var list<int> */
    #[State]
    public array $completedTaskIds = [1, 3];

    /** @var list<array{number: string, subject: string, client: string, vat: string, date: string, status: string, variant: string, price: string}> */
    public array $invoices = [
        ["number" => "001401", "subject" => "Reporting dashboard", "client" => "Juniper Studio", "vat" => "EU-104251", "date" => "Jun 12", "status" => "Paid", "variant" => "success", "price" => "$1,250.00"],
        ["number" => "001402", "subject" => "Support retainer", "client" => "Northwind Labs", "vat" => "EU-104252", "date" => "Jun 14", "status" => "Pending", "variant" => "warning", "price" => "$480.00"],
        ["number" => "001403", "subject" => "Data export setup", "client" => "Harbor Works", "vat" => "EU-104253", "date" => "Jun 15", "status" => "Paid", "variant" => "success", "price" => "$760.00"],
        ["number" => "001404", "subject" => "Billing integration", "client" => "Atlas Systems", "vat" => "EU-104254", "date" => "Jun 16", "status" => "Overdue", "variant" => "danger", "price" => "$2,150.00"],
        ["number" => "001405", "subject" => "Analytics review", "client" => "Cedar Labs", "vat" => "EU-104255", "date" => "Jun 18", "status" => "Paid", "variant" => "success", "price" => "$640.00"],
        ["number" => "001406", "subject" => "Accessibility audit", "client" => "Juniper Studio", "vat" => "EU-104251", "date" => "Jun 19", "status" => "Pending", "variant" => "warning", "price" => "$950.00"],
        ["number" => "001407", "subject" => "Hosting renewal", "client" => "Harbor Works", "vat" => "EU-104253", "date" => "Jun 20", "status" => "Paid", "variant" => "success", "price" => "$320.00"],
        ["number" => "001408", "subject" => "Design review", "client" => "Northwind Labs", "vat" => "EU-104252", "date" => "Jun 21", "status" => "Draft", "variant" => "secondary", "price" => "$540.00"],
    ];

    /** @var list<array{label: string, color: string, values: list<int>}> */
    public array $traffic = [
        ["label" => "Web", "color" => "primary", "values" => [1, 0, 0, 0, 0, 1, 1, 0, 0, 0, 2, 12, 5, 8, 22, 6, 8, 6, 4, 1, 8, 24, 29, 51, 40, 47, 23, 26, 50, 26, 41, 22, 46, 47, 81, 46, 6]],
        ["label" => "Social", "color" => "azure", "values" => [2, 5, 4, 3, 3, 1, 4, 7, 5, 1, 2, 5, 3, 2, 6, 7, 7, 1, 5, 5, 2, 12, 4, 6, 18, 3, 5, 2, 13, 15, 20, 47, 18, 15, 11, 10, 0]],
        ["label" => "Other", "color" => "green", "values" => [2, 9, 1, 7, 8, 3, 6, 5, 5, 4, 6, 4, 1, 9, 3, 6, 7, 5, 2, 8, 4, 9, 1, 2, 6, 7, 5, 1, 8, 3, 2, 3, 4, 9, 7, 1, 6]],
    ];

    /** @var list<int> */
    #[State]
    public array $hiddenTraffic = [];

    /** @return list<string> */
    public function trafficDateLabels(): array
    {
        $date = new DateTimeImmutable("2024-06-20");
        $labels = [];
        foreach ($this->traffic[0]["values"] as $_) {
            $labels[] = $date->format("d M");
            $date = $date->modify("+1 day");
        }

        return $labels;
    }

    public function taskIsComplete(int $id): bool
    {
        return in_array($id, $this->completedTaskIds, true);
    }

    public function personPhoto(string $name): string
    {
        foreach ($this->activity as $event) {
            if ($event["person"] === $name) {
                return $event["photo"] ?? "";
            }
        }

        return "";
    }

    #[PageAction]
    public function setTaskCompleted(int $id, bool $completed): void
    {
        if (!in_array($id, array_column($this->tasks, "id"), true) || $this->taskIsComplete($id) === $completed) {
            return;
        }

        if ($completed) {
            $this->completedTaskIds[] = $id;
        } else {
            $this->completedTaskIds = array_values(array_diff($this->completedTaskIds, [$id]));
        }
    }

    public function invoiceRows(): PagedCollection
    {
        $query = trim($this->invoiceQuery);
        $rows = [];
        foreach ($this->invoices as $invoice) {
            if (in_array($invoice["number"], $this->paidInvoices, true)) {
                $invoice["status"] = "Paid";
                $invoice["variant"] = "success";
            }
            $searchable = implode(" ", [$invoice["number"], $invoice["subject"], $invoice["client"], $invoice["vat"], $invoice["status"]]);
            if ($query === "" || stripos($searchable, $query) !== false) {
                $rows[] = $invoice;
            }
        }

        $page = PagedCollection::clampPage($this->invoicePage, count($rows), $this->invoicePageSize);

        return PagedCollection::fromPage(
            array_slice($rows, ($page - 1) * $this->invoicePageSize, $this->invoicePageSize),
            totalCount: count($rows),
            currentPage: $page,
            pageSize: $this->invoicePageSize,
        );
    }

    /** @return list<int> */
    public function invoicePageSizes(): array
    {
        return self::INVOICE_PAGE_SIZES;
    }

    #[PageAction]
    public function resizeInvoicePage(): void
    {
        if (in_array($this->requestedInvoicePageSize, self::INVOICE_PAGE_SIZES, true)) {
            $this->invoicePageSize = $this->requestedInvoicePageSize;
            $this->invoicePage = 1;
        }
    }

    #[PageAction]
    public function searchInvoices(): void
    {
        $this->invoiceQuery = trim($this->invoiceQuery);
        $this->invoicePage = 1;
    }

    #[PageAction]
    public function setInvoicePage(int $page): void
    {
        $this->invoicePage = max(1, $page);
    }

    #[PageAction]
    public function viewInvoice(string $number): void
    {
        if ($this->findInvoice($number) !== null) {
            $this->selectedInvoice = $number;
        }
    }

    #[PageAction]
    public function closeInvoice(): void
    {
        $this->selectedInvoice = "";
    }

    #[PageAction]
    public function markInvoicePaid(string $number): void
    {
        $invoice = $this->findInvoice($number);
        if ($invoice === null || !in_array($invoice["status"], ["Pending", "Overdue"], true) || in_array($number, $this->paidInvoices, true)) {
            return;
        }

        $this->paidInvoices[] = $number;
        $this->invoiceNotice = "Invoice {$number} marked paid.";
    }

    /** @return array<string, string> */
    public function invoiceDetails(): array
    {
        $invoice = $this->findInvoice($this->selectedInvoice);
        if ($invoice === null) {
            return [];
        }

        return [
            "Subject" => $invoice["subject"],
            "Client" => $invoice["client"],
            "VAT no." => $invoice["vat"],
            "Created" => $invoice["date"],
            "Status" => in_array($invoice["number"], $this->paidInvoices, true) ? "Paid" : $invoice["status"],
            "Price" => $invoice["price"],
        ];
    }

    /** @return array{number: string, subject: string, client: string, vat: string, date: string, status: string, variant: string, price: string}|null */
    private function findInvoice(string $number): ?array
    {
        foreach ($this->invoices as $invoice) {
            if ($invoice["number"] === $number) {
                return $invoice;
            }
        }

        return null;
    }

    #[PageAction]
    public function toggleTraffic(int $series): void
    {
        if (!isset($this->traffic[$series])) {
            return;
        }

        if (in_array($series, $this->hiddenTraffic, true)) {
            $this->hiddenTraffic = array_values(array_diff($this->hiddenTraffic, [$series]));
        } else {
            $this->hiddenTraffic[] = $series;
        }
    }
}
