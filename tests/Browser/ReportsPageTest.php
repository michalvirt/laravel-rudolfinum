<?php

use App\Enums\ReportKind;
use App\Enums\ReportStatus;
use App\Models\PermissionGroup;
use App\Models\Report;
use App\Models\User;

dataset('reports viewports', [
    'desktop' => [1440, 900],
    'phone' => [360, 640],
]);

/**
 * On a phone the row actions sit in a menu. On a wider screen they are icon buttons.
 */
function clickReportAction(mixed $page, int $width, string $title, string $label): void
{
    if ($width < 600) {
        $page->click('[data-testid="responsive-table-card"]:has-text("'.$title.'") button[aria-label="More actions"]');
        $page->click('[role="menu"] [aria-label="'.$label.'"]');

        return;
    }

    $page->click('[aria-label="'.$label.'"]');
}

/**
 * The success message sits over the card actions on a phone, so close it before the next click.
 */
function dismissFlash(mixed $page): void
{
    $page->script(<<<'JS'
        document.querySelectorAll('[role="alert"] [aria-label="Close"]').forEach((button) => button.click())
    JS);
}

test('a viewer creates and edits their own report without a notes field', function (int $width, int $height) {
    $viewer = User::factory()->english()->for(PermissionGroup::factory()->viewers())->create([
        'name' => 'Jana',
        'surname' => 'Nováková',
    ]);
    $other = Report::factory()->create(['title' => 'Someone else']);
    $this->actingAs($viewer);

    $page = visit(route('reports.index'))->resize($width, $height);

    $page->assertSee('Bug reports and feature requests')
        ->assertSee('Reports')
        ->assertSee('Someone else')
        ->assertDontSee('No reports yet.')
        ->assertMissing('[aria-label="Delete Someone else"]')
        ->assertScript('document.querySelector(\'[name="admin_notes"]\') === null')
        ->assertScript('document.querySelector(\'[aria-label="Drag to change the order (or press Alt + arrow keys)"]\') === null')
        ->click('Add report')
        ->assertVisible('[role="dialog"]')
        ->assertMissing('[role="dialog"] [name="admin_notes"]')
        ->assertMissing('[role="dialog"] [name="status"]')
        ->select('[role="dialog"] [name="kind"]', 'feature')
        ->type('[role="dialog"] [name="title"]', 'Export fails')
        ->type('[role="dialog"] [name="description"]', 'The PDF is empty.')
        ->click('[role="dialog"] button[type="submit"]')
        ->waitForText('Report Export fails was created.')
        ->assertMissing('[role="dialog"]')
        ->assertSee('Export fails')
        ->assertSee('Jana Nováková')
        ->assertSee('Feature')
        ->assertSee('To do')
        ->assertScript('document.querySelector(\'[name="admin_notes"]\') === null')
        ->assertSee('Someone else');

    dismissFlash($page);
    clickReportAction($page, $width, 'Export fails', 'Edit Export fails');

    $page->assertMissing('[role="dialog"] [name="admin_notes"]')
        ->type('[role="dialog"] [name="title"]', 'Export fails sometimes')
        ->click('[role="dialog"] button[type="submit"]')
        ->waitForText('Report Export fails sometimes was updated.')
        ->assertSee('Export fails sometimes')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoJavaScriptErrors();

    dismissFlash($page);

    $report = Report::whereBelongsTo($viewer)->firstOrFail();

    expect($report->title)->toBe('Export fails sometimes')
        ->and($report->kind)->toBe(ReportKind::Feature)
        ->and($report->description)->toBe('The PDF is empty.')
        ->and($report->status)->toBe(ReportStatus::Todo)
        ->and($report->admin_notes)->toBeNull();

    clickReportAction($page, $width, 'Export fails sometimes', 'Delete Export fails sometimes');

    $page->assertVisible('[role="dialog"]')
        ->assertSee('Delete the report Export fails sometimes? This cannot be undone.')
        ->click('[role="dialog"] button[type="submit"]')
        ->waitForText('Report Export fails sometimes was deleted.');

    dismissFlash($page);

    $page->assertDontSee('Export fails sometimes')
        ->assertSee('Someone else')
        ->assertNoJavaScriptErrors();

    $this->assertModelMissing($report);
    $this->assertModelExists($other);
})->with('reports viewports');

