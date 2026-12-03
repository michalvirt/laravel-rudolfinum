export type PlanCategory = {
    id: string;
    label: string;
    background_color: string;
    font_color: string;
};

export type PlanObject = {
    id: string;
    text: string;
    plan_event_category_id: string;
    category: PlanCategory;
};

export type PlanStaffMember = {
    id: string;
    name: string;
    surname: string;
};

export type PlanAssignmentField =
    | 'operator_1'
    | 'operator_2'
    | 'operator_3'
    | 'engineer_1'
    | 'engineer_2'
    | 'engineer_3';

export type PlanAssignments = Record<PlanAssignmentField, string | null>;

export type PlanEvent = {
    id: string;
    name: string | null;
    /** Comment imported from the sheet. A hand-added event has none. */
    comment: string | null;
    showOriginalText: boolean;
    originalTextChanged: boolean;
    awaitsChangeAcknowledgement: boolean;
    isImported: boolean;
    hasChanges: boolean;
    changedFields: string[];
    changedName: string | null;
    assignments: PlanAssignments;
    objects: PlanObject[];
};

export type PlanDay = {
    date: string;
    day: number;
    weekday: string;
    isWeekend: boolean;
    isToday: boolean;
    availableUserIds: string[];
    /** Names of the events of the day the signed-in user is assigned to. */
    myEventNames: Array<string | null>;
    events: PlanEvent[];
};

export type PlanMonth = {
    month: string;
    monthLabel: string;
    previousMonth: string;
    nextMonth: string;
    currentMonth: string;
    /** The server's current date (Y-m-d). */
    today: string;
    staffVisible: boolean;
    days: PlanDay[];
};

export type PlanEventsFilter = 'mine' | 'all';
