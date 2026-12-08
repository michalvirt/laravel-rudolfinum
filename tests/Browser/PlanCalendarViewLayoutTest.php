<?php

use App\Models\PermissionGroup;
use App\Models\PlanEvent;
use App\Models\PlanEventCategory;
use App\Models\PlanEventObject;
use App\Models\PlanMonthSetting;
use App\Models\User;

const PLAN_VIEW_LONG_TEXT = 'Slavnostní koncert k výročí založení České filharmonie s mimořádně dlouhým názvem, který se musí zalomit a nesmí rozšířit stránku';

const PLAN_VIEW_LONG_OBJECT = 'Dvořákova síň s dlouhým popisem objektu, který se musí zalomit na více řádků';

dataset('portrait viewports', [
    'phone 360x640' => [360, 640],
    'phone 390x844' => [390, 844],
    'tablet 768x1024' => [768, 1024],
]);

dataset('landscape viewports', [
    'phone 640x360' => [640, 360],
    'phone 844x390' => [844, 390],
    'tablet 1024x768' => [1024, 768],
    'tablet 1194x834' => [1194, 834],
]);

dataset('all viewports', fn () => array_merge(
    [
        'portrait phone 360x640' => [360, 640],
        'portrait phone 390x844' => [390, 844],
        'portrait tablet 768x1024' => [768, 1024],
    ],
    [
        'landscape phone 640x360' => [640, 360],
        'landscape phone 844x390' => [844, 390],
        'landscape tablet 1024x768' => [1024, 768],
        'landscape tablet 1194x834' => [1194, 834],
    ],
));

/**
 * Bounding boxes of the three parts of the day with the long event, the horizontal overflow of the page and of
 * the day rows, and the size of the touch targets.
 *
 * @return array<string, mixed>
 */
function planViewLayoutMetrics(mixed $page): array
{
    return $page->script(<<<'JS'
        (() => {
            const box = (element) => {
                const rect = element.getBoundingClientRect();

                return { left: rect.left, right: rect.right, top: rect.top, bottom: rect.bottom, width: rect.width, height: rect.height };
            };
            const row = [...document.querySelectorAll('[data-testid="plan-day-row"]')]
                .find((item) => item.textContent.includes('Slavnostní koncert'));
            const readyLabels = [...document.querySelectorAll('[data-testid="plan-day-row"] label')]
                .filter((label) => label.textContent.includes('Ready to work'));
            const staffNames = [...row.querySelectorAll('[data-part="staff"] p')]
                .filter((element) => element.offsetParent !== null && element.textContent.trim() !== '')
                .map((element) => ({ text: element.textContent.trim(), ...box(element) }));

            return {
                pageOverflow: document.documentElement.scrollWidth - window.innerWidth,
                rowOverflow: Math.max(...[...document.querySelectorAll('[data-testid="plan-day-row"]')].map((item) => item.scrollWidth - item.clientWidth)),
                date: box(row.querySelector('[data-part="date"]')),
                event: box(row.querySelector('[data-part="event"]')),
                staff: box(row.querySelector('[data-part="staff"]')),
                staffNames,
                readyLabelMinHeight: Math.min(...readyLabels.map((label) => label.getBoundingClientRect().height)),
                readyLabelCount: readyLabels.length,
                previous: box(document.querySelector('[aria-label="Previous month"]')),
                next: box(document.querySelector('[aria-label="Next month"]')),
                today: box([...document.querySelectorAll('a,button')].find((element) => element.textContent.trim() === 'Current month')),
                title: box(document.querySelector('h1')),
                innerWidth: window.innerWidth,
            };
        })()
    JS);
}

