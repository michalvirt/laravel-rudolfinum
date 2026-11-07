<?php

use App\Models\PermissionGroup;
use App\Models\PlanEvent;
use App\Models\PlanEventCategory;
use App\Models\PlanEventObject;
use App\Models\PlanMonthSetting;
use App\Models\User;

dataset('edit action viewports', [
    'phone portrait 360x640' => [360, 640],
    'phone landscape 844x390' => [844, 390],
    'tablet portrait 768x1024' => [768, 1024],
]);

/**
 * The day row of a day of November 2026 (the first row is day 1).
 */
function editDayRow(int $dayOfMonth): string
{
    return '[data-testid="plan-day-row"]:nth-of-type('.$dayOfMonth.')';
}

beforeEach(function () {
    $this->administrator = User::factory()->english()->for(PermissionGroup::factory()->administrators())->create();
    $this->actingAs($this->administrator);

    PlanMonthSetting::factory()->staffShown()->create(['month' => '2026-11']);

    $this->category = PlanEventCategory::factory()->create(['label' => 'Koncert']);
    $this->event = PlanEvent::factory()->create(['date' => '2026-11-10', 'name' => '19:30 Slavnostní koncert']);
});

test('it keeps the compact action bar under the app bar while the page scrolls', function (int $width, int $height) {
    $page = visit(route('plan-calendar-edit', ['month' => '2026-11']))->resize($width, $height);

    $metrics = $page->script(<<<'JS'
        (() => {
            window.scrollTo(0, 1200);

            const bar = document.querySelector('[data-testid="sticky-action-bar"]').getBoundingClientRect();
            const header = document.querySelector('header').getBoundingClientRect();

            return {
                scrollY: window.scrollY,
                barTop: bar.top,
                barBottom: bar.bottom,
                barHeight: bar.height,
                headerBottom: header.bottom,
                innerHeight: window.innerHeight,
                pageOverflow: document.documentElement.scrollWidth - window.innerWidth,
            };
        })()
    JS);

    expect($metrics['scrollY'])->toBeGreaterThan(0)
        ->and($metrics['barTop'])->toEqualWithDelta($metrics['headerBottom'], 1.5)
        ->and($metrics['barHeight'])->toBeLessThan(80)
        ->and($metrics['barBottom'])->toBeLessThan($metrics['innerHeight'] / 2 + 80)
        ->and($metrics['pageOverflow'])->toBeLessThanOrEqual(0);

    $page->assertVisible('[data-testid="sticky-action-bar"] [aria-label="Next month"]')
        ->assertNoJavaScriptErrors();
})->with('edit action viewports');

test('it adds an event with one tap', function (int $width, int $height) {
    $page = visit(route('plan-calendar-edit', ['month' => '2026-11']))->resize($width, $height);

    $page->click(editDayRow(12).' button')
        ->waitForText('Event added by hand')
        ->assertNoJavaScriptErrors();

    expect(PlanEvent::whereDate('date', '2026-11-12')->count())->toBe(1);
})->with('edit action viewports');

test('it adds an object in a full-screen dialog on a phone with the actions in view', function () {
    $page = visit(route('plan-calendar-edit', ['month' => '2026-11']))->resize(360, 640);

    $page->click(editDayRow(10).' button:has-text("Add object")')
        ->assertVisible('[role="dialog"]')
        ->assertSee('Add object');

    $metrics = $page->script(<<<'JS'
        (() => {
            const dialog = document.querySelector('[role="dialog"]').getBoundingClientRect();
            const actions = document.querySelector('[role="dialog"] .MuiDialogActions-root').getBoundingClientRect();

            return { width: dialog.width, height: dialog.height, actionsBottom: actions.bottom, innerWidth: window.innerWidth, innerHeight: window.innerHeight };
        })()
    JS);

    expect($metrics['width'])->toEqualWithDelta($metrics['innerWidth'], 1)
        ->and($metrics['height'])->toEqualWithDelta($metrics['innerHeight'], 1)
        ->and($metrics['actionsBottom'])->toBeLessThanOrEqual($metrics['innerHeight'] + 1);

    $page->type('[role="dialog"] [name="text"]', 'Dvořákova síň')
        ->click('[role="dialog"] button[type="submit"]')
        ->waitForText('Dvořákova síň')
        ->assertMissing('[role="dialog"]')
        ->assertNoJavaScriptErrors();

    expect(PlanEventObject::where('plan_event_id', $this->event->id)->pluck('text')->all())->toBe(['Dvořákova síň']);
});

test('it closes the object dialog without saving when it is cancelled', function () {
    $page = visit(route('plan-calendar-edit', ['month' => '2026-11']))->resize(360, 640);

    $page->click(editDayRow(10).' button:has-text("Add object")')
        ->type('[role="dialog"] [name="text"]', 'Nesmí se uložit')
        ->click('[role="dialog"] button:has-text("Cancel")')
        ->assertMissing('[role="dialog"]')
        ->assertDontSee('Nesmí se uložit');

    expect(PlanEventObject::count())->toBe(0);
});

test('it stacks the staff selects at full width with touch-sized controls on a phone', function () {
    $operators = User::factory()->count(2)->create();
    $this->event->update(['operator_1' => $operators[0]->id]);

    $page = visit(route('plan-calendar-edit', ['month' => '2026-11']))->on()->iPhone14Pro();

    $metrics = $page->script(<<<'JS'
        (() => {
            const row = document.querySelectorAll('[data-testid="plan-day-row"]')[9];
            const selects = [...row.querySelectorAll('[data-part="staff"] select')]
                .filter((select) => select.offsetParent !== null)
                .map((select) => select.closest('.MuiInputBase-root').getBoundingClientRect());
            const staff = row.querySelector('[data-part="staff"]').getBoundingClientRect();

            return {
                count: selects.length,
                lefts: selects.map((rect) => rect.left),
                tops: selects.map((rect) => rect.top),
                minWidth: Math.min(...selects.map((rect) => rect.width)),
                minHeight: Math.min(...selects.map((rect) => rect.height)),
                staffWidth: staff.width,
                innerWidth: window.innerWidth,
                pageOverflow: document.documentElement.scrollWidth - window.innerWidth,
            };
        })()
    JS);

    expect($metrics['count'])->toBe(6)
        ->and($metrics['minWidth'])->toBeGreaterThan($metrics['staffWidth'] - 16)
        ->and($metrics['minHeight'])->toBeGreaterThanOrEqual(44)
        ->and($metrics['pageOverflow'])->toBeLessThanOrEqual(0)
        ->and(collect($metrics['lefts'])->unique()->count())->toBe(1)
        ->and($metrics['tops'])->toBe(collect($metrics['tops'])->sort()->values()->all());
});

test('it assigns an operator with the native select', function () {
    $operator = User::factory()->create(['name' => 'Jan', 'surname' => 'Novák']);

    $page = visit(route('plan-calendar-edit', ['month' => '2026-11']))->resize(360, 640);

    $page->select(editDayRow(10).' [data-part="staff"] select >> nth=0', $operator->id)
        ->wait(1)
        ->assertNoJavaScriptErrors();

    expect($this->event->refresh()->operator_1)->toBe($operator->id);
});
