<?php

use App\Enums\EmailNotificationAction;
use App\Models\EmailNotificationLog;
use App\Models\PermissionGroup;
use App\Models\PlanAvailability;
use App\Models\PlanEvent;
use App\Models\PlanMonthSetting;
use App\Models\User;

const READY_EVENT_DAY = '2026-11-10';
const READY_EMPTY_DAY = '2026-11-12';
const READY_EVENT_NAME = '19:30 Slavnostní koncert';

dataset('ready to work viewports', [
    'phone portrait 360x640' => [360, 640],
    'phone landscape 844x390' => [844, 390],
    'tablet landscape 1024x768' => [1024, 768],
]);

/**
 * The label of the "Ready to work" checkbox of a day of the month (the first row is day 1).
 */
function readyToWorkLabel(int $dayOfMonth): string
{
    return '[data-testid="plan-day-row"]:nth-of-type('.$dayOfMonth.') label';
}

function readyToWorkInput(int $dayOfMonth): string
{
    return readyToWorkLabel($dayOfMonth).' input[type="checkbox"]';
}

/**
 * The size of the confirmation dialog and of its buttons, and the size of the window.
 *
 * @return array<string, mixed>
 */
function deselectDialogMetrics(mixed $page): array
{
    return $page->script(<<<'JS'
        (() => {
            const dialog = document.querySelector('[role="dialog"]');
            const rect = dialog.getBoundingClientRect();
            const buttons = [...dialog.querySelectorAll('.MuiDialogActions-root button')];
            const actions = dialog.querySelector('.MuiDialogActions-root').getBoundingClientRect();

            return {
                left: rect.left,
                top: rect.top,
                width: rect.width,
                height: rect.height,
                actionsBottom: actions.bottom,
                buttonCount: buttons.length,
                buttonMinHeight: Math.min(...buttons.map((button) => button.getBoundingClientRect().height)),
                innerWidth: window.innerWidth,
                innerHeight: window.innerHeight,
                pageOverflow: document.documentElement.scrollWidth - window.innerWidth,
            };
        })()
    JS);
}

beforeEach(function () {
    $this->travelTo('2026-11-07 12:00:00');

    $this->planners = PermissionGroup::factory()->planners()->create();
    $this->administrator = User::factory()->for(PermissionGroup::factory()->administrators())->create();
    $this->planner = User::factory()->for($this->planners)->create();
    $this->operator = User::factory()
        ->english()
        ->for(PermissionGroup::factory()->viewers())
        ->create(['name' => 'Alžběta', 'surname' => 'Nováková']);

    PlanMonthSetting::factory()->staffShown()->create(['month' => '2026-11']);
    $this->event = PlanEvent::factory()->create(['date' => READY_EVENT_DAY, 'name' => READY_EVENT_NAME, 'operator_1' => $this->operator->id]);
    PlanAvailability::factory()->for($this->operator)->create(['date' => READY_EVENT_DAY]);
    PlanAvailability::factory()->for($this->operator)->create(['date' => READY_EMPTY_DAY]);

    $this->actingAs($this->operator);
});

test('it asks for a confirmation before a day is cleared and keeps everything when it is cancelled', function (int $width, int $height) {
    $page = visit(route('plan-calendar-view', ['month' => '2026-11']))->resize($width, $height);

    $page->assertChecked(readyToWorkInput(10))
        ->click(readyToWorkLabel(10))
        ->assertVisible('[role="dialog"]')
        ->assertSee('Remove availability on Tuesday 10.11.2026?')
        ->assertSee(READY_EVENT_NAME)
        ->assertSee('You will be removed from it and the planners and administrators will be notified.')
        ->assertChecked(readyToWorkInput(10));

    $metrics = deselectDialogMetrics($page);

    expect($metrics['buttonCount'])->toBe(2)
        ->and($metrics['buttonMinHeight'])->toBeGreaterThanOrEqual(48)
        ->and($metrics['actionsBottom'])->toBeLessThanOrEqual($metrics['innerHeight'] + 1)
        ->and($metrics['pageOverflow'])->toBeLessThanOrEqual(0);

    if ($width < 600) {
        expect($metrics['width'])->toEqualWithDelta($metrics['innerWidth'], 1)
            ->and($metrics['height'])->toEqualWithDelta($metrics['innerHeight'], 1)
            ->and($metrics['left'])->toEqualWithDelta(0, 1)
            ->and($metrics['top'])->toEqualWithDelta(0, 1);
    } else {
        expect($metrics['width'])->toBeLessThan($metrics['innerWidth'] - 16);
    }

    expect(PlanAvailability::count())->toBe(2)
        ->and($this->event->refresh()->operator_1)->toBe($this->operator->id);

    $page->click('Cancel')
        ->assertMissing('[role="dialog"]')
        ->assertChecked(readyToWorkInput(10))
        ->assertNoJavaScriptErrors();

    expect(PlanAvailability::count())->toBe(2)
        ->and($this->event->refresh()->operator_1)->toBe($this->operator->id)
        ->and(EmailNotificationLog::count())->toBe(0);
})->with('ready to work viewports');

