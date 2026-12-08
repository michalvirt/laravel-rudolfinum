<?php

use App\Enums\Permission;
use App\Enums\PermissionGroupName;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Run the migrations: create the Administrators, Planners and Viewers groups of a new installation.
     * An installation that has a permission group already keeps its groups as they are.
     */
    public function up(): void
    {
        if (! config('initial-admin.seed_default_data') || DB::table('permission_groups')->exists()) {
            return;
        }

        foreach ($this->defaultGroups() as $name => $permissions) {
            DB::table('permission_groups')->insert([
                'id' => (string) Str::uuid7(),
                'name' => $name,
                'permissions' => json_encode(array_map(fn (Permission $permission): string => $permission->value, $permissions)),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /**
     * Reverse the migrations: delete the default groups. Their users keep their account without a group.
     */
    public function down(): void
    {
        DB::table('permission_groups')->whereIn('name', array_keys($this->defaultGroups()))->delete();
    }

    /**
     * The default groups and their permissions, the same as the states of the permission group factory.
     *
     * @return array<string, list<Permission>>
     */
    private function defaultGroups(): array
    {
        return [
            PermissionGroupName::Administrators->value => Permission::cases(),
            PermissionGroupName::Planners->value => [
                Permission::ViewCalendar,
                Permission::ViewPlanCalendar,
                Permission::EditPlanCalendar,
                Permission::ReceivePlanEventChangeNotification,
                Permission::ReceivePlanAvailabilityRemovedNotification,
                Permission::ReceivePlanMonthPublishedNotification,
                Permission::ReceivePlanAssignmentChangeNotification,
            ],
            PermissionGroupName::Viewers->value => [
                Permission::ViewCalendar,
                Permission::ViewPlanCalendar,
                Permission::ReceivePlanEventChangeNotification,
                Permission::ReceivePlanMonthPublishedNotification,
                Permission::ReceivePlanAssignmentChangeNotification,
            ],
        ];
    }
};