test('an administrator reorders reports and saves the status and notes', function (int $width, int $height) {
    $admin = User::factory()->english()->for(PermissionGroup::factory()->administrators())->create();
    $author = User::factory()->create(['name' => 'Petr', 'surname' => 'Svoboda']);
    $first = Report::factory()->for($author)->create([
        'title' => 'First report',
        'description' => 'First body',
        'kind' => ReportKind::Bug,
        'status' => ReportStatus::Todo,
        'position' => 0,
        'admin_notes' => 'Internal',
    ]);
    $second = Report::factory()->for($admin)->create([
        'title' => 'Second report',
        'description' => 'Second body',
        'kind' => ReportKind::Feature,
        'status' => ReportStatus::Waiting,
        'position' => 1,
        'admin_notes' => null,
    ]);
    $this->actingAs($admin);

    $page = visit(route('reports.index'))->resize($width, $height);

    $page->assertSee('Internal')
        ->assertSee('Petr Svoboda')
        ->assertSee('First report')
        ->assertSee('Second report');

    clickReportAction($page, $width, 'First report', 'Edit First report');

    $page->assertVisible('[role="dialog"] [name="title"]')
        ->assertVisible('[role="dialog"] [name="admin_notes"]')
        ->assertVisible('[role="dialog"] [name="status"]')
        ->select('[role="dialog"] [name="status"]', 'done')
        ->type('[role="dialog"] [name="admin_notes"]', 'Checked')
        ->click('[role="dialog"] button[type="submit"]')
        ->waitForText('Report First report was updated.')
        ->assertSee('Checked')
        ->assertSee('Done')
        ->withKeyDown('Alt', function ($page) {
            $page->keys('[aria-label="Drag to change the order (or press Alt + arrow keys)"] >> visible=true >> nth=0', 'ArrowDown');
        })
        ->waitForText('Second report')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoJavaScriptErrors();

    dismissFlash($page);

    expect($first->refresh()->status)->toBe(ReportStatus::Done)
        ->and($first->admin_notes)->toBe('Checked')
        ->and($first->title)->toBe('First report')
        ->and($first->position)->toBe(1)
        ->and($second->refresh()->position)->toBe(0);

    clickReportAction($page, $width, 'First report', 'Delete First report');

    $page->assertSee('Delete the report First report? This cannot be undone.')
        ->click('[role="dialog"] button[type="submit"]')
        ->waitForText('Report First report was deleted.');

    dismissFlash($page);

    $page->assertDontSee('First report')
        ->assertSee('Second report')
        ->assertNoJavaScriptErrors();

    $this->assertModelMissing($first);
    $this->assertModelExists($second);
})->with('reports viewports');

test('an administrator drags a report to a new priority', function () {
    $admin = User::factory()->english()->for(PermissionGroup::factory()->administrators())->create();
    $first = Report::factory()->for($admin)->create(['title' => 'First report', 'position' => 0]);
    $second = Report::factory()->for($admin)->create(['title' => 'Second report', 'position' => 1]);
    $this->actingAs($admin);

    $page = visit(route('reports.index'))->resize(1440, 900);

    $page->drag(
        '[aria-label="Drag to change the order (or press Alt + arrow keys)"] >> visible=true >> nth=0',
        '[aria-label="Drag to change the order (or press Alt + arrow keys)"] >> visible=true >> nth=1',
    )->assertNoJavaScriptErrors();

    expect($first->refresh()->position)->toBe(1)
        ->and($second->refresh()->position)->toBe(0);
});
