<?php

declare(strict_types=1);

namespace Showcase\Pages\Components;

use Atom\Page\PageAction;
use Atom\Page\State;

trait ReportDropdownState
{
    #[State]
    public int $reportDays = 7;

    #[State]
    public string $exportFormat = "CSV";

    #[PageAction]
    public function selectReportDays(int $days): void
    {
        if (in_array($days, [7, 30, 90], true)) {
            $this->reportDays = $days;
        }
    }

    #[PageAction]
    public function selectExportFormat(string $format): void
    {
        if (in_array($format, ["CSV", "PDF"], true)) {
            $this->exportFormat = $format;
        }
    }
}
