<?php

declare(strict_types=1);

namespace Showcase\Components;

use Atom\View\Component\TemplateComponent;

final class ReportContributorsTable extends TemplateComponent
{
    public string $tableClass = "";
    public string $label = "Report contributors";
    public bool $avatars = false;

    /** @var list<array{name: string, email: string, status: string, variant: string, avatar: string}> */
    public array $members = [
        ["name" => "Sam Rivera", "email" => "sam@example.com", "status" => "Active", "variant" => "success", "avatar" => "/activity-avatars/001m.jpg"],
        ["name" => "Jamie Chen", "email" => "jamie@example.com", "status" => "Pending", "variant" => "warning", "avatar" => "/activity-avatars/001f.jpg"],
        ["name" => "Alex Morgan", "email" => "alex@example.com", "status" => "Inactive", "variant" => "danger", "avatar" => ""],
    ];
}
