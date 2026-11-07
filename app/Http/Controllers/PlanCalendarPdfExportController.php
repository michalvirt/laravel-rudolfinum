<?php

namespace App\Http\Controllers;

use App\Http\Requests\ExportPlanCalendarRequest;
use App\Services\PlanCalendarPdfExporter;
use Illuminate\Http\Response;

class PlanCalendarPdfExportController extends Controller
{
    /**
     * Download all events of a month as a PDF file.
     */
    public function __invoke(ExportPlanCalendarRequest $request, PlanCalendarPdfExporter $exporter): Response
    {
        return $exporter->download($request->validated('month'));
    }
}
