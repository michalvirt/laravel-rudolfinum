<?php

namespace App\Enums;

enum ReportKind: string
{
    case Bug = 'bug';
    case Feature = 'feature';

    /**
     * The name shown on the reports page.
     */
    public function label(): string
    {
        return __("enums.report_kind.{$this->value}");
    }
}
