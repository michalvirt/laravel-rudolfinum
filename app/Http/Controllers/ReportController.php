<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Enums\ReportStatus;
use App\Http\Requests\SaveReportRequest;
use App\Models\Report;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ReportController extends Controller
{
    /**
     * List every report in priority order. Administrator notes are included only for a user who can manage reports.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $canManageReports = $user->hasPermission(Permission::ManageReports);

        return Inertia::render('reports', [
            'canManageReports' => $canManageReports,
            'reports' => Report::query()
                ->with('user')
                ->orderBy('position')
                ->orderBy('created_at')
                ->orderBy('id')
                ->get()
                ->map(fn (Report $report): array => $this->present($report, $user, $canManageReports))
                ->all(),
        ]);
    }

    /**
     * Store a report of the signed-in user. It starts as to do, at the end of the list.
     * A posted status, position or administrator note is ignored.
     */
    public function store(SaveReportRequest $request): RedirectResponse
    {
        $max = Report::query()->max('position');

        $report = Report::create([
            ...$request->validated(),
            'user_id' => $request->user()->id,
            'status' => ReportStatus::Todo,
            'position' => $max === null ? 0 : ((int) $max) + 1,
        ]);

        Inertia::flash('success', __('flash.report.created', ['title' => $report->title]));

        return back();
    }

    /**
     * Update the kind, title and description of a report the signed-in user wrote.
     * A posted status, position or administrator note is ignored.
     */
    public function update(SaveReportRequest $request, Report $report): RedirectResponse
    {
        abort_if($report->user_id !== $request->user()->id, 403);

        $report->update($request->validated());

        Inertia::flash('success', __('flash.report.updated', ['title' => $report->title]));

        return back();
    }

    /**
     * The page row of a report. `admin_notes` is present only when the viewer may manage reports.
     *
     * @return array{
     *     id: string,
     *     kind: string,
     *     title: string,
     *     description: string,
     *     author: string,
     *     status: string,
     *     position: int,
     *     isOwn: bool,
     *     admin_notes?: string|null,
     * }
     */
    private function present(Report $report, User $viewer, bool $canManageReports): array
    {
        $row = [
            'id' => $report->id,
            'kind' => $report->kind->value,
            'title' => $report->title,
            'description' => $report->description,
            'author' => $report->user->fullName(),
            'status' => $report->status->value,
            'position' => $report->position,
            'isOwn' => $report->user_id === $viewer->id,
        ];

        if ($canManageReports) {
            $row['admin_notes'] = $report->admin_notes;
        }

        return $row;
    }
}
