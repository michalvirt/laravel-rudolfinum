<?php

namespace App\Http\Controllers;

use App\Http\Requests\ExportPlanCalendarRequest;
use App\Services\PlanCalendarPdfExporter;
use Illuminate\Http\Response;

class PlanCalendarEditPdfExportController extends Controller
{
    /**
     * Download all events of a month as a PDF file, with the staff even while it is hidden in the view.
     */
    public function __invoke(ExportPlanCalendarRequest $request, PlanCalendarPdfExporter $exporter): Response
    {
        return $exporter->download($request->validated('month'), revealStaff: true);
    }
}
