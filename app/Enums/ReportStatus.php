<?php

namespace App\Enums;

enum ReportStatus: string
{
    case Todo = 'todo';
    case InProgress = 'in_progress';
    case Waiting = 'waiting';
    case Done = 'done';
    case Rejected = 'rejected';

    /**
     * The name shown on the reports page.
     */
    public function label(): string
    {
        return __("enums.report_status.{$this->value}");
    }
}
