<?php

use App\Models\PermissionGroup;
use App\Models\PlanEvent;
use App\Models\PlanMonthSetting;
use App\Models\User;

dataset('events filter viewports', [
    'phone portrait 360x640' => [360, 640, 48],
    'phone landscape 844x390' => [844, 390, 44],
    'tablet landscape 1024x768' => [1024, 768, 44],
]);

beforeEach(function () {
    $viewer = User::factory()->english()->for(PermissionGroup::factory()->viewers())->create();
    $colleague = User::factory()->create();
    PlanMonthSetting::factory()->staffShown()->create(['month' => '2026-11']);

    PlanEvent::factory()->create(['date' => '2026-11-10', 'name' => '10:00 Moje zkouška', 'operator_1' => $viewer->id]);
    PlanEvent::factory()->create(['date' => '2026-11-14', 'name' => '19:30 Cizí recitál', 'engineer_1' => $colleague->id]);

    $this->actingAs($viewer);
});

test('it filters the events with the toggle and keeps the month', function (int $width, int $height, int $minHeight) {
    $page = visit(route('plan-calendar-view', ['month' => '2026-11']))->resize($width, $height);

    $page->assertVisible('[data-testid="plan-events-filter"]')
        ->assertSee('Moje zkouška')
        ->assertDontSee('Cizí recitál')
        ->assertScript('document.querySelector(\'[data-testid="plan-events-filter"] [aria-pressed="true"]\').textContent === "My events"')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth');

    $metrics = $page->script(<<<'JS'
        (() => {
            const rect = document.querySelector('[data-testid="plan-events-filter"]').getBoundingClientRect();
            const buttons = [...document.querySelectorAll('[data-testid="plan-events-filter"] button')];

            return {
                left: rect.left,
                right: rect.right,
                width: rect.width,
                buttonMinHeight: Math.min(...buttons.map((button) => button.getBoundingClientRect().height)),
                innerWidth: window.innerWidth,
            };
        })()
    JS);

    expect($metrics['left'])->toBeGreaterThanOrEqual(0)
        ->and($metrics['right'])->toBeLessThanOrEqual($metrics['innerWidth'])
        ->and($metrics['buttonMinHeight'])->toBeGreaterThanOrEqual($minHeight);

    if ($width < 600) {
        expect($metrics['width'])->toBeGreaterThan($width - 64);
    }

    $page->click('[data-testid="plan-events-filter"] button[value="all"]')
        ->assertSee('Cizí recitál')
        ->assertSee('Moje zkouška')
        ->assertScript('document.querySelector(\'[data-testid="plan-events-filter"] [aria-pressed="true"]\').textContent === "All events"')
        ->assertQueryStringHas('month', '2026-11')
        ->assertSee('November 2026')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('[data-testid="plan-events-filter"] button[value="mine"]')
        ->assertDontSee('Cizí recitál')
        ->assertSee('Moje zkouška')
        ->assertQueryStringHas('month', '2026-11')
        ->assertNoJavaScriptErrors();
})->with('events filter viewports');

test('it shows the info alert while the toggle still shows my events when the user has no events', function () {
    PlanEvent::query()->where('name', '10:00 Moje zkouška')->delete();

    $page = visit(route('plan-calendar-view', ['month' => '2026-11']))->resize(360, 640);

    $page->assertSee('You have no events in this month. Showing all events.')
        ->assertSee('Cizí recitál')
        ->assertScript('document.querySelector(\'[data-testid="plan-events-filter"] [aria-pressed="true"]\').textContent === "My events"')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoJavaScriptErrors();
});
