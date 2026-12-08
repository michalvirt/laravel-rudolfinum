<?php

use App\Enums\EmailNotificationAction;
use App\Models\EmailNotificationLog;
use App\Models\PermissionGroup;
use App\Models\PlanEvent;
use App\Models\PlanEventObject;
use App\Models\PlanMonthSetting;
use App\Models\User;
use App\Services\EmailNotifier;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    $viewers = PermissionGroup::factory()->viewers()->create();

    $this->planner = User::factory()->for(PermissionGroup::factory()->planners())->create();
    $this->stays = User::factory()->for($viewers)->create();
    $this->leaves = User::factory()->for($viewers)->create();
    $this->joins = User::factory()->for($viewers)->create();

    $this->event = PlanEvent::factory()->create([
        'date' => '2026-11-10',
        'name' => '19:30 Koncert',
        'operator_1' => $this->stays->id,
        'operator_2' => $this->leaves->id,
    ]);
    PlanEventObject::factory()->for($this->event)->create(['text' => 'Varhany', 'position' => 0]);
});

/**
 * Save the assignments of the event as the planner, every position not given left empty.
 *
 * @param  array<string, string|null>  $assignments
 */
function saveAssignments(PlanEvent $event, array $assignments): TestResponse
{
    return test()->actingAs(test()->planner)->put(
        route('plan-events.assignments', $event),
        [...array_fill_keys(PlanEvent::ASSIGNMENT_COLUMNS, null), ...$assignments],
    );
}

test('it notifies the users who were assigned to and taken off an event of a published month', function () {
    PlanMonthSetting::factory()->staffShown()->create(['month' => '2026-11']);

    saveAssignments($this->event, ['operator_1' => $this->stays->id, 'engineer_1' => $this->joins->id])
        ->assertSessionHasNoErrors();

    $logs = EmailNotificationLog::where('action', EmailNotificationAction::PlanAssignmentChange)->get();

    expect($logs)->toHaveCount(2)
        ->and($logs->firstWhere('receiver_id', $this->joins->id))
        ->subject->toBe('You were assigned to the event on 2026-11-10')
        ->body->toBe("You were assigned to an event in the plan:\n\n2026-11-10 (Tuesday): 19:30 Koncert\n    Objects: Varhany")
        ->and($logs->firstWhere('receiver_id', $this->leaves->id))
        ->subject->toBe('You were removed from the event on 2026-11-10')
        ->body->toBe("You were removed from an event in the plan:\n\n2026-11-10 (Tuesday): 19:30 Koncert\n    Objects: Varhany");
});

test('it does not notify a user who only moved to another position of the event', function () {
    PlanMonthSetting::factory()->staffShown()->create(['month' => '2026-11']);

    saveAssignments($this->event, ['operator_1' => $this->leaves->id, 'engineer_1' => $this->stays->id])
        ->assertSessionHasNoErrors();

    expect(EmailNotificationLog::count())->toBe(0);
});

test('it does not notify anybody about the assignments of a month that is not published', function () {
    saveAssignments($this->event, ['operator_1' => $this->joins->id])
        ->assertSessionHasNoErrors();

    expect($this->event->refresh()->operator_1)->toBe($this->joins->id)
        ->and(EmailNotificationLog::count())->toBe(0);
});

test('it saves the assignments even when the notification cannot be created', function () {
    PlanMonthSetting::factory()->staffShown()->create(['month' => '2026-11']);
    $this->mock(EmailNotifier::class)
        ->shouldReceive('notifyPlanAssignmentChanged')
        ->once()
        ->andThrow(new RuntimeException('The mail server is down.'));

    saveAssignments($this->event, ['operator_1' => $this->joins->id])
        ->assertRedirect();

    expect($this->event->refresh()->operator_1)->toBe($this->joins->id);
});
