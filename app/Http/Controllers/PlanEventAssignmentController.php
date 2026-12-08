<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdatePlanEventAssignmentsRequest;
use App\Models\PlanEvent;
use App\Models\PlanMonthSetting;
use App\Services\EmailNotifier;
use Illuminate\Http\RedirectResponse;
use Throwable;

class PlanEventAssignmentController extends Controller
{
    /**
     * Save the operators and engineers assigned to an event.
     *
     * In a published month, the users who were newly assigned to the event and the users who were taken off it are
     * notified. A user who only moved to another position of the event is not. A failed notification never fails
     * the save.
     */
    public function __invoke(UpdatePlanEventAssignmentsRequest $request, PlanEvent $planEvent, EmailNotifier $notifier): RedirectResponse
    {
        $previousUserIds = $planEvent->assignedUserIds();

        $planEvent->update($request->assignments());

        $currentUserIds = $planEvent->assignedUserIds();
        $assignedUserIds = array_values(array_diff($currentUserIds, $previousUserIds));
        $unassignedUserIds = array_values(array_diff($previousUserIds, $currentUserIds));

        if (($assignedUserIds !== [] || $unassignedUserIds !== []) && PlanMonthSetting::isStaffVisibleOn($planEvent->date)) {
            try {
                $notifier->notifyPlanAssignmentChanged($planEvent, $assignedUserIds, $unassignedUserIds);
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        return back();
    }
}
