<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdatePlanMonthStaffVisibilityRequest;
use App\Models\PlanEvent;
use App\Models\PlanMonthSetting;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

class PlanCalendarStaffVisibilityController extends Controller
{
    /**
     * Show or hide the operators and engineers of a month in the plan calendar view.
     *
     * Showing a hidden month marks the changed events of the month as acknowledged by the users assigned to them,
     * so the changes accepted while the month was hidden are not announced to them.
     */
    public function __invoke(UpdatePlanMonthStaffVisibilityRequest $request): RedirectResponse
    {
        $month = $request->validated('month');
        $visible = $request->boolean('visible');

        DB::transaction(function () use ($month, $visible): void {
            $wasVisible = (bool) PlanMonthSetting::where('month', $month)->value('staff_visible');

            PlanMonthSetting::updateOrCreate(['month' => $month], ['staff_visible' => $visible]);

            if ($visible && ! $wasVisible) {
                $this->acknowledgeChangesOf(CarbonImmutable::createFromFormat('!Y-m', $month));
            }
        });

        return back();
    }

    private function acknowledgeChangesOf(CarbonImmutable $month): void
    {
        PlanEvent::whereDate('date', '>=', $month->toDateString())
            ->whereDate('date', '<=', $month->endOfMonth()->toDateString())
            ->where('original_text_changed', true)
            ->get()
            ->each(fn (PlanEvent $event) => $event->changeAcknowledgedBy()->syncWithoutDetaching($event->assignedUserIds()));
    }
}
