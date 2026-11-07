<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdatePlanAvailabilityRequest;
use App\Services\PlanAvailabilityService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class PlanCalendarAvailabilityController extends Controller
{
    /**
     * Mark a day as one the logged in user has time to work, or clear the mark again.
     *
     * Selecting a day that is already selected keeps its original timestamp, so the order is kept. Clearing a day
     * also takes the user off the events of that day and tells the planners, see `PlanAvailabilityService`.
     */
    public function __invoke(UpdatePlanAvailabilityRequest $request, PlanAvailabilityService $availability): RedirectResponse
    {
        $user = $request->user();
        $date = $request->validated('date');

        if ($request->boolean('available')) {
            $availability->select($user, $date);
        } elseif ($availability->deselect($user, $date) !== []) {
            Inertia::flash('success', 'You were removed from the day and the planners were notified.');
        }

        return back();
    }
}
