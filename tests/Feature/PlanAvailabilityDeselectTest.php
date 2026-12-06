<?php

use App\Enums\EmailNotificationAction;
use App\Enums\EmailNotificationLanguage;
use App\Enums\Permission;
use App\Mail\EmailNotificationMail;
use App\Models\EmailNotificationActionSetting;
use App\Models\EmailNotificationLog;
use App\Models\PermissionGroup;
use App\Models\PlanAvailability;
use App\Models\PlanEvent;
use App\Models\PlanMonthSetting;
use App\Models\User;
use App\Services\EmailNotifier;
use App\Services\PlanAvailabilityService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

const DESELECTED_DAY = '2026-11-03';

beforeEach(function () {
    $this->travelTo('2026-10-22 12:00:00');

    $this->planners = PermissionGroup::factory()->planners()->create();
    $this->viewers = PermissionGroup::factory()->viewers()->create();

    $this->administrator = User::factory()->for(PermissionGroup::factory()->administrators())->create();
    $this->planner = User::factory()->for($this->planners)->create();
    $this->operator = User::factory()->for($this->viewers)->create(['name' => 'Alžběta', 'surname' => 'Nováková']);
    $this->colleague = User::factory()->for($this->viewers)->create();

    PlanAvailability::factory()->for($this->operator)->create(['date' => DESELECTED_DAY]);
});

function deselectDay(User $user, string $date = DESELECTED_DAY): TestResponse
{
    return test()->actingAs($user)->put(route('plan-calendar-view.availability'), ['date' => $date, 'available' => false]);
}

function planAvailabilityLogs(): Collection
{
    return EmailNotificationLog::where('action', EmailNotificationAction::PlanAvailabilityRemoved)->get();
}

test('it deletes the availability and clears the user from the events of that date only', function () {
    $first = PlanEvent::factory()->create(['date' => DESELECTED_DAY, 'name' => '19:30 Koncert', 'operator_1' => $this->operator->id, 'operator_2' => $this->colleague->id, 'engineer_2' => $this->operator->id]);
    $second = PlanEvent::factory()->create(['date' => DESELECTED_DAY, 'name' => '10:00 Zkouška', 'engineer_1' => $this->operator->id, 'operator_3' => $this->operator->id]);
    $otherUsersOnly = PlanEvent::factory()->create(['date' => DESELECTED_DAY, 'name' => 'Cizí akce', 'operator_1' => $this->colleague->id]);
    $otherDate = PlanEvent::factory()->create(['date' => '2026-11-04', 'name' => 'Jiný den', 'operator_1' => $this->operator->id]);
    PlanAvailability::factory()->for($this->operator)->create(['date' => '2026-11-04']);
    PlanAvailability::factory()->for($this->colleague)->create(['date' => DESELECTED_DAY]);

    deselectDay($this->operator)->assertRedirect();

    expect(PlanAvailability::where('user_id', $this->operator->id)->pluck('date')->map->toDateString()->all())->toBe(['2026-11-04'])
        ->and(PlanAvailability::where('user_id', $this->colleague->id)->count())->toBe(1);

    $first->refresh();
    $second->refresh();

    expect($first->operator_1)->toBeNull()
        ->and($first->engineer_2)->toBeNull()
        ->and($first->operator_2)->toBe($this->colleague->id)
        ->and($second->engineer_1)->toBeNull()
        ->and($second->operator_3)->toBeNull()
        ->and($otherUsersOnly->refresh()->operator_1)->toBe($this->colleague->id)
        ->and($otherDate->refresh()->operator_1)->toBe($this->operator->id);
});

test('it notifies every planner and administrator, the user who cleared the day included', function () {
    $secondPlanner = User::factory()->for($this->planners)->create();
    PlanAvailability::factory()->for($this->planner)->create(['date' => DESELECTED_DAY]);
    PlanEvent::factory()->create(['date' => DESELECTED_DAY, 'name' => '19:30 Koncert', 'engineer_1' => $this->planner->id]);

    deselectDay($this->planner)->assertRedirect();

    $logs = planAvailabilityLogs();

    expect($logs->pluck('receiver_id')->all())->toEqualCanonicalizing([$this->administrator->id, $this->planner->id, $secondPlanner->id])
        ->and($logs->pluck('receiver_id')->all())->not->toContain($this->operator->id, $this->colleague->id);
});