beforeEach(function () {
    $this->viewer = User::factory()
        ->english()
        ->for(PermissionGroup::factory()->viewers())
        ->create(['name' => 'Alžběta', 'surname' => 'Svobodová-Novotná']);
    $this->actingAs($this->viewer);

    PlanMonthSetting::factory()->staffShown()->create(['month' => '2026-11']);

    $operators = collect([['Jan', 'Novák'], ['Marie', 'Dvořáková'], ['Bohuslav', 'Kratochvílová-Weberová']])
        ->map(fn (array $person) => User::factory()->create(['name' => $person[0], 'surname' => $person[1]]));
    $engineers = collect([['Petr', 'Černý'], ['Zdeňka', 'Procházková']])
        ->map(fn (array $person) => User::factory()->create(['name' => $person[0], 'surname' => $person[1]]));

    $concert = PlanEventCategory::factory()->create(['label' => 'Koncert', 'background_color' => '#1565c0', 'font_color' => '#ffffff']);
    $rehearsal = PlanEventCategory::factory()->create(['label' => 'Zkouška orchestru', 'background_color' => '#2e7d32', 'font_color' => '#ffffff']);

    $longEvent = PlanEvent::factory()->create([
        'date' => '2026-11-10',
        'name' => PLAN_VIEW_LONG_TEXT,
        'operator_1' => $operators[0]->id,
        'operator_2' => $operators[1]->id,
        'operator_3' => $operators[2]->id,
        'engineer_1' => $engineers[0]->id,
        'engineer_2' => $engineers[1]->id,
    ]);
    PlanEventObject::factory()->for($longEvent, 'planEvent')->for($concert, 'category')->create(['text' => PLAN_VIEW_LONG_OBJECT]);
    PlanEventObject::factory()->for($longEvent, 'planEvent')->for($rehearsal, 'category')->create(['text' => 'Hrazda']);

    $secondEvent = PlanEvent::factory()->create(['date' => '2026-11-10', 'name' => '10:00 Zkouška', 'operator_1' => $operators[0]->id]);
    PlanEventObject::factory()->for($secondEvent, 'planEvent')->for($rehearsal, 'category')->create(['text' => 'Sukova síň']);
    PlanEvent::factory()->create(['date' => '2026-11-14', 'name' => '19:30 Recitál']);
});

test('it stacks the three parts of a day in portrait without horizontal overflow', function (int $width, int $height) {
    $page = visit(route('plan-calendar-view', ['month' => '2026-11']))->resize($width, $height);

    $metrics = planViewLayoutMetrics($page);

    expect($metrics['pageOverflow'])->toBeLessThanOrEqual(0)
        ->and($metrics['rowOverflow'])->toBeLessThanOrEqual(0)
        ->and($metrics['date']['bottom'])->toBeLessThanOrEqual($metrics['event']['top'] + 1)
        ->and($metrics['event']['bottom'])->toBeLessThanOrEqual($metrics['staff']['top'] + 1)
        ->and($metrics['event']['left'])->toEqualWithDelta($metrics['staff']['left'], 1)
        ->and($metrics['staff']['right'])->toBeLessThanOrEqual($metrics['innerWidth']);

    $page->assertSee(PLAN_VIEW_LONG_TEXT)
        ->assertSee(PLAN_VIEW_LONG_OBJECT)
        ->assertSee('Hrazda')
        ->assertSee('Sukova síň')
        ->assertSee('Kratochvílová-Weberová')
        ->assertSee('Zdeňka Procházková')
        ->assertNoJavaScriptErrors();
})->with('portrait viewports');

