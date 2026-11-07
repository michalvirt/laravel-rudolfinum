<?php

namespace App\Http\Controllers;

use App\Enums\PlanCalendarEventsFilter;
use App\Http\Requests\UpdatePlanCalendarEventsFilterRequest;
use Illuminate\Http\RedirectResponse;

class PlanCalendarEventsFilterController extends Controller
{
    /**
     * Remember in the session whether the plan calendar view shows the events of the user or all events.
     *
     * The choice is not stored in the database, so the default of the permission group applies again after a login.
     */
    public function __invoke(UpdatePlanCalendarEventsFilterRequest $request): RedirectResponse
    {
        $request->session()->put(
            PlanCalendarEventsFilter::SESSION_KEY,
            PlanCalendarEventsFilter::from($request->validated('events_filter'))->value,
        );

        return back();
    }
}
