<?php

use App\Models\PermissionGroup;
use App\Models\PlanAvailability;
use App\Models\PlanEvent;
use App\Models\PlanEventCategory;
use App\Models\PlanEventObject;
use App\Models\PlanMonthSetting;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->actingAs(User::factory()->for(PermissionGroup::factory()->administrators())->create());
    foreach (['2026-08', '2026-09', '2026-10'] as $month) {
        PlanMonthSetting::factory()->staffShown()->create(['month' => $month]);
    }
});

test('it shows the current month by default', function () {
    $this->travelTo('2026-10-21');

    $this->get(route('calendar'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('calendar')
            ->where('month', '2026-10')
            ->where('previousMonth', '2026-09')
            ->where('nextMonth', '2026-11')
            ->where('currentMonth', '2026-10')
            ->has('weekdays', 7)
        );
});

test('it shows the requested month with full weeks starting on monday', function () {
    $this->get(route('calendar', ['month' => '2026-02']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('month', '2026-02')
            ->where('previousMonth', '2026-01')
            ->where('nextMonth', '2026-03')
            ->where('weekdays.0', 'Po')
            ->has('weeks', 5)
            ->where('weeks.0.0.date', '2026-01-26')
            ->where('weeks.0.6.date', '2026-02-01')
            ->where('weeks.4.6.date', '2026-03-01')
        );
});

test('it names the weekdays with two letters and the month with a capital letter in the language of the user', function (string $locale, array $weekdays, string $monthLabel) {
    auth()->user()->update(['locale' => $locale]);

    $this->get(route('calendar', ['month' => '2026-02']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('weekdays', $weekdays)
            ->where('monthLabel', $monthLabel)
        );
})->with([
    'Czech' => ['cs', ['Po', 'Út', 'St', 'Čt', 'Pá', 'So', 'Ne'], 'Únor 2026'],
    'English' => ['en', ['Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa', 'Su'], 'February 2026'],
]);

test('it navigates across year boundaries', function () {
    $this->get(route('calendar', ['month' => '2026-12']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('nextMonth', '2027-01')
            ->where('previousMonth', '2026-11')
        );
});

test('it marks today and days outside the month', function () {
    $this->travelTo('2026-10-21');

    $this->get(route('calendar'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('weeks.0.0.date', '2026-09-28')
            ->where('weeks.0.0.isCurrentMonth', false)
            ->where('weeks.3.2.date', '2026-10-21')
            ->where('weeks.3.2.isToday', true)
            ->where('weeks.3.2.isCurrentMonth', true)
        );
});

test('it rejects an invalid month', function () {
    $this->get(route('calendar', ['month' => 'invalid']))
        ->assertSessionHasErrors('month');
});

test('it lists only the categories of the events of the signed-in user, each once per day', function () {
    $user = User::factory()->for(PermissionGroup::factory()->viewers())->create();
    $colleague = User::factory()->create();
    $lights = PlanEventCategory::factory()->create(['label' => 'Lights', 'background_color' => '#112233', 'font_color' => '#ffffff']);
    $sound = PlanEventCategory::factory()->create(['label' => 'Sound']);
    $secret = PlanEventCategory::factory()->create(['label' => 'Secret']);

    $first = PlanEvent::factory()->create(['date' => '2026-10-21', 'engineer_2' => $user->id]);
    $second = PlanEvent::factory()->create(['date' => '2026-10-21', 'operator_1' => $user->id]);
    PlanEventObject::factory()->for($first, 'planEvent')->for($lights, 'category')->create();
    PlanEventObject::factory()->for($first, 'planEvent')->for($lights, 'category')->create();
    PlanEventObject::factory()->for($second, 'planEvent')->for($lights, 'category')->create();
    PlanEventObject::factory()->for($second, 'planEvent')->for($sound, 'category')->create();

    $others = PlanEvent::factory()->create(['date' => '2026-10-21', 'operator_1' => $colleague->id]);
    PlanEventObject::factory()->for($others, 'planEvent')->for($secret, 'category')->create();
    $unassigned = PlanEvent::factory()->create(['date' => '2026-10-22']);
    PlanEventObject::factory()->for($unassigned, 'planEvent')->for($secret, 'category')->create();

    $this->actingAs($user)
        ->get(route('calendar', ['month' => '2026-10']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('weeks.3.2.categories', 2)
            ->where('weeks.3.2.categories.0', [
                'id' => $lights->id,
                'label' => 'Lights',
                'background_color' => '#112233',
                'font_color' => '#ffffff',
            ])
            ->where('weeks.3.2.categories.1.id', $sound->id)
            ->has('weeks.3.3.categories', 0)
            ->where('weeks', fn ($weeks) => collect($weeks)->flatten(1)->pluck('categories')->flatten(1)->pluck('label')->all() === ['Lights', 'Sound'])
        );
});

test('it does not send events or objects to the page', function () {
    $user = User::factory()->for(PermissionGroup::factory()->viewers())->create();
    $event = PlanEvent::factory()->create(['date' => '2026-10-21', 'operator_1' => $user->id]);
    PlanEventObject::factory()->for($event, 'planEvent')->create();

    $this->actingAs($user)
        ->get(route('calendar', ['month' => '2026-10']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('weeks.3.2', fn (Assert $day) => $day
                ->has('categories', 1)
                ->missing('events')
                ->etc()
            )
        );
});

test('it lists the categories for every assignment field of the user', function (string $column) {
    $user = User::factory()->for(PermissionGroup::factory()->viewers())->create();
    $event = PlanEvent::factory()->create(['date' => '2026-10-21', $column => $user->id]);
    $object = PlanEventObject::factory()->for($event, 'planEvent')->create();

    $this->actingAs($user)
        ->get(route('calendar', ['month' => '2026-10']))
        ->assertInertia(fn (Assert $page) => $page->where('weeks.3.2.categories.0.id', $object->plan_event_category_id));
})->with(PlanEvent::ASSIGNMENT_COLUMNS);

test('it lists the categories of the days next to the month shown in the grid', function () {
    $user = User::factory()->for(PermissionGroup::factory()->viewers())->create();
    $event = PlanEvent::factory()->create(['date' => '2026-09-30', 'operator_2' => $user->id]);
    $object = PlanEventObject::factory()->for($event, 'planEvent')->create();
    $faraway = PlanEvent::factory()->create(['date' => '2026-08-31', 'operator_2' => $user->id]);
    PlanEventObject::factory()->for($faraway, 'planEvent')->create();

    $this->actingAs($user)
        ->get(route('calendar', ['month' => '2026-10']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('weeks.0.2.date', '2026-09-30')
            ->where('weeks.0.2.categories.0.id', $object->plan_event_category_id)
            ->where('weeks', fn ($weeks) => collect($weeks)->flatten(1)->pluck('categories')->flatten(1)->count() === 1)
        );
});

test('it tells whether the user is assigned to an event of a day, also when it has no categories', function () {
    $user = User::factory()->for(PermissionGroup::factory()->viewers())->create();
    $colleague = User::factory()->create();

    PlanEvent::factory()->create(['date' => '2026-10-20', 'operator_1' => $user->id]);
    $withCategory = PlanEvent::factory()->create(['date' => '2026-10-21', 'operator_1' => $user->id]);
    PlanEventObject::factory()->for($withCategory, 'planEvent')->create();
    PlanEvent::factory()->create(['date' => '2026-10-22', 'operator_1' => $colleague->id]);

    $this->actingAs($user)
        ->get(route('calendar', ['month' => '2026-10']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('weeks.3.1.date', '2026-10-20')
            ->where('weeks.3.1.hasAssignedEvent', true)
            ->has('weeks.3.1.categories', 0)
            ->where('weeks.3.2.hasAssignedEvent', true)
            ->has('weeks.3.2.categories', 1)
            ->where('weeks.3.3.hasAssignedEvent', false)
            ->where('weeks.3.4.hasAssignedEvent', false)
            ->where('weeks', fn ($weeks) => collect($weeks)->flatten(1)->where('hasAssignedEvent', true)->count() === 2)
        );
});

test('it does not tell the assigned events of a month whose staff is hidden', function () {
    $user = User::factory()->for(PermissionGroup::factory()->viewers())->create();
    PlanMonthSetting::where('month', '2026-09')->update(['staff_visible' => false]);
    $hidden = PlanEvent::factory()->create(['date' => '2026-09-30', 'operator_1' => $user->id]);
    PlanEventObject::factory()->for($hidden, 'planEvent')->create();
    PlanAvailability::factory()->for($user)->create(['date' => '2026-09-30']);
    $shown = PlanEvent::factory()->create(['date' => '2026-10-01', 'operator_1' => $user->id]);
    PlanEventObject::factory()->for($shown, 'planEvent')->create();
    PlanEvent::factory()->create(['date' => '2026-11-01', 'operator_1' => $user->id]);

    $this->actingAs($user)
        ->get(route('calendar', ['month' => '2026-10']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('weeks.0.2.date', '2026-09-30')
            ->has('weeks.0.2.categories', 0)
            ->where('weeks.0.2.hasAssignedEvent', false)
            ->where('weeks.0.2.isReadyToWork', true)
            ->has('weeks.0.3.categories', 1)
            ->where('weeks.0.3.hasAssignedEvent', true)
            ->where('weeks.4.6.date', '2026-11-01')
            ->where('weeks.4.6.hasAssignedEvent', false)
        );
});

test('it tells the days the signed-in user is ready to work, never the days of other users', function () {
    $user = User::factory()->for(PermissionGroup::factory()->viewers())->create();
    PlanAvailability::factory()->for($user)->create(['date' => '2026-10-21']);
    PlanAvailability::factory()->for($user)->create(['date' => '2026-09-30']);
    PlanAvailability::factory()->for($user)->create(['date' => '2026-08-31']);
    PlanAvailability::factory()->create(['date' => '2026-10-22']);

    $this->actingAs($user)
        ->get(route('calendar', ['month' => '2026-10']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('weeks.0.2.date', '2026-09-30')
            ->where('weeks.0.2.isReadyToWork', true)
            ->where('weeks.3.2.isReadyToWork', true)
            ->where('weeks.3.3.isReadyToWork', false)
            ->where('weeks', fn ($weeks) => collect($weeks)->flatten(1)->where('isReadyToWork', true)->count() === 2)
        );
});

test('it tells both the assigned event and the ready to work flag of the same day', function () {
    $user = User::factory()->for(PermissionGroup::factory()->viewers())->create();
    PlanEvent::factory()->create(['date' => '2026-10-21', 'operator_1' => $user->id]);
    PlanAvailability::factory()->for($user)->create(['date' => '2026-10-21']);

    $this->actingAs($user)
        ->get(route('calendar', ['month' => '2026-10']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('weeks.3.2.hasAssignedEvent', true)
            ->where('weeks.3.2.isReadyToWork', true)
        );
});
