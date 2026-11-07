<?php

namespace App\Enums;

enum PlanCalendarEventsFilter: string
{
    /**
     * The session key holding the choice of the user on the plan calendar view page.
     */
    public const string SESSION_KEY = 'plan_calendar_events_filter';

    case Mine = 'mine';
    case All = 'all';
}
