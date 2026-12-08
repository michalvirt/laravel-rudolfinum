<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdatePlanMonthStaffVisibilityRequest;
use App\Models\PlanEvent;
use App\Models\PlanMonthSetting;
use App\Services\EmailNotifier;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Throwable;

class PlanCalendarStaffVisibilityController extends Controller
{
    /**
     * Show the operators and engineers of a month in the plan calendar view, which publishes the month.
     * Only a user who may unpublish a month can hide a published month again (see the request).
     *
     * Publishing a month, also one that was unpublished before, marks the changed events of the month as acknowledged by the users assigned to them,
     * so the changes accepted while the month was hidden are not announced to them, and sends every assigned
     * user one email with all of their events of the month. A failed notification never fails the publishing.
     */
    public function __invoke(UpdatePlanMonthStaffVisibilityRequest $request, EmailNotifier $notifier): RedirectResponse
    {
        $month = $request->validated('month');
        $visible = $request->boolean('visible');

        DB::transaction(function () use ($month, $visible, $notifier): void {
            $wasVisible = (bool) PlanMonthSetting::where('month', $month)->value('staff_visible');

            PlanMonthSetting::updateOrCreate(['month' => $month], ['staff_visible' => $visible]);

            if ($visible && ! $wasVisible) {
                $events = $this->eventsOf(CarbonImmutable::createFromFormat('!Y-m', $month));

                $this->acknowledgeChangesOf($events);

                DB::afterCommit(function () use ($notifier, $month, $events): void {
                    try {
                        $notifier->notifyPlanMonthPublished($month, $events);
                    } catch (Throwable $exception) {
                        report($exception);
                    }
                });
            }
        });

        return back();
    }

    /**
     * Get the events of a month with their objects, ordered by date and then like in the plan calendar.
     *
     * @return Collection<int, PlanEvent>
     */
    private function eventsOf(CarbonImmutable $month): Collection
    {
        return PlanEvent::whereDate('date', '>=', $month->toDateString())
            ->whereDate('date', '<=', $month->endOfMonth()->toDateString())
            ->with('objects')
            ->orderBy('date')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();
    }

    /**
     * @param  Collection<int, PlanEvent>  $events
     */
    private function acknowledgeChangesOf(Collection $events): void
    {
        $events
            ->where('original_text_changed', true)
            ->each(fn (PlanEvent $event) => $event->changeAcknowledgedBy()->syncWithoutDetaching($event->assignedUserIds()));
    }
}