test('it writes the name of the operator, the date and every event name into the notification', function () {
    PlanEvent::factory()->create(['date' => DESELECTED_DAY, 'name' => '19:30 Koncert', 'operator_1' => $this->operator->id]);
    PlanEvent::factory()->create(['date' => DESELECTED_DAY, 'name' => '10:00 Zkouška', 'engineer_3' => $this->operator->id]);

    deselectDay($this->operator)->assertRedirect()->assertSessionHas('inertia.flash_data.success', 'Byli jste z toho dne odebráni a plánovači dostali upozornění.');

    $log = planAvailabilityLogs()->firstWhere('receiver_id', $this->administrator->id);

    expect(planAvailabilityLogs())->toHaveCount(2)
        ->and($log->language)->toBe(EmailNotificationLanguage::English)
        ->and($log->subject)->toBe('Alžběta Nováková removed the availability on 2026-11-03')
        ->and($log->body)->toContain('Alžběta Nováková', '2026-11-03')
        ->and($log->body)->toContain("19:30 Koncert\n10:00 Zkouška");
});

test('it names an event without a name in the notification', function () {
    PlanEvent::factory()->create(['date' => DESELECTED_DAY, 'name' => null, 'operator_1' => $this->operator->id]);

    deselectDay($this->operator);

    expect(planAvailabilityLogs()->first()->body)->toContain('(empty)');
});

test('it clears the day without a notification when the user has no event on it', function () {
    PlanEvent::factory()->create(['date' => DESELECTED_DAY, 'operator_1' => $this->colleague->id]);
    PlanEvent::factory()->create(['date' => '2026-11-04', 'operator_1' => $this->operator->id]);

    deselectDay($this->operator)->assertRedirect()->assertSessionMissing('inertia.flash_data.success');

    expect(PlanAvailability::count())->toBe(0)
        ->and(EmailNotificationLog::count())->toBe(0)
        ->and(PlanEvent::where('operator_1', $this->operator->id)->count())->toBe(1);
});

test('it neither changes nor sends anything when a day is selected', function () {
    $event = PlanEvent::factory()->create(['date' => '2026-11-04', 'operator_1' => $this->operator->id]);
    $this->operator->planAvailabilities()->delete();

    $this->actingAs($this->operator)
        ->put(route('plan-calendar-view.availability'), ['date' => '2026-11-04', 'available' => true])
        ->assertRedirect();

    expect(PlanAvailability::sole()->date->toDateString())->toBe('2026-11-04')
        ->and($event->refresh()->operator_1)->toBe($this->operator->id)
        ->and(EmailNotificationLog::count())->toBe(0);
});

test('it neither changes nor sends anything when the day is cleared again', function () {
    $event = PlanEvent::factory()->create(['date' => DESELECTED_DAY, 'operator_1' => $this->operator->id]);

    app(PlanAvailabilityService::class)->deselect($this->operator, DESELECTED_DAY);

    expect(planAvailabilityLogs())->toHaveCount(2);

    $event->update(['engineer_1' => $this->operator->id]);

    deselectDay($this->operator)->assertRedirect()->assertSessionMissing('inertia.flash_data.success');

    expect(planAvailabilityLogs())->toHaveCount(2)
        ->and($event->refresh()->engineer_1)->toBe($this->operator->id);
});

test('it notifies only the users with the receiver permission', function () {
    PlanEvent::factory()->create(['date' => DESELECTED_DAY, 'operator_1' => $this->operator->id]);
    $withoutPermission = User::factory()->for(PermissionGroup::factory()->create(['permissions' => [Permission::ViewPlanCalendar]]))->create();
    $withUserPermission = User::factory()
        ->for($this->viewers)
        ->create(['permissions' => [Permission::ReceivePlanAvailabilityRemovedNotification]]);

    deselectDay($this->operator);

    expect(planAvailabilityLogs()->pluck('receiver_id')->all())
        ->toEqualCanonicalizing([$this->administrator->id, $this->planner->id, $withUserPermission->id])
        ->and(planAvailabilityLogs()->pluck('receiver_id')->all())->not->toContain($withoutPermission->id);
});

