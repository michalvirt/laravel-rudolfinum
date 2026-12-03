<?php

use App\Models\GoogleSheetImport;
use App\Models\PermissionGroup;
use App\Models\PlanAvailability;
use App\Models\PlanEvent;
use App\Models\User;

test('it shows who is ready to work on each day of the month', function () {
    $planner = User::factory()->english()->for(PermissionGroup::factory()->planners())->create();
    $eva = User::factory()->create(['name' => 'Eva', 'surname' => 'Malá']);
    $jan = User::factory()->create(['name' => 'Jan', 'surname' => 'Novák']);
    $petr = User::factory()->create(['name' => 'Petr', 'surname' => 'Tichý']);
    $concert = GoogleSheetImport::factory()->create(['comment' => 'Generálka']);
    $rehearsal = GoogleSheetImport::factory()->create(['comment' => 'Sál A']);

    $this->actingAs($planner);

    $first = PlanEvent::factory()->create([
        'date' => '2026-11-10',
        'name' => '19:30 Koncert',
        'google_sheet_import_id' => $concert->id,
    ]);
    $second = PlanEvent::factory()->create([
        'date' => '2026-11-10',
        'name' => '10:00 Zkouška',
        'google_sheet_import_id' => $rehearsal->id,
    ]);
    PlanEvent::query()->whereKey($first->id)->update(['created_at' => '2026-11-01 08:00:00']);
    PlanEvent::query()->whereKey($second->id)->update(['created_at' => '2026-11-01 09:00:00']);

    PlanAvailability::factory()->for($jan)->create(['date' => '2026-11-10']);
    PlanAvailability::factory()->for($eva)->create(['date' => '2026-11-12']);

    $page = visit(route('plan-calendar-edit', ['month' => '2026-11']))->resize(1280, 800);

    $page->click('[data-testid="plan-readiness-open"]')
        ->assertVisible('[data-testid="plan-readiness-table"]');

    $table = $page->script(<<<JS
        (() => {
            const table = document.querySelector('[data-testid="plan-readiness-table"]');
            const text = (selector) => table.querySelector(selector)?.textContent ?? null;

            return {
                headers: [...table.querySelectorAll('thead th')].map((cell) => cell.textContent.trim()),
                weekday: text('[data-testid="readiness-day-2026-11-10"]')?.trim() ?? null,
                title: text('[data-testid="readiness-title-2026-11-10"]'),
                description: text('[data-testid="readiness-description-2026-11-10"]'),
                emptyTitle: text('[data-testid="readiness-title-2026-11-01"]')?.trim() ?? null,
                rows: table.querySelectorAll('tbody tr').length,
                janOnTenth: table.querySelector('[data-testid="readiness-2026-11-10-{$jan->id}"]') !== null,
                evaOnTenth: table.querySelector('[data-testid="readiness-2026-11-10-{$eva->id}"]') !== null,
                evaOnTwelfth: table.querySelector('[data-testid="readiness-2026-11-12-{$eva->id}"]') !== null,
                janOnTwelfth: table.querySelector('[data-testid="readiness-2026-11-12-{$jan->id}"]') !== null,
                petrMarked: table.querySelector('[data-testid*="{$petr->id}"]') !== null,
            };
        })()
    JS
    );

    expect($table['headers'])->toBe(['Date', 'Day', 'Event title', 'Eva Malá', 'Jan Novák'])
        ->and($table['description'])->toBeNull()
        ->and($table['weekday'])->toBe('Tuesday')
        ->and($table['title'])->toBe("19:30 Koncert\n10:00 Zkouška")
        ->and($table['emptyTitle'])->toBe('')
        ->and($table['rows'])->toBe(30)
        ->and($table['janOnTenth'])->toBeTrue()
        ->and($table['evaOnTenth'])->toBeFalse()
        ->and($table['evaOnTwelfth'])->toBeTrue()
        ->and($table['janOnTwelfth'])->toBeFalse()
        ->and($table['petrMarked'])->toBeFalse();

    $page->click('[role="dialog"] button:has-text("Close")')
        ->assertMissing('[data-testid="plan-readiness-table"]')
        ->assertNoJavaScriptErrors();
});

test('it keeps the close action in view when nobody is ready to work', function () {
    $planner = User::factory()->english()->for(PermissionGroup::factory()->planners())->create();

    $this->actingAs($planner);

    $page = visit(route('plan-calendar-edit', ['month' => '2026-11']))->resize(360, 640);

    $page->click('[data-testid="plan-readiness-open"]')
        ->assertSee('Nobody marked themselves ready to work this month.')
        ->assertVisible('[role="dialog"] button:has-text("Close")');

    $metrics = $page->script(<<<'JS'
        (() => {
            const dialog = document.querySelector('[role="dialog"]').getBoundingClientRect();
            const actions = document.querySelector('[role="dialog"] .MuiDialogActions-root').getBoundingClientRect();

            return {
                width: dialog.width,
                height: dialog.height,
                actionsBottom: actions.bottom,
                innerWidth: window.innerWidth,
                innerHeight: window.innerHeight,
            };
        })()
    JS
    );

    expect($metrics['width'])->toEqualWithDelta($metrics['innerWidth'], 1)
        ->and($metrics['height'])->toEqualWithDelta($metrics['innerHeight'], 1)
        ->and($metrics['actionsBottom'])->toBeLessThanOrEqual($metrics['innerHeight'] + 1);

    $page->assertNoJavaScriptErrors();
});
