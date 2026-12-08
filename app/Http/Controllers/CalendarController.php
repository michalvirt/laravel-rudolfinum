<?php

namespace App\Http\Controllers;

use App\Http\Requests\ShowCalendarRequest;
use App\Services\PlanCalendarBuilder;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class CalendarController extends Controller
{
    /**
     * Show the calendar for the requested month (defaults to the current month).
     *
     * Every day lists the categories of the events the signed-in user is assigned to, each once, whether the user
     * is assigned to any event that day (`hasAssignedEvent`, also true when there are no categories) and whether
     * the user marked the day as ready to work (`isReadyToWork`). The events and availabilities of other users
     * are never loaded or sent.
     */
    public function __invoke(ShowCalendarRequest $request, PlanCalendarBuilder $builder): Response
    {
        $today = CarbonImmutable::today();
        $month = $request->filled('month')
            ? CarbonImmutable::createFromFormat('!Y-m', $request->string('month')->toString())
            : $today->startOfMonth();

        $gridStart = $month->startOfWeek();
        $gridEnd = $month->endOfMonth()->endOfWeek();

        $categories = $builder->categoriesOfEventsAssignedTo($request->user(), $gridStart, $gridEnd);
        $availableDates = array_flip($builder->availableDatesOf($request->user(), $gridStart, $gridEnd));

        $days = [];
        for ($day = $gridStart; $day <= $gridEnd; $day = $day->addDay()) {
            $days[] = [
                'date' => $day->toDateString(),
                'day' => $day->day,
                'isCurrentMonth' => $day->isSameMonth($month),
                'isToday' => $day->isSameDay($today),
                'categories' => $categories[$day->toDateString()] ?? [],
                'hasAssignedEvent' => array_key_exists($day->toDateString(), $categories),
                'isReadyToWork' => array_key_exists($day->toDateString(), $availableDates),
            ];
        }

        return Inertia::render('calendar', [
            'month' => $month->format('Y-m'),
            'monthLabel' => Str::ucfirst($month->translatedFormat('F Y')),
            'previousMonth' => $month->subMonthNoOverflow()->format('Y-m'),
            'nextMonth' => $month->addMonthNoOverflow()->format('Y-m'),
            'currentMonth' => $today->format('Y-m'),
            'weekdays' => collect(range(0, 6))
                ->map(fn (int $offset): string => Str::ucfirst($gridStart->addDays($offset)->minDayName))
                ->all(),
            'weeks' => array_chunk($days, 7),
        ]);
    }
}
