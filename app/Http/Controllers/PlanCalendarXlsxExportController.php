<?php

namespace App\Http\Controllers;

use App\Http\Requests\ExportPlanCalendarRequest;
use App\Services\PlanCalendarXlsxExporter;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PlanCalendarXlsxExportController extends Controller
{
    /**
     * Download all events of a month as an XLSX file.
     */
    public function __invoke(ExportPlanCalendarRequest $request, PlanCalendarXlsxExporter $exporter): StreamedResponse
    {
        return $exporter->download($request->validated('month'));
    }
}
