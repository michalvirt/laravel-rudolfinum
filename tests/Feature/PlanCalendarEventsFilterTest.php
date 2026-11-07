<?php

use App\Enums\PermissionGroupName;
use App\Enums\PlanCalendarEventsFilter;
use App\Models\PermissionGroup;
use App\Models\PlanEvent;
use App\Models\PlanMonthSetting;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

const EVENTS_FILTER_SESSION_KEY = 'plan_calendar_events_filter';

beforeEach(function () {
    $this->travelTo('2026-10-22 12:00:00');
    PlanMonthSetting::factory()->staffShown()->create(['month' => '2026-11']);
    $this->colleague = User::factory()->create();
});

test('it picks the default events filter by permission group', function (?string $group, PlanCalendarEventsFilter $expected) {
    $user = User::factory()
        ->for(PermissionGroup::factory()->state(['name' => $group ?? 'Stagehands']))
        ->create();

    expect($user->defaultPlanCalendarEventsFilter())->toBe($expected);
})->with([
    'administrators' => [PermissionGroupName::Administrators->value, PlanCalendarEventsFilter::All],
    'planners' => [PermissionGroupName::Planners->value, PlanCalendarEventsFilter::All],
    'viewers' => [PermissionGroupName::Viewers->value, PlanCalendarEventsFilter::Mine],
    'another group' => [null, PlanCalendarEventsFilter::Mine],
]);

test('it lists only the events of a user without a permission group by default', function () {
    $user = User::factory()->create(['permission_group_id' => null]);

    expect($user->defaultPlanCalendarEventsFilter())->toBe(PlanCalendarEventsFilter::Mine)
        ->and($user->planCalendarEventsFilter())->toBe(PlanCalendarEventsFilter::Mine);
});

