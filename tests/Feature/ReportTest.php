<?php

use App\Enums\Permission;
use App\Enums\ReportKind;
use App\Enums\ReportStatus;
use App\Models\PermissionGroup;
use App\Models\Report;
use App\Models\User;
use Closure;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function reportPayload(array $overrides = []): array
{
    return [
        'kind' => ReportKind::Bug->value,
        'title' => 'Tlačítko nic nedělá',
        'description' => 'Po kliknutí se nic nestane.',
        ...$overrides,
    ];
}

test('it redirects guests to the login form', function () {
    $report = Report::factory()->create();

    $this->get(route('reports.index'))->assertRedirect(route('login'));
    $this->post(route('reports.store'), reportPayload())->assertRedirect(route('login'));
    $this->put(route('reports.update', $report), reportPayload())->assertRedirect(route('login'));
    $this->delete(route('reports.destroy', $report))->assertRedirect(route('login'));
    $this->put(route('reports.order'), ['reports' => [$report->id]])->assertRedirect(route('login'));

    expect(Report::count())->toBe(1)
        ->and($report->refresh()->admin_notes)->toBeNull();
});

test('it lets every signed-in user open the page and store a report', function (string $group) {
    $user = match ($group) {
        'none' => User::factory()->create(['permission_group_id' => null]),
        'empty' => User::factory()->for(PermissionGroup::factory()->create(['permissions' => []]))->create(),
        default => User::factory()->for(PermissionGroup::factory()->{$group}())->create(),
    };

    $this->actingAs($user)
        ->get(route('reports.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('reports')
            ->where('canManageReports', $group === 'administrators')
            ->has('reports', 0)
        );

    $this->post(route('reports.store'), reportPayload())
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $report = Report::whereBelongsTo($user)->firstOrFail();

    expect($report->kind)->toBe(ReportKind::Bug)
        ->and($report->title)->toBe('Tlačítko nic nedělá')
        ->and($report->description)->toBe('Po kliknutí se nic nestane.')
        ->and($report->status)->toBe(ReportStatus::Todo)
        ->and($report->position)->toBe(0)
        ->and($report->admin_notes)->toBeNull();
})->with([
    'viewer' => ['viewers'],
    'planner' => ['planners'],
    'administrator' => ['administrators'],
    'no permission group' => ['none'],
    'empty permission group' => ['empty'],
]);

test('it lets the author update the kind, title and description of their report', function (string $group) {
    $user = User::factory()->for(PermissionGroup::factory()->{$group}())->create();
    $report = Report::factory()->for($user)->create([
        'kind' => ReportKind::Bug,
        'title' => 'Old title',
        'description' => 'Old description',
        'status' => ReportStatus::InProgress,
        'position' => 3,
        'admin_notes' => 'Secret',
    ]);

    $this->actingAs($user)
        ->put(route('reports.update', $report), reportPayload([
            'kind' => ReportKind::Feature->value,
            'title' => 'New title',
            'description' => 'New description',
            'status' => ReportStatus::Done->value,
            'position' => 0,
            'admin_notes' => 'Hacked',
        ]))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $report->refresh();

    expect($report->kind)->toBe(ReportKind::Feature)
        ->and($report->title)->toBe('New title')
        ->and($report->description)->toBe('New description')
        ->and($report->status)->toBe(ReportStatus::InProgress)
        ->and($report->position)->toBe(3)
        ->and($report->admin_notes)->toBe('Secret');
})->with([
    'viewer' => ['viewers'],
    'planner' => ['planners'],
]);

test('it lets an administrator set the status and notes while editing their own report', function () {
    $admin = User::factory()->for(PermissionGroup::factory()->administrators())->create();
    $report = Report::factory()->for($admin)->create([
        'kind' => ReportKind::Bug,
        'title' => 'Old title',
        'description' => 'Old description',
        'status' => ReportStatus::Todo,
        'position' => 3,
        'admin_notes' => null,
    ]);

    $this->actingAs($admin)
        ->put(route('reports.update', $report), reportPayload([
            'title' => 'New title',
            'description' => 'New description',
            'status' => ReportStatus::Waiting->value,
            'position' => 0,
            'admin_notes' => 'Look at this',
        ]))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $report->refresh();

    expect($report->title)->toBe('New title')
        ->and($report->description)->toBe('New description')
        ->and($report->status)->toBe(ReportStatus::Waiting)
        ->and($report->position)->toBe(3)
        ->and($report->admin_notes)->toBe('Look at this');
});

test('it forbids updating a report of another user', function (string $group) {
    $user = User::factory()->for(PermissionGroup::factory()->{$group}())->create();
    $report = Report::factory()->create([
        'kind' => ReportKind::Bug,
        'title' => 'Theirs',
        'description' => 'Original',
        'status' => ReportStatus::Waiting,
        'position' => 1,
        'admin_notes' => 'Secret',
    ]);

    $this->actingAs($user)
        ->put(route('reports.update', $report), reportPayload(['title' => 'Taken over']))
        ->assertForbidden();

    $report->refresh();

    expect($report->title)->toBe('Theirs')
        ->and($report->description)->toBe('Original')
        ->and($report->kind)->toBe(ReportKind::Bug)
        ->and($report->status)->toBe(ReportStatus::Waiting)
        ->and($report->position)->toBe(1)
        ->and($report->admin_notes)->toBe('Secret');
})->with([
    'viewer' => ['viewers'],
    'planner' => ['planners'],
]);

test('it forbids reordering and changing a report of another user without the manage reports permission', function (string $group) {
    $user = User::factory()->for(PermissionGroup::factory()->{$group}())->create();
    $report = Report::factory()->create([
        'status' => ReportStatus::Todo,
        'position' => 2,
        'admin_notes' => 'Secret',
    ]);

    $this->actingAs($user);

    $this->put(route('reports.order'), ['reports' => [$report->id]])->assertForbidden();
    $this->put(route('reports.update', $report), reportPayload([
        'status' => ReportStatus::Done->value,
        'admin_notes' => 'Changed',
    ]))->assertForbidden();

    $report->refresh();

    expect($report->status)->toBe(ReportStatus::Todo)
        ->and($report->position)->toBe(2)
        ->and($report->admin_notes)->toBe('Secret');
})->with([
    'viewer' => ['viewers'],
    'planner' => ['planners'],
]);

test('it omits administrator notes from the page of a user who cannot manage reports', function (string $group) {
    $user = User::factory()->for(PermissionGroup::factory()->{$group}())->create();
    $report = Report::factory()->for($user)->create([
        'kind' => ReportKind::Feature,
        'title' => 'Mine',
        'description' => 'Please add this.',
        'status' => ReportStatus::Waiting,
        'position' => 0,
        'admin_notes' => 'Secret',
    ]);

    $this->actingAs($user)
        ->get(route('reports.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('reports')
            ->where('canManageReports', false)
            ->has('reports', 1)
            ->where('reports.0.id', $report->id)
            ->where('reports.0.kind', 'feature')
            ->where('reports.0.title', 'Mine')
            ->where('reports.0.description', 'Please add this.')
            ->where('reports.0.author', $user->fullName())
            ->where('reports.0.status', 'waiting')
            ->where('reports.0.position', 0)
            ->where('reports.0.isOwn', true)
            ->missing('reports.0.admin_notes')
        );
})->with([
    'viewer' => ['viewers'],
    'planner' => ['planners'],
]);

test('it includes administrator notes on the page of a user who can manage reports', function () {
    $admin = User::factory()->for(PermissionGroup::factory()->administrators())->create();
    $author = User::factory()->create();
    $withNotes = Report::factory()->for($author)->create([
        'title' => 'With notes',
        'admin_notes' => 'Call them',
        'position' => 0,
    ]);
    $withoutNotes = Report::factory()->for($admin)->create([
        'title' => 'Without notes',
        'admin_notes' => null,
        'position' => 1,
    ]);

    $this->actingAs($admin)
        ->get(route('reports.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('reports')
            ->where('canManageReports', true)
            ->has('reports', 2)
            ->where('reports.0.id', $withNotes->id)
            ->where('reports.0.admin_notes', 'Call them')
            ->where('reports.0.isOwn', false)
            ->where('reports.0.author', $author->fullName())
            ->where('reports.1.id', $withoutNotes->id)
            ->where('reports.1.admin_notes', null)
            ->where('reports.1.isOwn', true)
        );
});

test('it lets an administrator reorder every report', function () {
    $admin = User::factory()->for(PermissionGroup::factory()->administrators())->create();
    [$first, $second, $third] = Report::factory()
        ->count(3)
        ->sequence(
            ['position' => 0],
            ['position' => 1],
            ['position' => 2],
        )
        ->create();

    $this->actingAs($admin)
        ->put(route('reports.order'), ['reports' => [$third->id, $first->id, $second->id]])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect(Report::query()->orderBy('position')->orderBy('id')->pluck('id')->all())->toBe([$third->id, $first->id, $second->id])
        ->and($third->refresh()->position)->toBe(0)
        ->and($first->refresh()->position)->toBe(1)
        ->and($second->refresh()->position)->toBe(2);

    $this->get(route('reports.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('reports.0.id', $third->id)
            ->where('reports.1.id', $first->id)
            ->where('reports.2.id', $second->id)
            ->has('reports.0.admin_notes')
        );
});

test('it rejects an order that is not every report exactly once', function (Closure $payload) {
    $admin = User::factory()->for(PermissionGroup::factory()->administrators())->create();
    [$first, $second] = Report::factory()
        ->count(2)
        ->sequence(['position' => 0], ['position' => 1])
        ->create();

    $this->actingAs($admin)
        ->put(route('reports.order'), ['reports' => $payload($first, $second)])
        ->assertSessionHasErrors();

    expect($first->refresh()->position)->toBe(0)
        ->and($second->refresh()->position)->toBe(1);
})->with([
    'a report is left out' => [fn (Report $first) => [$first->id]],
    'an unknown report' => [fn (Report $first, Report $second) => [$second->id, $first->id, 'missing']],
    'a duplicated report' => [fn (Report $first) => [$first->id, $first->id]],
]);

test('it lets an administrator set each status and save notes', function (ReportStatus $status) {
    $admin = User::factory()->for(PermissionGroup::factory()->administrators())->create();
    $report = Report::factory()->create([
        'status' => ReportStatus::Todo,
        'admin_notes' => null,
        'title' => 'Keep this title',
        'position' => 3,
    ]);

    $this->actingAs($admin)
        ->put(route('reports.update', $report), reportPayload([
            'title' => 'Keep this title',
            'status' => $status->value,
            'admin_notes' => 'Look at this',
        ]))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $report->refresh();

    expect($report->status)->toBe($status)
        ->and($report->admin_notes)->toBe('Look at this')
        ->and($report->title)->toBe('Keep this title')
        ->and($report->position)->toBe(3);
})->with([
    'to do' => [ReportStatus::Todo],
    'in progress' => [ReportStatus::InProgress],
    'waiting' => [ReportStatus::Waiting],
    'done' => [ReportStatus::Done],
    'rejected' => [ReportStatus::Rejected],
]);

test('it lets an administrator clear the notes', function () {
    $admin = User::factory()->for(PermissionGroup::factory()->administrators())->create();
    $report = Report::factory()->create([
        'status' => ReportStatus::InProgress,
        'admin_notes' => 'Old note',
    ]);

    $this->actingAs($admin)
        ->put(route('reports.update', $report), reportPayload([
            'status' => ReportStatus::InProgress->value,
            'admin_notes' => '',
        ]))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($report->refresh()->admin_notes)->toBeNull()
        ->and($report->status)->toBe(ReportStatus::InProgress);
});

test('it ignores a posted status, position and notes when storing a report', function () {
    $user = User::factory()->for(PermissionGroup::factory()->administrators())->create();
    $existing = Report::factory()->create([
        'position' => 4,
        'status' => ReportStatus::Done,
        'admin_notes' => 'Keep',
    ]);

    $this->actingAs($user)
        ->post(route('reports.store'), reportPayload([
            'status' => ReportStatus::Rejected->value,
            'position' => 99,
            'admin_notes' => 'Leaked',
        ]))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $report = Report::whereBelongsTo($user)->firstOrFail();

    expect($report->status)->toBe(ReportStatus::Todo)
        ->and($report->position)->toBe(5)
        ->and($report->admin_notes)->toBeNull()
        ->and($report->kind)->toBe(ReportKind::Bug);

    $existing->refresh();

    expect($existing->status)->toBe(ReportStatus::Done)
        ->and($existing->position)->toBe(4)
        ->and($existing->admin_notes)->toBe('Keep');
});

test('it validates a report', function (array $overrides, string $field) {
    $user = User::factory()->for(PermissionGroup::factory()->viewers())->create();

    $this->actingAs($user)
        ->post(route('reports.store'), reportPayload($overrides))
        ->assertSessionHasErrors($field);

    expect(Report::count())->toBe(0);
})->with([
    'missing kind' => [['kind' => ''], 'kind'],
    'invalid kind' => [['kind' => 'idea'], 'kind'],
    'missing title' => [['title' => ''], 'title'],
    'too long title' => [['title' => str_repeat('a', 256)], 'title'],
    'missing description' => [['description' => ''], 'description'],
]);

test('it rejects an unknown status', function () {
    $admin = User::factory()->for(PermissionGroup::factory()->administrators())->create();
    $report = Report::factory()->create([
        'status' => ReportStatus::Todo,
        'admin_notes' => null,
    ]);

    $this->actingAs($admin)
        ->put(route('reports.update', $report), reportPayload([
            'status' => 'closed',
            'admin_notes' => 'Nope',
        ]))
        ->assertSessionHasErrors('status');

    expect($report->refresh()->status)->toBe(ReportStatus::Todo)
        ->and($report->admin_notes)->toBeNull();
});

test('it lets the author and an administrator delete a report', function (string $actor) {
    $author = User::factory()->for(PermissionGroup::factory()->viewers())->create();
    $report = Report::factory()->for($author)->create(['title' => 'Remove me']);
    $kept = Report::factory()->create(['title' => 'Keep me']);

    $user = $actor === 'author'
        ? $author
        : User::factory()->for(PermissionGroup::factory()->administrators())->create();

    $this->actingAs($user)
        ->delete(route('reports.destroy', $report))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $this->assertModelMissing($report);
    $this->assertModelExists($kept);
})->with([
    'author' => ['author'],
    'administrator' => ['administrator'],
]);

test('it forbids deleting a report of another user', function (string $group) {
    $user = match ($group) {
        'none' => User::factory()->create(['permission_group_id' => null]),
        'empty' => User::factory()->for(PermissionGroup::factory()->create(['permissions' => []]))->create(),
        'manage reports outside administrators' => User::factory()
            ->for(PermissionGroup::factory()->create(['permissions' => [Permission::ManageReports]]))
            ->create(),
        default => User::factory()->for(PermissionGroup::factory()->{$group}())->create(),
    };
    $report = Report::factory()->create(['title' => 'Keep me']);

    $this->actingAs($user)
        ->delete(route('reports.destroy', $report))
        ->assertForbidden();

    $this->assertModelExists($report);
})->with([
    'viewer' => ['viewers'],
    'planner' => ['planners'],
    'no permission group' => ['none'],
    'empty permission group' => ['empty'],
    'manage reports outside administrators' => ['manage reports outside administrators'],
]);

test('it tells the page whether the signed-in user may delete each report', function (string $actor, bool $canDelete) {
    $author = User::factory()->for(PermissionGroup::factory()->viewers())->create();
    $report = Report::factory()->for($author)->create();

    $user = match ($actor) {
        'author' => $author,
        'planner' => User::factory()->for(PermissionGroup::factory()->planners())->create(),
        'administrator' => User::factory()->for(PermissionGroup::factory()->administrators())->create(),
        'manage reports outside administrators' => User::factory()
            ->for(PermissionGroup::factory()->create(['permissions' => [Permission::ManageReports]]))
            ->create(),
    };

    $this->actingAs($user)
        ->get(route('reports.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('reports.0.id', $report->id)
            ->where('reports.0.canDelete', $canDelete)
        );
})->with([
    'author' => ['author', true],
    'planner' => ['planner', false],
    'administrator' => ['administrator', true],
    'manage reports outside administrators' => ['manage reports outside administrators', false],
]);

test('it deletes a report when its author is deleted', function () {
    $report = Report::factory()->create();

    $report->user->delete();

    $this->assertModelMissing($report);
});
