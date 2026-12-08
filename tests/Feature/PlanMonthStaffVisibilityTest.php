<?php

use App\Enums\EmailNotificationAction;
use App\Enums\EmailNotificationLanguage;
use App\Models\EmailNotificationActionSetting;
use App\Models\EmailNotificationLog;
use App\Models\GoogleSheetImport;
use App\Models\PermissionGroup;
use App\Models\PlanEvent;
use App\Models\PlanEventObject;
use App\Models\PlanMonthSetting;
use App\Models\User;
use App\Services\EmailNotifier;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->planner = User::factory()->for(PermissionGroup::factory()->planners())->create();
    $this->operator = User::factory()->create();
    PlanEvent::factory()->create(['date' => '2026-11-03', 'operator_1' => $this->operator->id]);
});

test('it redirects guests to the login form', function () {
    $this->put(route('plan-calendar-edit.staff-visibility'), ['month' => '2026-11', 'visible' => true])
        ->assertRedirect(route('login'));

    expect(PlanMonthSetting::count())->toBe(0);
});

test('it forbids users who cannot edit the plan calendar', function () {
    $this->actingAs(User::factory()->for(PermissionGroup::factory()->viewers())->create())
        ->put(route('plan-calendar-edit.staff-visibility'), ['month' => '2026-11', 'visible' => true])
        ->assertForbidden();

    expect(PlanMonthSetting::count())->toBe(0);
});