test('it starts the plan calendar view with the default of the permission group', function (string $factoryState, string $expected) {
    $user = User::factory()->for(PermissionGroup::factory()->{$factoryState}())->create();
    $mine = PlanEvent::factory()->create(['date' => '2026-11-03', 'operator_1' => $user->id]);
    $other = PlanEvent::factory()->create(['date' => '2026-11-04', 'operator_1' => $this->colleague->id]);

    $this->actingAs($user)
        ->get(route('plan-calendar-view', ['month' => '2026-11']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('eventsFilter', $expected)
            ->where('eventsFilterFallback', false)
            ->where('days', fn ($days) => collect($days)->flatMap(fn ($day) => collect($day['events'])->pluck('id'))->sort()->values()->all()
                === collect($expected === 'mine' ? [$mine->id] : [$mine->id, $other->id])->sort()->values()->all())
        );
})->with([
    'viewers' => ['viewers', 'mine'],
    'planners' => ['planners', 'all'],
    'administrators' => ['administrators', 'all'],
]);

test('it lists only the events of the user where the user is an operator or an engineer', function () {
    $user = User::factory()->for(PermissionGroup::factory()->viewers())->create();
    $operator = PlanEvent::factory()->create(['date' => '2026-11-03', 'operator_3' => $user->id]);
    $engineer = PlanEvent::factory()->create(['date' => '2026-11-05', 'engineer_2' => $user->id]);
    PlanEvent::factory()->create(['date' => '2026-11-04', 'operator_1' => $this->colleague->id, 'engineer_1' => $this->colleague->id]);
    PlanEvent::factory()->create(['date' => '2026-11-06']);

    $this->actingAs($user)
        ->get(route('plan-calendar-view', ['month' => '2026-11']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('eventsFilter', 'mine')
            ->where('eventsFilterFallback', false)
            ->has('days.2.events', 1)
            ->where('days.2.events.0.id', $operator->id)
            ->has('days.3.events', 0)
            ->has('days.4.events', 1)
            ->where('days.4.events.0.id', $engineer->id)
            ->has('days.5.events', 0)
        );
});

test('it overrides the default with the choice kept in the session', function () {
    $planner = User::factory()->for(PermissionGroup::factory()->planners())->create();
    $viewer = User::factory()->for(PermissionGroup::factory()->viewers())->create();
    $plannerEvent = PlanEvent::factory()->create(['date' => '2026-11-03', 'operator_1' => $planner->id]);
    $viewerEvent = PlanEvent::factory()->create(['date' => '2026-11-04', 'operator_1' => $viewer->id]);

    $this->actingAs($planner)
        ->withSession([EVENTS_FILTER_SESSION_KEY => 'mine'])
        ->get(route('plan-calendar-view', ['month' => '2026-11']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('eventsFilter', 'mine')
            ->where('days', fn ($days) => collect($days)->flatMap(fn ($day) => collect($day['events'])->pluck('id'))->all() === [$plannerEvent->id])
        );

    $this->actingAs($viewer)
        ->withSession([EVENTS_FILTER_SESSION_KEY => 'all'])
        ->get(route('plan-calendar-view', ['month' => '2026-11']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('eventsFilter', 'all')
            ->where('days', fn ($days) => collect($days)->flatMap(fn ($day) => collect($day['events'])->pluck('id'))->all() === [$plannerEvent->id, $viewerEvent->id])
        );
});

test('it keeps the choice on reload and when the month changes', function () {
    $viewer = User::factory()->for(PermissionGroup::factory()->viewers())->create();
    PlanEvent::factory()->create(['date' => '2026-11-03', 'operator_1' => $viewer->id]);
    PlanEvent::factory()->create(['date' => '2026-12-03', 'operator_1' => $viewer->id]);
    PlanEvent::factory()->create(['date' => '2026-12-04', 'operator_1' => $this->colleague->id]);
    PlanMonthSetting::factory()->staffShown()->create(['month' => '2026-12']);

    $this->actingAs($viewer)
        ->put(route('plan-calendar-view.events-filter'), ['events_filter' => 'all'])
        ->assertRedirect();

    foreach (['2026-11', '2026-12', '2026-11', '2026-12'] as $month) {
        $this->get(route('plan-calendar-view', ['month' => $month]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('month', $month)
                ->where('eventsFilter', 'all')
                ->where('eventsFilterFallback', false)
                ->where('days', fn ($days) => count(collect($days)->flatMap(fn ($day) => $day['events'])) === ($month === '2026-11' ? 1 : 2))
            );
    }

    $this->put(route('plan-calendar-view.events-filter'), ['events_filter' => 'mine'])->assertRedirect();

    $this->get(route('plan-calendar-view', ['month' => '2026-12']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('eventsFilter', 'mine')
            ->where('days', fn ($days) => count(collect($days)->flatMap(fn ($day) => $day['events'])) === 1)
        );
});

test('it applies the default of the group again after logout and login', function () {
    $viewer = User::factory()->for(PermissionGroup::factory()->viewers())->create();

    $this->actingAs($viewer)
        ->put(route('plan-calendar-view.events-filter'), ['events_filter' => 'all'])
        ->assertSessionHas(EVENTS_FILTER_SESSION_KEY, 'all');

    $this->post(route('logout'))->assertRedirect(route('login'));
    $this->assertGuest();

    $this->post(route('login.store'), ['email' => $viewer->email, 'password' => 'password'])->assertRedirect();

    $this->assertAuthenticatedAs($viewer);
    $this->assertFalse(session()->has(EVENTS_FILTER_SESSION_KEY));
    $this->get(route('plan-calendar-view', ['month' => '2026-11']))
        ->assertInertia(fn (Assert $page) => $page->where('eventsFilter', 'mine'));
});

test('it ignores an invalid value in the session', function (mixed $stale) {
    $planner = User::factory()->for(PermissionGroup::factory()->planners())->create();
    $viewer = User::factory()->for(PermissionGroup::factory()->viewers())->create();

    $this->actingAs($planner)
        ->withSession([EVENTS_FILTER_SESSION_KEY => $stale])
        ->get(route('plan-calendar-view', ['month' => '2026-11']))
        ->assertInertia(fn (Assert $page) => $page->where('eventsFilter', 'all'));

    $this->actingAs($viewer)
        ->withSession([EVENTS_FILTER_SESSION_KEY => $stale])
        ->get(route('plan-calendar-view', ['month' => '2026-11']))
        ->assertInertia(fn (Assert $page) => $page->where('eventsFilter', 'mine'));
})->with([
    'unknown value' => ['everything'],
    'empty string' => [''],
    'array' => [['mine']],
    'number' => [1],
]);

test('it lists all events with a fallback flag when the user has no events in the month', function () {
    $viewer = User::factory()->for(PermissionGroup::factory()->viewers())->create();
    PlanEvent::factory()->create(['date' => '2026-10-20', 'operator_1' => $viewer->id]);
    $first = PlanEvent::factory()->create(['date' => '2026-11-03', 'operator_1' => $this->colleague->id]);
    $second = PlanEvent::factory()->create(['date' => '2026-11-10', 'engineer_1' => $this->colleague->id]);

    $this->actingAs($viewer)
        ->get(route('plan-calendar-view', ['month' => '2026-11']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('eventsFilter', 'mine')
            ->where('eventsFilterFallback', true)
            ->where('days.2.events.0.id', $first->id)
            ->where('days.9.events.0.id', $second->id)
        );

    expect(session(EVENTS_FILTER_SESSION_KEY))->toBeNull();

    $this->withSession([EVENTS_FILTER_SESSION_KEY => 'mine'])
        ->get(route('plan-calendar-view', ['month' => '2026-11']))
        ->assertInertia(fn (Assert $page) => $page->where('eventsFilter', 'mine')->where('eventsFilterFallback', true));

    expect(session(EVENTS_FILTER_SESSION_KEY))->toBe('mine');
});

test('it filters again in a month where the user has events', function () {
    $viewer = User::factory()->for(PermissionGroup::factory()->viewers())->create();
    PlanMonthSetting::factory()->staffShown()->create(['month' => '2026-12']);
    $own = PlanEvent::factory()->create(['date' => '2026-12-03', 'operator_1' => $viewer->id]);
    PlanEvent::factory()->create(['date' => '2026-12-04', 'operator_1' => $this->colleague->id]);
    PlanEvent::factory()->create(['date' => '2026-11-04', 'operator_1' => $this->colleague->id]);

    $this->actingAs($viewer)->get(route('plan-calendar-view', ['month' => '2026-11']))
        ->assertInertia(fn (Assert $page) => $page->where('eventsFilterFallback', true)->has('days.3.events', 1));

    $this->get(route('plan-calendar-view', ['month' => '2026-12']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('eventsFilterFallback', false)
            ->has('days.2.events', 1)
            ->where('days.2.events.0.id', $own->id)
            ->has('days.3.events', 0)
        );
});

test('it lists all events without revealing the staff when the staff of the month is hidden', function () {
    $viewer = User::factory()->for(PermissionGroup::factory()->viewers())->create();
    PlanMonthSetting::factory()->create(['month' => '2026-12', 'staff_visible' => false]);
    $own = PlanEvent::factory()->create(['date' => '2026-12-03', 'operator_1' => $viewer->id]);
    $other = PlanEvent::factory()->create(['date' => '2026-12-04', 'engineer_1' => $this->colleague->id]);

    foreach (['2026-12', '2027-01'] as $month) {
        $this->actingAs($viewer)
            ->get(route('plan-calendar-view', ['month' => $month]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('eventsFilter', 'mine')
                ->where('eventsFilterFallback', true)
                ->where('staffVisible', false)
                ->where('days', fn ($days) => collect($days)->flatMap(fn ($day) => $day['events'])
                    ->every(fn ($event) => collect($event['assignments'])->every(fn ($userId) => $userId === null)))
            );
    }

    $this->get(route('plan-calendar-view', ['month' => '2026-12']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('days.2.events.0.id', $own->id)
            ->where('days.3.events.0.id', $other->id)
        );
});

test('it saves the choice only in the session', function () {
    $viewer = User::factory()->for(PermissionGroup::factory()->viewers())->create();
    $before = User::query()->orderBy('id')->get()->map->getAttributes()->all();

    $this->actingAs($viewer)
        ->from(route('plan-calendar-view', ['month' => '2026-11']))
        ->put(route('plan-calendar-view.events-filter'), ['events_filter' => 'all'])
        ->assertRedirect(route('plan-calendar-view', ['month' => '2026-11']))
        ->assertSessionHas(EVENTS_FILTER_SESSION_KEY, 'all');

    expect(User::query()->orderBy('id')->get()->map->getAttributes()->all())->toBe($before)
        ->and(PlanMonthSetting::count())->toBe(1);
});

test('it validates the choice', function (array $payload) {
    $viewer = User::factory()->for(PermissionGroup::factory()->viewers())->create();

    $this->actingAs($viewer)
        ->put(route('plan-calendar-view.events-filter'), $payload)
        ->assertSessionHasErrors('events_filter');

    expect(session(EVENTS_FILTER_SESSION_KEY))->toBeNull();
})->with([
    'missing' => [[]],
    'unknown value' => [['events_filter' => 'everything']],
    'array' => [['events_filter' => ['all']]],
    'empty' => [['events_filter' => '']],
]);

test('it keeps the previous choice when the new one is invalid', function () {
    $viewer = User::factory()->for(PermissionGroup::factory()->viewers())->create();

    $this->actingAs($viewer)
        ->withSession([EVENTS_FILTER_SESSION_KEY => 'all'])
        ->put(route('plan-calendar-view.events-filter'), ['events_filter' => 'nope'])
        ->assertSessionHasErrors('events_filter');

    expect(session(EVENTS_FILTER_SESSION_KEY))->toBe('all');
});

test('it redirects guests to the login form', function () {
    $this->put(route('plan-calendar-view.events-filter'), ['events_filter' => 'all'])
        ->assertRedirect(route('login'));

    expect(session(EVENTS_FILTER_SESSION_KEY))->toBeNull();
});

test('it forbids users who cannot view the plan calendar', function () {
    $user = User::factory()->for(PermissionGroup::factory())->create();

    $this->actingAs($user)
        ->put(route('plan-calendar-view.events-filter'), ['events_filter' => 'all'])
        ->assertForbidden();

    expect(session(EVENTS_FILTER_SESSION_KEY))->toBeNull();
});

test('it keeps listing all events on the edit page whatever the choice', function (string $choice) {
    $planner = User::factory()->for(PermissionGroup::factory()->planners())->create();
    PlanEvent::factory()->create(['date' => '2026-11-03', 'operator_1' => $planner->id]);
    PlanEvent::factory()->create(['date' => '2026-11-04', 'operator_1' => $this->colleague->id]);
    PlanEvent::factory()->create(['date' => '2026-11-05']);

    $this->actingAs($planner)
        ->withSession([EVENTS_FILTER_SESSION_KEY => $choice])
        ->get(route('plan-calendar-edit', ['month' => '2026-11']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('days.2.events', 1)
            ->has('days.3.events', 1)
            ->has('days.4.events', 1)
            ->missing('eventsFilter')
            ->missing('eventsFilterFallback')
        );
})->with(['mine', 'all']);

test('it keeps the monthly calendar free of the filter', function (string $choice) {
    $viewer = User::factory()->for(PermissionGroup::factory()->viewers())->create();

    $this->actingAs($viewer)
        ->withSession([EVENTS_FILTER_SESSION_KEY => $choice])
        ->get(route('calendar', ['month' => '2026-11']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('calendar')
            ->missing('eventsFilter')
            ->missing('eventsFilterFallback')
        );
})->with(['mine', 'all']);