test('it uses the receiver permission set in the settings of the action', function () {
    EmailNotificationActionSetting::factory()->create([
        'action' => EmailNotificationAction::PlanAvailabilityRemoved,
        'label' => EmailNotificationAction::PlanAvailabilityRemoved->defaultLabel(),
        'receiver_permission' => Permission::ViewCalendar,
    ]);
    PlanEvent::factory()->create(['date' => DESELECTED_DAY, 'operator_1' => $this->operator->id]);

    deselectDay($this->operator);

    expect(planAvailabilityLogs()->pluck('receiver_id')->all())->toContain($this->colleague->id, $this->operator->id);
});

test('it creates no notification when the action is disabled but still removes the user', function () {
    EmailNotificationActionSetting::for(EmailNotificationAction::PlanAvailabilityRemoved)->update(['is_enabled' => false]);
    $event = PlanEvent::factory()->create(['date' => DESELECTED_DAY, 'operator_1' => $this->operator->id]);

    deselectDay($this->operator)->assertRedirect();

    expect(EmailNotificationLog::count())->toBe(0)
        ->and(PlanAvailability::count())->toBe(0)
        ->and($event->refresh()->operator_1)->toBeNull();
});

test('it writes the notification in the language of the settings', function () {
    EmailNotificationActionSetting::for(EmailNotificationAction::PlanAvailabilityRemoved)->update(['language' => EmailNotificationLanguage::Czech]);
    PlanEvent::factory()->create(['date' => DESELECTED_DAY, 'name' => 'Koncert', 'operator_1' => $this->operator->id]);
    PlanEvent::factory()->create(['date' => DESELECTED_DAY, 'name' => null, 'engineer_1' => $this->operator->id]);

    deselectDay($this->operator);

    $log = planAvailabilityLogs()->first();

    expect($log->language)->toBe(EmailNotificationLanguage::Czech)
        ->and($log->subject)->toBe('Alžběta Nováková zrušil(a) dostupnost dne 2026-11-03')
        ->and($log->body)->toContain('Alžběta Nováková už dne 2026-11-03 není připraven(a) pracovat', "Koncert\n(prázdné)");
});

test('it sends the emails right away in immediate mode', function () {
    Mail::fake();
    EmailNotificationActionSetting::for(EmailNotificationAction::PlanAvailabilityRemoved)->update(['send_mode' => 'immediate']);
    PlanEvent::factory()->create(['date' => DESELECTED_DAY, 'operator_1' => $this->operator->id]);

    deselectDay($this->operator);

    Mail::assertSent(EmailNotificationMail::class, 2);
    Mail::assertSent(EmailNotificationMail::class, fn (EmailNotificationMail $mail): bool => $mail->hasTo($this->administrator->email));
    expect(planAvailabilityLogs()->where('is_sent', true))->toHaveCount(2);
});

test('it keeps the emails waiting in batch mode', function () {
    Mail::fake();
    PlanEvent::factory()->create(['date' => DESELECTED_DAY, 'operator_1' => $this->operator->id]);

    deselectDay($this->operator);

    Mail::assertNothingSent();
    expect(planAvailabilityLogs())->toHaveCount(2)
        ->and(planAvailabilityLogs()->where('is_sent', false)->whereNull('last_attempt_at'))->toHaveCount(2);
});

test('it rolls back the deletion and the removal when clearing the events fails', function () {
    $first = PlanEvent::factory()->create(['date' => DESELECTED_DAY, 'operator_1' => $this->operator->id]);
    $second = PlanEvent::factory()->create(['date' => DESELECTED_DAY, 'engineer_1' => $this->operator->id]);
    PlanEvent::updating(function (PlanEvent $event) use ($second): void {
        if ($event->is($second)) {
            throw new RuntimeException('The event could not be saved.');
        }
    });

    expect(fn () => app(PlanAvailabilityService::class)->deselect($this->operator, DESELECTED_DAY))
        ->toThrow(RuntimeException::class, 'The event could not be saved.');

    expect(PlanAvailability::where('user_id', $this->operator->id)->count())->toBe(1)
        ->and($first->refresh()->operator_1)->toBe($this->operator->id)
        ->and($second->refresh()->engineer_1)->toBe($this->operator->id)
        ->and(EmailNotificationLog::count())->toBe(0);
});

test('it sends nothing when an outer transaction around the deselection is rolled back', function () {
    $event = PlanEvent::factory()->create(['date' => DESELECTED_DAY, 'operator_1' => $this->operator->id]);

    expect(fn () => DB::transaction(function (): void {
        app(PlanAvailabilityService::class)->deselect($this->operator, DESELECTED_DAY);

        throw new RuntimeException('Rolled back later.');
    }))->toThrow(RuntimeException::class);

    expect(EmailNotificationLog::count())->toBe(0)
        ->and(PlanAvailability::count())->toBe(1)
        ->and($event->refresh()->operator_1)->toBe($this->operator->id);
});

