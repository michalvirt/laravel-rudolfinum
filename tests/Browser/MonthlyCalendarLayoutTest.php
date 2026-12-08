<?php

use App\Models\PermissionGroup;
use App\Models\User;

dataset('calendar list viewports', [
    'phone portrait 360x640' => [360, 640],
    'phone portrait 430x932' => [430, 932],
    'phone landscape 640x360' => [640, 360],
    'phone landscape 932x430' => [932, 430],
    'tablet portrait 768x1024' => [768, 1024],
    'tablet portrait 834x1194' => [834, 1194],
]);

dataset('calendar grid viewports', [
    'tablet landscape 1024x768' => [1024, 768],
    'tablet landscape 1194x834' => [1194, 834],
    'desktop 1440x900' => [1440, 900],
]);

beforeEach(function () {
    $this->travelTo('2026-11-25 12:00:00');

    $this->actingAs(User::factory()->english()->for(PermissionGroup::factory()->administrators())->create());
});

test('it lists every day of the month on phones and portrait tablets', function (int $width, int $height) {
    $page = visit(route('calendar'))->resize($width, $height);

    $metrics = $page->script(<<<'JS'
        (() => {
            const items = [...document.querySelectorAll('[data-testid="calendar-list"] > li')];
            const today = document.querySelector('[data-testid="calendar-list"] [aria-current="date"]').getBoundingClientRect();

            return {
                count: items.length,
                first: items[0].textContent,
                todayTop: today.top,
                todayBottom: today.bottom,
                minRowHeight: Math.min(...items.map((item) => item.getBoundingClientRect().height)),
                innerHeight: window.innerHeight,
                pageOverflow: document.documentElement.scrollWidth - window.innerWidth,
            };
        })()
    JS);

    expect($metrics['count'])->toBe(30)
        ->and($metrics['first'])->toBe('1Su')
        ->and($metrics['minRowHeight'])->toBeGreaterThanOrEqual(48)
        ->and($metrics['todayTop'])->toBeGreaterThanOrEqual(0)
        ->and($metrics['todayBottom'])->toBeLessThanOrEqual($metrics['innerHeight'])
        ->and($metrics['pageOverflow'])->toBeLessThanOrEqual(0);

    $page->assertSee('November 2026')
        ->assertMissing('[data-testid="calendar-grid"]')
        ->assertNoJavaScriptErrors();
})->with('calendar list viewports');

test('it shows the seven column grid on landscape tablets and desktop', function (int $width, int $height) {
    $page = visit(route('calendar'))->resize($width, $height);

    $page->assertVisible('[data-testid="calendar-grid"]')
        ->assertMissing('[data-testid="calendar-list"]')
        ->assertScript('[...document.querySelectorAll(\'[data-testid="calendar-grid"] h6\')].map((weekday) => weekday.textContent).join(" ")', 'Mo Tu We Th Fr Sa Su')
        ->assertScript('getComputedStyle(document.querySelector(\'[data-testid="calendar-grid"] > div\')).gridTemplateColumns.split(" ").length === 7')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoJavaScriptErrors();
})->with('calendar grid viewports');

test('it keeps the month navigation inside the screen on the narrowest phone', function () {
    $page = visit(route('calendar'))->resize(360, 640);

    $page->assertScript('document.querySelector(\'[aria-label="Next month"]\').getBoundingClientRect().right <= window.innerWidth')
        ->assertScript('[...document.querySelectorAll("a")].find((link) => link.textContent.trim() === "Current month").getBoundingClientRect().right <= window.innerWidth')
        ->click('[aria-label="Next month"]')
        ->assertSee('December 2026')
        ->assertVisible('[data-testid="calendar-list"]')
        ->assertNoJavaScriptErrors();
});
