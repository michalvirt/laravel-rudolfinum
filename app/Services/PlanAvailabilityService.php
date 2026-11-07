<?php

namespace App\Services;

use App\Models\PlanEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Marks and clears the days a user is ready to work.
 */
class PlanAvailabilityService
{
    public function __construct(private readonly EmailNotifier $notifier) {}

    /**
     * Mark a day as one the user is ready to work. A day that is already marked keeps its original timestamp,
     * so the order in which users selected the day is kept.
     *
     * @param  string  $date  the day formatted as Y-m-d
     */
    public function select(User $user, string $date): void
    {
        if (! $user->planAvailabilities()->whereDate('date', $date)->exists()) {
            $user->planAvailabilities()->create(['date' => $date]);
        }
    }

    /**
     * Clear a day the user was ready to work and take the user off every event of that day.
     *
     * The availability is deleted and the operator and engineer positions of the user on the events of the day are
     * emptied in one transaction. Nothing happens when the user has no availability on the day (for example a
     * repeated request). The planners and administrators are notified after the transaction commits, and only
     * when the user was removed from at least one event. A failed notification never fails the deselection.
     *
     * @param  string  $date  the day formatted as Y-m-d
     * @return list<string|null> the names of the events the user was removed from, empty when there were none
     */
    public function deselect(User $user, string $date): array
    {
        $eventNames = DB::transaction(function () use ($user, $date): array {
            if ($user->planAvailabilities()->whereDate('date', $date)->delete() === 0) {
                return [];
            }

            $events = PlanEvent::query()
                ->whereDate('date', $date)
                ->assignedTo($user)
                ->orderBy('created_at')
                ->orderBy('id')
                ->get();

            $eventNames = [];

            foreach ($events as $event) {
                foreach (PlanEvent::ASSIGNMENT_COLUMNS as $column) {
                    if ($event->{$column} === $user->id) {
                        $event->{$column} = null;
                    }
                }

                $event->save();
                $eventNames[] = $event->name;
            }

            return $eventNames;
        });

        if ($eventNames !== []) {
            DB::afterCommit(function () use ($user, $date, $eventNames): void {
                try {
                    $this->notifier->notifyPlanAvailabilityRemoved($user, $date, $eventNames);
                } catch (Throwable $exception) {
                    report($exception);
                }
            });
        }

        return $eventNames;
    }
}