test('it does not fail the deselection when the notification cannot be created', function () {
    $event = PlanEvent::factory()->create(['date' => DESELECTED_DAY, 'operator_1' => $this->operator->id]);
    $this->mock(EmailNotifier::class)
        ->shouldReceive('notifyPlanAvailabilityRemoved')
        ->once()
        ->andThrow(new RuntimeException('The mail server is down.'));

    deselectDay($this->operator)->assertRedirect();

    expect(PlanAvailability::count())->toBe(0)
        ->and($event->refresh()->operator_1)->toBeNull();
});

test('it returns the names of the events the user was removed from', function () {
    PlanEvent::factory()->create(['date' => DESELECTED_DAY, 'name' => 'První', 'operator_1' => $this->operator->id]);
    PlanEvent::factory()->create(['date' => DESELECTED_DAY, 'name' => 'Druhá', 'engineer_2' => $this->operator->id]);

    expect(app(PlanAvailabilityService::class)->deselect($this->operator, DESELECTED_DAY))->toBe(['První', 'Druhá'])
        ->and(app(PlanAvailabilityService::class)->deselect($this->operator, DESELECTED_DAY))->toBe([]);
});

test('it does not list the events of the day the user is assigned to while the staff of the month is hidden', function () {
    PlanMonthSetting::factory()->create(['month' => '2026-11', 'staff_visible' => false]);
    PlanEvent::factory()->create(['date' => DESELECTED_DAY, 'name' => 'Moje akce', 'operator_1' => $this->operator->id]);

    $this->actingAs($this->operator)
        ->get(route('plan-calendar-view', ['month' => '2026-11']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('days.2.myEventNames', [])
            ->where('days.2.events.0.assignments.operator_1', null)
        );
});

test('it lists the events of the day the user is assigned to while the staff of the month is shown', function () {
    PlanMonthSetting::factory()->staffShown()->create(['month' => '2026-11']);
    PlanEvent::factory()->create(['date' => DESELECTED_DAY, 'name' => 'Moje akce', 'operator_1' => $this->operator->id]);
    PlanEvent::factory()->create(['date' => DESELECTED_DAY, 'name' => 'Moje druhá akce', 'engineer_3' => $this->operator->id]);
    PlanEvent::factory()->create(['date' => DESELECTED_DAY, 'name' => 'Cizí akce', 'operator_1' => $this->colleague->id]);
    PlanEvent::factory()->create(['date' => '2026-11-04', 'name' => 'Nikoho', 'operator_1' => null]);

    $this->actingAs($this->operator)
        ->get(route('plan-calendar-view', ['month' => '2026-11']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('today', '2026-10-22')
            ->where('days.2.myEventNames', ['Moje akce', 'Moje druhá akce'])
            ->where('days.3.myEventNames', [])
        );

    $this->actingAs($this->colleague)
        ->get(route('plan-calendar-view', ['month' => '2026-11']))
        ->assertInertia(fn (Assert $page) => $page->where('days.2.myEventNames', ['Cizí akce']));
});

test('it keeps the events filter fallback while listing the events of the user', function () {
    PlanMonthSetting::factory()->staffShown()->create(['month' => '2026-11']);
    PlanEvent::factory()->create(['date' => DESELECTED_DAY, 'name' => 'Moje akce', 'operator_1' => $this->operator->id]);
    PlanEvent::factory()->create(['date' => '2026-11-05', 'name' => 'Cizí akce', 'operator_1' => $this->colleague->id]);

    $this->actingAs($this->operator)
        ->get(route('plan-calendar-view', ['month' => '2026-11']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('eventsFilter', 'mine')
            ->where('eventsFilterFallback', false)
            ->has('days.2.events', 1)
            ->has('days.4.events', 0)
            ->where('days.2.myEventNames', ['Moje akce'])
            ->where('days.4.myEventNames', [])
        );

    $this->actingAs($this->colleague)
        ->get(route('plan-calendar-view', ['month' => '2026-12']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('eventsFilterFallback', true)
            ->where('days.0.myEventNames', [])
        );
});
