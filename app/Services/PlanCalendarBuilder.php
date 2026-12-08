<?php

namespace App\Services;

use App\Models\PlanAvailability;
use App\Models\PlanEvent;
use App\Models\PlanEventCategory;
use App\Models\PlanEventObject;
use App\Models\PlanMonthSetting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class PlanCalendarBuilder
{
    /**
     * Describe every day of a month (the current month by default) with its plan events and
     * the users who have time to work on it, the ones who selected the day first at the top.
     *
     * The operators and engineers of a month are left out unless the planner showed them or `$revealStaff` is set.
     * An event awaits the acknowledgement of the `$viewer` when the staff is shown, its original text was changed by
     * an accepted change, the viewer is assigned to it and has not confirmed the change yet. Every day lists the
     * names of the events the viewer is assigned to (`myEventNames`) when the staff is shown, so the viewer knows
     * what clearing the day removes. It never tells anything about other users and does not depend on
     * `$onlyAssignedTo`.
     *
     * @param  string|null  $requestedMonth  a month formatted as Y-m
     * @param  bool  $revealStaff  whether to keep the operators and engineers of a month that is not shown in the view
     * @param  User|null  $viewer  the user who looks at the calendar
     * @param  User|null  $onlyAssignedTo  the user whose events to list; every event is listed (and `eventsFilterFallback`
     *                                     is true) when the month has no event of the user or its staff is not shown
     * @return array{month: string, monthLabel: string, previousMonth: string, nextMonth: string, currentMonth: string, today: string, staffVisible: bool, days: list<array<string, mixed>>, eventsFilterFallback?: bool}
     */
    public function month(?string $requestedMonth, bool $revealStaff = false, ?User $viewer = null, ?User $onlyAssignedTo = null): array
    {
        $today = CarbonImmutable::today();
        $month = filled($requestedMonth)
            ? CarbonImmutable::createFromFormat('!Y-m', $requestedMonth) ?: $today->startOfMonth()
            : $today->startOfMonth();

        $staffVisible = PlanMonthSetting::where('month', $month->format('Y-m'))->value('staff_visible') ?? false;
        $showStaff = $staffVisible || $revealStaff;

        $eventsOfMonth = PlanEvent::whereDate('date', '>=', $month->toDateString())
            ->whereDate('date', '<=', $month->endOfMonth()->toDateString())
            ->with(['googleSheetImport', 'objects.category'])
            ->orderBy('created_at')
            ->orderBy('id');

        $events = $onlyAssignedTo !== null && $showStaff
            ? (clone $eventsOfMonth)->assignedTo($onlyAssignedTo)->get()
            : null;

        $eventsFilterFallback = $onlyAssignedTo !== null && ($events === null || $events->isEmpty());

        if ($events === null || $events->isEmpty()) {
            $events = $eventsOfMonth->get();
        }

        $myEventNames = $showStaff ? $this->eventNamesOf($viewer, $month) : collect();

        $acknowledgedEventIds = $viewer === null || ! $showStaff
            ? []
            : $viewer->planEventChangeAcknowledgements()->whereIn('plan_events.id', $events->modelKeys())->pluck('plan_events.id')->all();

        $events = $events->groupBy(fn (PlanEvent $event): string => $event->date->toDateString());

        $availableUserIds = PlanAvailability::whereDate('date', '>=', $month->toDateString())
            ->whereDate('date', '<=', $month->endOfMonth()->toDateString())
            ->orderBy('created_at')
            ->orderBy('id')
            ->get()
            ->groupBy(fn (PlanAvailability $availability): string => $availability->date->toDateString())
            ->map(fn (Collection $availabilities): array => $availabilities->pluck('user_id')->all());

        $days = [];
        for ($day = $month; $day <= $month->endOfMonth(); $day = $day->addDay()) {
            $days[] = [
                'date' => $day->toDateString(),
                'day' => $day->day,
                'weekday' => $day->translatedFormat('l'),
                'isWeekend' => $day->isWeekend(),
                'isToday' => $day->isSameDay($today),
                'availableUserIds' => $availableUserIds->get($day->toDateString(), []),
                'myEventNames' => $myEventNames->get($day->toDateString(), []),
                'events' => $events->get($day->toDateString(), collect())
                    ->map(fn (PlanEvent $event): array => $this->event(
                        $event,
                        $showStaff,
                        $showStaff
                            && $viewer !== null
                            && $event->original_text_changed
                            && $event->isAssignedTo($viewer)
                            && ! in_array($event->id, $acknowledgedEventIds, true),
                    ))
                    ->all(),
            ];
        }

        return [
            ...($onlyAssignedTo === null ? [] : ['eventsFilterFallback' => $eventsFilterFallback]),
            'month' => $month->format('Y-m'),
            'monthLabel' => Str::ucfirst($month->translatedFormat('F Y')),
            'previousMonth' => $month->subMonthNoOverflow()->format('Y-m'),
            'nextMonth' => $month->addMonthNoOverflow()->format('Y-m'),
            'currentMonth' => $today->format('Y-m'),
            'today' => $today->toDateString(),
            'staffVisible' => (bool) $staffVisible,
            'days' => $days,
        ];
    }

    /**
     * The days between two days (inclusive) the user is assigned to an event as operator or engineer, each with the
     * categories of the objects of those events (each category once, in the order it first appears). A day the user
     * has no event on is missing, a day with events without objects has no categories, and so is a day of a month
     * whose staff is hidden in the plan calendar view. Events of other users are never loaded.
     *
     * @return array<string, list<array{id: string, label: string, background_color: string, font_color: string}>> the categories per day (Y-m-d)
     */
    public function categoriesOfEventsAssignedTo(User $user, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $categories = [];

        $months = [];
        for ($month = $from->startOfMonth(); $month <= $to; $month = $month->addMonthNoOverflow()) {
            $months[] = $month->format('Y-m');
        }

        $visibleMonths = PlanMonthSetting::whereIn('month', $months)->where('staff_visible', true)->pluck('month')->all();

        $events = PlanEvent::whereDate('date', '>=', $from->toDateString())
            ->whereDate('date', '<=', $to->toDateString())
            ->assignedTo($user)
            ->with('objects.category')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get()
            ->groupBy(fn (PlanEvent $event): string => $event->date->toDateString());

        foreach ($events as $date => $eventsOnDate) {
            if (! is_string($date) || ! in_array(substr($date, 0, 7), $visibleMonths, true)) {
                continue;
            }

            $categories[$date] = array_values($eventsOnDate
                ->flatMap(fn (PlanEvent $event): Collection => $event->objects->pluck('category'))
                ->unique('id')
                ->map(fn (PlanEventCategory $category): array => $this->category($category))
                ->all());
        }

        return $categories;
    }

    /**
     * The days between two days (inclusive) the user marked as ready to work (Y-m-d), no other user's days.
     *
     * @return list<string>
     */
    public function availableDatesOf(User $user, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return array_values($user->planAvailabilities()
            ->whereDate('date', '>=', $from->toDateString())
            ->whereDate('date', '<=', $to->toDateString())
            ->get()
            ->map(fn (PlanAvailability $availability): string => $availability->date->toDateString())
            ->all());
    }

    /**
     * The names of the events of a month the user is assigned to as operator or engineer, per day (Y-m-d).
     *
     * @return Collection<int|string, list<string|null>>
     */
    private function eventNamesOf(?User $user, CarbonImmutable $month): Collection
    {
        if ($user === null) {
            return collect();
        }

        return PlanEvent::whereDate('date', '>=', $month->toDateString())
            ->whereDate('date', '<=', $month->endOfMonth()->toDateString())
            ->assignedTo($user)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get()
            ->groupBy(fn (PlanEvent $event): string => $event->date->toDateString())
            ->map(fn (Collection $events): array => array_values($events->map(fn (PlanEvent $event): ?string => $event->name)->all()));
    }

    /**
     * List the categories an object can be assigned to.
     *
     * @return list<array{id: string, label: string, background_color: string, font_color: string}>
     */
    public function categories(): array
    {
        return array_values(array_map(
            fn (PlanEventCategory $category): array => $this->category($category),
            PlanEventCategory::orderBy('label')->get()->all(),
        ));
    }

    /**
     * List the users who can be assigned as an operator or an engineer of an event.
     *
     * @return list<array{id: string, name: string, surname: string}>
     */
    public function staff(): array
    {
        return array_values(array_map(
            fn (User $user): array => ['id' => $user->id, 'name' => $user->name, 'surname' => $user->surname],
            User::orderBy('surname')->orderBy('name')->get()->all(),
        ));
    }

    /**
     * @return array<string, mixed>
     */
    private function event(PlanEvent $event, bool $showStaff, bool $awaitsChangeAcknowledgement): array
    {
        return [
            'id' => $event->id,
            'name' => $event->name,
            'comment' => $event->googleSheetImport?->comment,
            'showOriginalText' => $event->show_original_text,
            'originalTextChanged' => $event->original_text_changed,
            'awaitsChangeAcknowledgement' => $awaitsChangeAcknowledgement,
            'isImported' => $event->google_sheet_import_id !== null,
            'hasChanges' => $event->googleSheetImport?->hasPendingChanges() ?? false,
            'changedFields' => array_keys($event->googleSheetImport->changed_fields ?? []),
            'changedName' => $event->googleSheetImport->changed_fields['name'] ?? null,
            'assignments' => collect(PlanEvent::ASSIGNMENT_COLUMNS)
                ->mapWithKeys(fn (string $column): array => [$column => $showStaff ? $event->{$column} : null])
                ->all(),
            'objects' => $this->objects($event),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function objects(PlanEvent $event): array
    {
        return array_values($event->objects
            ->map(fn (PlanEventObject $object): array => [
                'id' => $object->id,
                'text' => $object->text,
                'plan_event_category_id' => $object->plan_event_category_id,
                'category' => $this->category($object->category),
            ])
            ->all());
    }

    /**
     * @return array{id: string, label: string, background_color: string, font_color: string}
     */
    private function category(PlanEventCategory $category): array
    {
        return [
            'id' => $category->id,
            'label' => $category->label,
            'background_color' => $category->background_color,
            'font_color' => $category->font_color,
        ];
    }
}
