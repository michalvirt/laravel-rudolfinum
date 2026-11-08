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

test('a viewer creates and edits their own report without a notes field', function (int $width, int $height) {
    $viewer = User::factory()->english()->for(PermissionGroup::factory()->viewers())->create([
        'name' => 'Jana',
        'surname' => 'Nováková',
    ]);
    $this->actingAs($viewer);

    $page = visit(route('reports.index'))->resize($width, $height);

    $page->assertSee('Bug reports and feature requests')
        ->assertSee('Reports')
        ->assertSee('No reports yet.')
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
        ->click('[aria-label="Edit Export fails"]')
        ->assertMissing('[role="dialog"] [name="admin_notes"]')
        ->type('[role="dialog"] [name="title"]', 'Export fails sometimes')
        ->click('[role="dialog"] button[type="submit"]')
        ->waitForText('Report Export fails sometimes was updated.')
        ->assertSee('Export fails sometimes')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoJavaScriptErrors();

    $report = Report::whereBelongsTo($viewer)->firstOrFail();

    expect($report->title)->toBe('Export fails sometimes')
        ->and($report->kind)->toBe(ReportKind::Feature)
        ->and($report->description)->toBe('The PDF is empty.')
        ->and($report->status)->toBe(ReportStatus::Todo)
        ->and($report->admin_notes)->toBeNull();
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
        ->assertSee('Second report')
        ->click('[aria-label="Status and notes of First report"]')
        ->assertVisible('[role="dialog"] [name="admin_notes"]')
        ->assertVisible('[role="dialog"] [name="status"]')
        ->select('[role="dialog"] [name="status"]', 'done')
        ->type('[role="dialog"] [name="admin_notes"]', 'Checked')
        ->click('[role="dialog"] button[type="submit"]')
        ->waitForText('Status of report First report was saved.')
        ->assertSee('Checked')
        ->assertSee('Done')
        ->withKeyDown('Alt', function ($page) {
            $page->keys('[aria-label="Drag to change the order (or press Alt + arrow keys)"] >> nth=0', 'ArrowDown');
        })
        ->waitForText('Second report')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoJavaScriptErrors();

    expect($first->refresh()->status)->toBe(ReportStatus::Done)
        ->and($first->admin_notes)->toBe('Checked')
        ->and($first->title)->toBe('First report')
        ->and($first->position)->toBe(1)
        ->and($second->refresh()->position)->toBe(0);
})->with('reports viewports');

test('an administrator drags a report to a new priority', function () {
    $admin = User::factory()->english()->for(PermissionGroup::factory()->administrators())->create();
    $first = Report::factory()->for($admin)->create(['title' => 'First report', 'position' => 0]);
    $second = Report::factory()->for($admin)->create(['title' => 'Second report', 'position' => 1]);
    $this->actingAs($admin);

    $page = visit(route('reports.index'))->resize(1440, 900);

    $page->drag(
        '[aria-label="Drag to change the order (or press Alt + arrow keys)"] >> nth=0',
        '[aria-label="Drag to change the order (or press Alt + arrow keys)"] >> nth=1',
    )->assertNoJavaScriptErrors();

    expect($first->refresh()->position)->toBe(1)
        ->and($second->refresh()->position)->toBe(0);
});
