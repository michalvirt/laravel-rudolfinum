<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateReportAdminRequest;
use App\Models\Report;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class ReportAdminController extends Controller
{
    /**
     * Set the workflow label and the administrator notes of a report.
     */
    public function update(UpdateReportAdminRequest $request, Report $report): RedirectResponse
    {
        $report->update($request->validated());

        Inertia::flash('success', __('flash.report.admin_updated', ['title' => $report->title]));

        return back();
    }
}
