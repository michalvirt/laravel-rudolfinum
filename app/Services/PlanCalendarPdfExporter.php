<?php

namespace App\Services;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

/**
 * Exports the plan calendar of a month as an A4 landscape PDF file (one row per event).
 */
class PlanCalendarPdfExporter
{
    public function __construct(private readonly PlanCalendarExportTable $table) {}

    /**
     * Download the plan calendar of a month as `plan-calendar-YYYY-MM.pdf`.
     *
     * The PDF uses DejaVu Sans (bundled with dompdf), so Czech diacritics are printed correctly.
     *
     * @param  string|null  $requestedMonth  a month formatted as Y-m, the current month when empty
     * @param  bool  $revealStaff  whether to list the operators and engineers of a month whose staff is not shown
     */
    public function download(?string $requestedMonth, bool $revealStaff = false): Response
    {
        $table = $this->table->month($requestedMonth, $revealStaff);

        return Pdf::loadView('exports.plan-calendar-pdf', $table)
            ->setPaper('a4', 'landscape')
            ->setOption(['defaultFont' => 'DejaVu Sans'])
            ->download($this->table->fileName($table['month']).'.pdf');
    }
}