test('it clears the day, removes the user from its events and notifies after the confirmation', function (int $width, int $height) {
    $page = visit(route('plan-calendar-view', ['month' => '2026-11']))->resize($width, $height);

    $page->click(readyToWorkLabel(10))
        ->assertVisible('[role="dialog"]')
        ->click('Confirm')
        ->waitForText('You were removed from the day and the planners were notified.')
        ->assertMissing('[role="dialog"]')
        ->assertNotChecked(readyToWorkInput(10))
        ->assertChecked(readyToWorkInput(12))
        ->assertNoJavaScriptErrors();

    expect(PlanAvailability::where('user_id', $this->operator->id)->pluck('date')->map->toDateString()->all())->toBe([READY_EMPTY_DAY])
        ->and($this->event->refresh()->operator_1)->toBeNull()
        ->and(EmailNotificationLog::where('action', EmailNotificationAction::PlanAvailabilityRemoved)->pluck('receiver_id')->all())
        ->toEqualCanonicalizing([$this->administrator->id, $this->planner->id]);
})->with('ready to work viewports');

test('it only asks to confirm a day without events and sends no notification', function (int $width, int $height) {
    $page = visit(route('plan-calendar-view', ['month' => '2026-11']))->resize($width, $height);

    $page->click(readyToWorkLabel(12))
        ->assertVisible('[role="dialog"]')
        ->assertSee('Remove availability on Thursday 12.11.2026?')
        ->assertSee('You will no longer be marked as ready to work on Thursday 12.11.2026.')
        ->assertDontSee('notified')
        ->assertDontSee('removed from')
        ->click('Confirm')
        ->assertMissing('[role="dialog"]')
        ->assertNotChecked(readyToWorkInput(12))
        ->assertDontSee('planners were notified')
        ->assertNoJavaScriptErrors();

    expect(PlanAvailability::where('user_id', $this->operator->id)->pluck('date')->map->toDateString()->all())->toBe([READY_EVENT_DAY])
        ->and($this->event->refresh()->operator_1)->toBe($this->operator->id)
        ->and(EmailNotificationLog::count())->toBe(0);
})->with('ready to work viewports');

test('it selects a day without a dialog', function (int $width, int $height) {
    $page = visit(route('plan-calendar-view', ['month' => '2026-11']))->resize($width, $height);

    $page->assertNotChecked(readyToWorkInput(20))
        ->click(readyToWorkLabel(20))
        ->assertMissing('[role="dialog"]')
        ->assertChecked(readyToWorkInput(20))
        ->assertNoJavaScriptErrors();

    expect(PlanAvailability::where('user_id', $this->operator->id)->count())->toBe(3);
})->with('ready to work viewports');

test('it disables the days before today and keeps today and later days enabled', function (int $width, int $height) {
    $page = visit(route('plan-calendar-view', ['month' => '2026-11']))->resize($width, $height);

    $page->assertScript('[...document.querySelectorAll(\'[data-testid="plan-day-row"] label input[type="checkbox"]\')].map((input) => input.disabled).join() === ['.implode(',', array_fill(0, 6, 'true')).', ...Array(24).fill(false)].join()')
        ->assertDisabled(readyToWorkInput(6))
        ->assertEnabled(readyToWorkInput(7))
        ->assertEnabled(readyToWorkInput(8))
        ->assertNoJavaScriptErrors();

    $page->script('document.querySelector(\'[data-testid="plan-day-row"]:nth-of-type(3) label\').click()');
    $page->assertMissing('[role="dialog"]')
        ->assertNotChecked(readyToWorkInput(3));

    expect(PlanAvailability::count())->toBe(2);
})->with('ready to work viewports');

test('it keeps past months read-only and the next month editable', function () {
    $page = visit(route('plan-calendar-view', ['month' => '2026-10']))->resize(360, 640);

    $page->assertScript('[...document.querySelectorAll(\'[data-testid="plan-day-row"] label input[type="checkbox"]\')].every((input) => input.disabled)');

    $page = visit(route('plan-calendar-view', ['month' => '2026-12']))->resize(360, 640);

    $page->assertScript('[...document.querySelectorAll(\'[data-testid="plan-day-row"] label input[type="checkbox"]\')].every((input) => !input.disabled)');
});

test('it shows disabled days differently from enabled days in light and dark mode', function (bool $dark) {
    $page = visit(route('plan-calendar-view', ['month' => '2026-11']));

    if ($dark) {
        $page = $page->inDarkMode();
    }

    $page->resize(390, 844);

    $styles = $page->script(<<<'JS'
        (() => {
            const styleOf = (day) => {
                const label = document.querySelector(`[data-testid="plan-day-row"]:nth-of-type(${day}) label`);

                return {
                    text: getComputedStyle(label.querySelector('.MuiFormControlLabel-label')).color,
                    box: getComputedStyle(label.querySelector('.MuiCheckbox-root')).color,
                };
            };

            return { disabled: styleOf(3), enabled: styleOf(8), scheme: getComputedStyle(document.documentElement).colorScheme };
        })()
    JS);

    expect($styles['disabled']['text'])->not->toBe($styles['enabled']['text'])
        ->and($styles['disabled']['box'])->not->toBe($styles['enabled']['box']);
})->with([
    'light mode' => [false],
    'dark mode' => [true],
]);