test('it puts the three parts of a day side by side in landscape without horizontal overflow', function (int $width, int $height) {
    $page = visit(route('plan-calendar-view', ['month' => '2026-11']))->resize($width, $height);

    $metrics = planViewLayoutMetrics($page);

    expect($metrics['pageOverflow'])->toBeLessThanOrEqual(0)
        ->and($metrics['rowOverflow'])->toBeLessThanOrEqual(0)
        ->and($metrics['date']['right'])->toBeLessThanOrEqual($metrics['event']['left'] + 1)
        ->and($metrics['event']['right'])->toBeLessThanOrEqual($metrics['staff']['left'] + 1)
        ->and($metrics['date']['top'])->toEqualWithDelta($metrics['event']['top'], 1)
        ->and($metrics['event']['top'])->toEqualWithDelta($metrics['staff']['top'], 1)
        ->and($metrics['date']['width'])->toBeLessThan($metrics['event']['width'] + 1)
        ->and($metrics['staff']['width'])->toBeLessThan(481)
        ->and($metrics['staff']['right'])->toBeLessThanOrEqual($metrics['innerWidth']);

    $page->assertSee(PLAN_VIEW_LONG_TEXT)
        ->assertSee(PLAN_VIEW_LONG_OBJECT)
        ->assertSee('Hrazda')
        ->assertSee('Sukova síň')
        ->assertSee('Kratochvílová-Weberová')
        ->assertSee('Zdeňka Procházková')
        ->assertNoJavaScriptErrors();
})->with('landscape viewports');

test('it shows every operator and engineer inside the screen', function (int $width, int $height) {
    $page = visit(route('plan-calendar-view', ['month' => '2026-11']))->resize($width, $height);

    $metrics = planViewLayoutMetrics($page);
    $names = collect($metrics['staffNames'])->pluck('text');

    expect($names->all())->toContain('Jan Novák', 'Marie Dvořáková', 'Bohuslav Kratochvílová-Weberová', 'Petr Černý', 'Zdeňka Procházková');

    foreach ($metrics['staffNames'] as $name) {
        expect($name['width'])->toBeGreaterThan(0)
            ->and($name['left'])->toBeGreaterThanOrEqual(0)
            ->and($name['right'])->toBeLessThanOrEqual($metrics['innerWidth']);
    }
})->with('all viewports');

test('it keeps the month navigation inside the screen with touch-sized controls', function (int $width, int $height) {
    $page = visit(route('plan-calendar-view', ['month' => '2026-11']))->resize($width, $height);

    $metrics = planViewLayoutMetrics($page);

    expect($metrics['previous']['width'])->toBeGreaterThanOrEqual(44)
        ->and($metrics['previous']['height'])->toBeGreaterThanOrEqual(44)
        ->and($metrics['next']['width'])->toBeGreaterThanOrEqual(44)
        ->and($metrics['next']['height'])->toBeGreaterThanOrEqual(44)
        ->and($metrics['today']['height'])->toBeGreaterThanOrEqual(44)
        ->and($metrics['previous']['left'])->toBeGreaterThanOrEqual(0)
        ->and($metrics['next']['right'])->toBeLessThanOrEqual($metrics['innerWidth'])
        ->and($metrics['today']['right'])->toBeLessThanOrEqual($metrics['innerWidth'])
        ->and($metrics['title']['left'])->toBeGreaterThanOrEqual(0)
        ->and($metrics['title']['right'])->toBeLessThanOrEqual($metrics['innerWidth']);

    $page->assertSee('November 2026')->assertNoJavaScriptErrors();
})->with('all viewports');

test('it gives the ready to work label a large tap area on every day', function (int $width, int $height) {
    $page = visit(route('plan-calendar-view', ['month' => '2026-11']))->resize($width, $height);

    $metrics = planViewLayoutMetrics($page);

    expect($metrics['readyLabelCount'])->toBe(30)
        ->and($metrics['readyLabelMinHeight'])->toBeGreaterThanOrEqual(48);
})->with('all viewports');

test('it keeps the plan calendar edit page free of horizontal overflow', function (int $width, int $height) {
    $this->actingAs(User::factory()->english()->for(PermissionGroup::factory()->administrators())->create());

    $page = visit(route('plan-calendar-edit', ['month' => '2026-11']))->resize($width, $height);

    $page->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertSee('Add event')
        ->assertNoJavaScriptErrors();
})->with('all viewports');