test('it hides the operators and engineers of every month in the view by default', function () {
    $this->actingAs($this->planner)
        ->get(route('plan-calendar-view', ['month' => '2026-11']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('staffVisible', false)
            ->where('days.2.events.0.assignments.operator_1', null)
        );
});

test('it keeps showing the operators and engineers on the edit page of a hidden month', function () {
    $this->actingAs($this->planner)
        ->get(route('plan-calendar-edit', ['month' => '2026-11']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('staffVisible', false)
            ->where('days.2.events.0.assignments.operator_1', $this->operator->id)
        );
});

test('it shows the operators and engineers of a month in the view only', function () {
    $this->actingAs($this->planner)
        ->put(route('plan-calendar-edit.staff-visibility'), ['month' => '2026-11', 'visible' => true])
        ->assertRedirect();

    expect(PlanMonthSetting::sole())
        ->month->toBe('2026-11')
        ->staff_visible->toBeTrue();

    $this->get(route('plan-calendar-view', ['month' => '2026-11']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('staffVisible', true)
            ->where('days.2.events.0.assignments.operator_1', $this->operator->id)
        );

    $this->get(route('plan-calendar-view', ['month' => '2026-12']))
        ->assertInertia(fn (Assert $page) => $page->where('staffVisible', false));
});

test('it refuses to hide the operators and engineers of a published month again', function () {
    PlanMonthSetting::factory()->staffShown()->create(['month' => '2026-11']);

    $this->actingAs($this->planner)
        ->put(route('plan-calendar-edit.staff-visibility'), ['month' => '2026-11', 'visible' => false])
        ->assertSessionHasErrors('visible');

    expect(PlanMonthSetting::sole()->staff_visible)->toBeTrue();
});

test('it lets a user who may unpublish a month hide the operators and engineers of a published month', function () {
    PlanMonthSetting::factory()->staffShown()->create(['month' => '2026-11']);

    $this->actingAs(User::factory()->for(PermissionGroup::factory()->administrators())->create())
        ->put(route('plan-calendar-edit.staff-visibility'), ['month' => '2026-11', 'visible' => false])
        ->assertSessionHasNoErrors();

    expect(PlanMonthSetting::sole()->staff_visible)->toBeFalse();

    $this->get(route('plan-calendar-view', ['month' => '2026-11']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('staffVisible', false)
            ->where('days.2.events.0.assignments.operator_1', null)
        );
});

test('it sends the events again when an unpublished month is published again', function () {
    $this->operator->permissionGroup()->associate(PermissionGroup::factory()->viewers()->create())->save();
    PlanMonthSetting::factory()->create(['month' => '2026-11']);

    $this->actingAs($this->planner)
        ->put(route('plan-calendar-edit.staff-visibility'), ['month' => '2026-11', 'visible' => true]);

    expect(EmailNotificationLog::where('action', EmailNotificationAction::PlanMonthPublished)->where('receiver_id', $this->operator->id)->count())->toBe(1);
});

test('it keeps a month that was never published hidden', function () {
    $this->actingAs($this->planner)
        ->put(route('plan-calendar-edit.staff-visibility'), ['month' => '2026-11', 'visible' => false])
        ->assertSessionHasNoErrors();

    expect(PlanMonthSetting::sole()->staff_visible)->toBeFalse()
        ->and(EmailNotificationLog::count())->toBe(0);
});

test('it sends every assigned user one email with all of their events of the published month', function () {
    $viewers = PermissionGroup::factory()->viewers()->create();
    $this->operator->permissionGroup()->associate($viewers)->save();
    $engineer = User::factory()->for($viewers)->create();
    $concert = PlanEvent::factory()->create(['date' => '2026-11-10', 'name' => '19:30 Koncert', 'engineer_1' => $this->operator->id, 'operator_1' => $engineer->id]);
    PlanEventObject::factory()->for($concert)->create(['text' => 'Varhany', 'position' => 1]);
    PlanEventObject::factory()->for($concert)->create(['text' => 'Klavír', 'position' => 0]);
    PlanEvent::factory()->create(['date' => '2026-11-20', 'name' => 'Skrytý název', 'show_original_text' => false, 'operator_2' => $this->operator->id]);
    PlanEvent::factory()->create(['date' => '2026-12-01', 'operator_1' => $this->operator->id]);
    PlanEvent::factory()->create(['date' => '2026-11-11', 'operator_1' => User::factory()->create()->id]);
    $firstEvent = PlanEvent::where('date', '2026-11-03')->sole();

    $this->actingAs($this->planner)
        ->put(route('plan-calendar-edit.staff-visibility'), ['month' => '2026-11', 'visible' => true])
        ->assertRedirect();

    $logs = EmailNotificationLog::where('action', EmailNotificationAction::PlanMonthPublished)->get();

    expect($logs->pluck('receiver_id')->sort()->values()->all())->toBe(collect([$this->operator->id, $engineer->id])->sort()->values()->all());

    $operatorLog = $logs->firstWhere('receiver_id', $this->operator->id);

    expect($operatorLog->subject)->toBe('The plan for November 2026 was published')
        ->and($operatorLog->body)->toBe("The plan for November 2026 was published. You are assigned to the following events:\n\n"
            ."2026-11-03 (Tuesday): {$firstEvent->name}\n"
            ."2026-11-10 (Tuesday): 19:30 Koncert\n"
            ."    Objects: Klavír, Varhany\n"
            .'2026-11-20 (Friday): (empty)')
        ->and($logs->firstWhere('receiver_id', $engineer->id)->body)->toContain('2026-11-10 (Tuesday): 19:30 Koncert')
        ->not->toContain('2026-11-03');
});

test('it names the published month with a capital letter in Czech', function () {
    EmailNotificationActionSetting::for(EmailNotificationAction::PlanMonthPublished)->update(['language' => EmailNotificationLanguage::Czech]);
    $this->operator->permissionGroup()->associate(PermissionGroup::factory()->viewers()->create())->save();

    $this->actingAs($this->planner)
        ->put(route('plan-calendar-edit.staff-visibility'), ['month' => '2026-11', 'visible' => true]);

    expect(EmailNotificationLog::where('action', EmailNotificationAction::PlanMonthPublished)->sole()->subject)
        ->toBe('Plán na Listopad 2026 byl zveřejněn');
});

test('it does not send the published month again when the month is saved as shown again', function () {
    $this->operator->permissionGroup()->associate(PermissionGroup::factory()->viewers()->create())->save();
    PlanMonthSetting::factory()->staffShown()->create(['month' => '2026-11']);

    $this->actingAs($this->planner)
        ->put(route('plan-calendar-edit.staff-visibility'), ['month' => '2026-11', 'visible' => true]);

    expect(EmailNotificationLog::count())->toBe(0);
});

test('it publishes the month even when the notification cannot be created', function () {
    $this->mock(EmailNotifier::class)
        ->shouldReceive('notifyPlanMonthPublished')
        ->once()
        ->andThrow(new RuntimeException('The mail server is down.'));

    $this->actingAs($this->planner)
        ->put(route('plan-calendar-edit.staff-visibility'), ['month' => '2026-11', 'visible' => true])
        ->assertRedirect();

    expect(PlanMonthSetting::sole()->staff_visible)->toBeTrue();
});

test('it forgets the changes accepted while the month was hidden once the month is shown', function () {
    $this->operator->permissionGroup()->associate(PermissionGroup::factory()->viewers()->create())->save();
    $changed = PlanEvent::factory()->create([
        'date' => '2026-11-10',
        'original_text_changed' => true,
        'operator_1' => $this->operator->id,
    ]);
    $import = GoogleSheetImport::factory()->changed(['name' => 'Nový název'])->create(['date' => '2026-11-11']);
    PlanEvent::factory()->create([
        'date' => '2026-11-11',
        'google_sheet_import_id' => $import->id,
        'operator_1' => $this->operator->id,
    ]);

    $this->actingAs($this->planner)
        ->put(route('plan-calendar-edit.staff-visibility'), ['month' => '2026-11', 'visible' => true]);

    expect($changed->changeAcknowledgedBy()->pluck('users.id')->all())->toBe([$this->operator->id])
        ->and(EmailNotificationLog::where('action', EmailNotificationAction::PlanEventChange)->count())->toBe(0);

    $this->actingAs(User::factory()->for(PermissionGroup::factory()->administrators())->create())
        ->post(route('plan-import.changes.accept', $import));

    $this->actingAs($this->operator)
        ->get(route('plan-calendar-view', ['month' => '2026-11']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('days.9.events.0.awaitsChangeAcknowledgement', false)
            ->where('days.10.events.0.awaitsChangeAcknowledgement', true)
        );
});

test('it keeps the unacknowledged changes when a shown month is saved as shown again', function () {
    PlanMonthSetting::factory()->staffShown()->create(['month' => '2026-11']);
    $changed = PlanEvent::factory()->create([
        'date' => '2026-11-10',
        'original_text_changed' => true,
        'operator_1' => $this->operator->id,
    ]);

    $this->actingAs($this->planner)
        ->put(route('plan-calendar-edit.staff-visibility'), ['month' => '2026-11', 'visible' => true]);

    expect($changed->changeAcknowledgedBy()->count())->toBe(0);
});

test('it validates the month and the flag', function (array $input, string $field) {
    $this->actingAs($this->planner)
        ->put(route('plan-calendar-edit.staff-visibility'), $input)
        ->assertSessionHasErrors($field);

    expect(PlanMonthSetting::count())->toBe(0);
})->with([
    'missing month' => [['visible' => true], 'month'],
    'malformed month' => [['month' => '11/2026', 'visible' => true], 'month'],
    'missing flag' => [['month' => '2026-11'], 'visible'],
    'invalid flag' => [['month' => '2026-11', 'visible' => 'maybe'], 'visible'],
]);
