<?php

use App\Enums\Permission;
use App\Models\PermissionGroup;
use Illuminate\Database\Migrations\Migration;

/**
 * Load the data migration that gives every permission group the permissions to receive the
 * "plan month published" and "plan assignment change" notifications.
 */
function planStaffNotificationPermissionsMigration(): Migration
{
    return require database_path('migrations/2026_12_08_150435_add_plan_staff_notification_permissions_to_groups.php');
}

/**
 * Load the data migration that gives the Administrators group the permission to unpublish a plan month.
 */
function planMonthUnpublishPermissionMigration(): Migration
{
    return require database_path('migrations/2026_12_08_152200_add_plan_month_unpublish_permission_to_administrators.php');
}

/**
 * @return list<string>
 */
function staffNotificationPermissionValuesOf(string $name): array
{
    return PermissionGroup::where('name', $name)->firstOrFail()->permissions->map(fn (Permission $permission): string => $permission->value)->all();
}

beforeEach(function () {
    PermissionGroup::factory()->create(['name' => 'Administrators', 'permissions' => [Permission::ManageAccounts]]);
    PermissionGroup::factory()->create(['name' => 'Planners', 'permissions' => [Permission::EditPlanCalendar, Permission::ReceivePlanMonthPublishedNotification]]);
    PermissionGroup::factory()->create(['name' => 'Technicians', 'permissions' => [Permission::ViewCalendar]]);
});

test('it adds the notification permissions to every group once', function () {
    planStaffNotificationPermissionsMigration()->up();
    planStaffNotificationPermissionsMigration()->up();

    expect(staffNotificationPermissionValuesOf('Administrators'))->toBe(['accounts.manage', 'planMonthPublished.notification', 'planAssignmentChange.notification'])
        ->and(staffNotificationPermissionValuesOf('Planners'))->toBe(['plan-calendar.edit', 'planMonthPublished.notification', 'planAssignmentChange.notification'])
        ->and(staffNotificationPermissionValuesOf('Technicians'))->toBe(['calendar.view', 'planMonthPublished.notification', 'planAssignmentChange.notification']);
});

test('it takes the notification permissions away again when rolled back', function () {
    planStaffNotificationPermissionsMigration()->up();
    planStaffNotificationPermissionsMigration()->down();

    expect(staffNotificationPermissionValuesOf('Administrators'))->toBe(['accounts.manage'])
        ->and(staffNotificationPermissionValuesOf('Planners'))->toBe(['plan-calendar.edit'])
        ->and(staffNotificationPermissionValuesOf('Technicians'))->toBe(['calendar.view']);
});

test('it gives only the Administrators group the permission to unpublish a month, once', function () {
    planMonthUnpublishPermissionMigration()->up();
    planMonthUnpublishPermissionMigration()->up();

    expect(staffNotificationPermissionValuesOf('Administrators'))->toBe(['accounts.manage', 'plan-month.unpublish'])
        ->and(staffNotificationPermissionValuesOf('Planners'))->not->toContain('plan-month.unpublish');

    planMonthUnpublishPermissionMigration()->down();

    expect(staffNotificationPermissionValuesOf('Administrators'))->toBe(['accounts.manage']);
});
