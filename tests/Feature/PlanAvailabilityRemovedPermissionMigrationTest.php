<?php

use App\Enums\Permission;
use App\Models\PermissionGroup;
use Database\Seeders\PermissionGroupSeeder;
use Illuminate\Database\Migrations\Migration;

/**
 * Load the data migration that gives the Planners and Administrators groups the permission to receive the
 * "plan availability removed" notification.
 */
function planAvailabilityRemovedMigration(): Migration
{
    return require database_path('migrations/2026_11_07_120820_add_plan_availability_removed_permission_to_groups.php');
}

/**
 * @return list<string>
 */
function permissionValuesOf(string $name): array
{
    return PermissionGroup::where('name', $name)->firstOrFail()->permissions->map(fn (Permission $permission): string => $permission->value)->all();
}

beforeEach(function () {
    PermissionGroup::factory()->create(['name' => 'Administrators', 'permissions' => [
        Permission::ViewCalendar, Permission::ManageAccounts, Permission::ReceiveImportGoogleSheetNotification, Permission::ReceivePlanEventChangeNotification,
    ]]);
    PermissionGroup::factory()->create(['name' => 'Planners', 'permissions' => [
        Permission::ViewCalendar, Permission::EditPlanCalendar, Permission::ReceivePlanEventChangeNotification,
    ]]);
    PermissionGroup::factory()->create(['name' => 'Viewers', 'permissions' => [Permission::ViewCalendar]]);
    PermissionGroup::factory()->create(['name' => 'Technicians', 'permissions' => [Permission::ViewCalendar]]);
});

test('it adds the permission to the Planners and Administrators groups and keeps their other permissions', function () {
    planAvailabilityRemovedMigration()->up();

    expect(permissionValuesOf('Planners'))->toBe(['calendar.view', 'plan-calendar.edit', 'planEventChange.notification', 'planAvailabilityRemoved.notification'])
        ->and(permissionValuesOf('Administrators'))->toBe(['calendar.view', 'accounts.manage', 'importGoogleSheet.notification', 'planEventChange.notification', 'planAvailabilityRemoved.notification'])
        ->and(permissionValuesOf('Viewers'))->toBe(['calendar.view'])
        ->and(permissionValuesOf('Technicians'))->toBe(['calendar.view']);
});

test('it adds the permission only once when it runs again', function () {
    planAvailabilityRemovedMigration()->up();
    planAvailabilityRemovedMigration()->up();

    expect(array_count_values(permissionValuesOf('Planners'))['planAvailabilityRemoved.notification'])->toBe(1)
        ->and(array_count_values(permissionValuesOf('Administrators'))['planAvailabilityRemoved.notification'])->toBe(1);
});

test('it keeps a group that has the permission already as it is', function () {
    PermissionGroup::where('name', 'Planners')->update(['permissions' => [Permission::ReceivePlanAvailabilityRemovedNotification, Permission::ViewCalendar]]);

    planAvailabilityRemovedMigration()->up();

    expect(permissionValuesOf('Planners'))->toBe(['planAvailabilityRemoved.notification', 'calendar.view']);
});

test('it is safe when a group is missing', function () {
    PermissionGroup::where('name', 'Administrators')->delete();

    planAvailabilityRemovedMigration()->up();

    expect(permissionValuesOf('Planners'))->toContain('planAvailabilityRemoved.notification')
        ->and(PermissionGroup::where('name', 'Administrators')->exists())->toBeFalse();

    PermissionGroup::query()->delete();

    planAvailabilityRemovedMigration()->up();
    planAvailabilityRemovedMigration()->down();

    expect(PermissionGroup::count())->toBe(0);
});

test('it takes the permission away again when rolled back', function () {
    planAvailabilityRemovedMigration()->up();
    planAvailabilityRemovedMigration()->down();
    planAvailabilityRemovedMigration()->down();

    expect(permissionValuesOf('Planners'))->toBe(['calendar.view', 'plan-calendar.edit', 'planEventChange.notification'])
        ->and(permissionValuesOf('Administrators'))->toBe(['calendar.view', 'accounts.manage', 'importGoogleSheet.notification', 'planEventChange.notification']);
});

test('it gives the seeded Planners and Administrators groups the permission and not the Viewers', function () {
    PermissionGroup::query()->delete();

    $this->seed(PermissionGroupSeeder::class);

    expect(permissionValuesOf('Planners'))->toContain('planAvailabilityRemoved.notification')
        ->and(permissionValuesOf('Administrators'))->toContain('planAvailabilityRemoved.notification')
        ->and(permissionValuesOf('Viewers'))->not->toContain('planAvailabilityRemoved.notification');
});
