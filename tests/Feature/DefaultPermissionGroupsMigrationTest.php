<?php

use App\Enums\Permission;
use App\Models\PermissionGroup;
use Illuminate\Database\Migrations\Migration;

/**
 * Load the data migration that creates the default permission groups of a new installation.
 */
function defaultPermissionGroupsMigration(): Migration
{
    return require database_path('migrations/2026_11_07_164216_create_default_permission_groups.php');
}

/**
 * @return list<string>
 */
function defaultGroupPermissionValues(string $name): array
{
    return PermissionGroup::where('name', $name)->firstOrFail()->permissions->map(fn (Permission $permission): string => $permission->value)->all();
}

beforeEach(function () {
    config(['initial-admin.seed_default_data' => true]);
});

test('it creates the Administrators, Planners and Viewers groups in a new installation', function () {
    defaultPermissionGroupsMigration()->up();

    expect(PermissionGroup::pluck('name')->all())->toEqualCanonicalizing(['Administrators', 'Planners', 'Viewers'])
        ->and(defaultGroupPermissionValues('Administrators'))->toBe(array_map(fn (Permission $permission): string => $permission->value, Permission::cases()))
        ->and(defaultGroupPermissionValues('Planners'))->toBe(['calendar.view', 'plan-calendar.view', 'plan-calendar.edit', 'planEventChange.notification', 'planAvailabilityRemoved.notification', 'planMonthPublished.notification', 'planAssignmentChange.notification'])
        ->and(defaultGroupPermissionValues('Viewers'))->toBe(['calendar.view', 'plan-calendar.view', 'planEventChange.notification', 'planMonthPublished.notification', 'planAssignmentChange.notification']);
});

test('it keeps the groups of an installation that has a permission group already', function () {
    PermissionGroup::factory()->create(['name' => 'Technicians', 'permissions' => [Permission::ViewCalendar]]);

    defaultPermissionGroupsMigration()->up();

    expect(PermissionGroup::pluck('name')->all())->toBe(['Technicians']);
});

test('it does not run twice', function () {
    defaultPermissionGroupsMigration()->up();
    defaultPermissionGroupsMigration()->up();

    expect(PermissionGroup::count())->toBe(3);
});

test('it creates nothing when the default data is switched off', function () {
    config(['initial-admin.seed_default_data' => false]);

    defaultPermissionGroupsMigration()->up();

    expect(PermissionGroup::count())->toBe(0);
});

test('it deletes only the default groups when it is rolled back', function () {
    defaultPermissionGroupsMigration()->up();
    PermissionGroup::factory()->create(['name' => 'Technicians']);

    defaultPermissionGroupsMigration()->down();

    expect(PermissionGroup::pluck('name')->all())->toBe(['Technicians']);
});
