<?php

namespace App\Http\Controllers;

use App\Enums\PlanCalendarEventsFilter;
use App\Http\Requests\ShowCalendarRequest;
use App\Services\PlanCalendarBuilder;
use Inertia\Inertia;
use Inertia\Response;

class PlanCalendarViewController extends Controller
{
    /**
     * Show every day of the requested month (defaults to the current month) as a row.
     *
     * Only the events of the user are listed when the user chose so (or did not choose and the default of the
     * permission group says so). `eventsFilter` is that choice, `eventsFilterFallback` tells that all events are
     * listed anyway because the user has none in the month or the staff of the month is hidden.
     */
    public function __invoke(ShowCalendarRequest $request, PlanCalendarBuilder $builder): Response
    {
        $user = $request->user();
        $eventsFilter = $user->planCalendarEventsFilter();

        $calendar = $builder->month(
            $request->query('month'),
            viewer: $user,
            onlyAssignedTo: $eventsFilter === PlanCalendarEventsFilter::Mine ? $user : null,
        );

        return Inertia::render('plan-calendar-view', [
            ...$calendar,
            'eventsFilter' => $eventsFilter->value,
            'eventsFilterFallback' => $calendar['eventsFilterFallback'] ?? false,
            'staff' => $builder->staff(),
        ]);
    }
}
