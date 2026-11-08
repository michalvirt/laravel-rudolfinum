<?php

namespace App\Http\Controllers;

use App\Http\Requests\ReorderReportsRequest;
use App\Models\Report;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

class ReportOrderController extends Controller
{
    /**
     * Save the priority order of every report.
     */
    public function __invoke(ReorderReportsRequest $request): RedirectResponse
    {
        DB::transaction(function () use ($request): void {
            foreach ($request->orderedIds() as $position => $id) {
                Report::query()->whereKey($id)->update(['position' => $position]);
            }
        });

        return back();
    }
}
