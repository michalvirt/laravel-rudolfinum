<?php

use App\Enums\Permission;
use App\Enums\PermissionGroupName;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations: give the Planners and Administrators groups the receiver permission of the
     * "plan availability removed" notification. A group that has it already or does not exist is skipped.
     */
    public function up(): void
    {
        $this->changePermissions(function (array $permissions, string $permission): array {
            return in_array($permission, $permissions, true) ? $permissions : [...$permissions, $permission];
        });
    }

    /**
     * Reverse the migrations: take the permission away from the groups again.
     */
    public function down(): void
    {
        $this->changePermissions(function (array $permissions, string $permission): array {
            return array_values(array_filter($permissions, fn (string $value): bool => $value !== $permission));
        });
    }

    /**
     * Rewrite the permissions of the Planners and Administrators groups, only the ones that change.
     *
     * @param  callable(list<string>, string): list<string>  $change  gets the permissions of a group and the new permission
     */
    private function changePermissions(callable $change): void
    {
        $permission = Permission::ReceivePlanAvailabilityRemovedNotification->value;

        DB::table('permission_groups')
            ->whereIn('name', [PermissionGroupName::Planners->value, PermissionGroupName::Administrators->value])
            ->get(['id', 'permissions'])
            ->each(function (object $group) use ($change, $permission): void {
                $current = json_decode($group->permissions, true);
                $current = is_array($current) ? array_values($current) : [];
                $updated = $change($current, $permission);

                if ($updated === $current) {
                    return;
                }

                DB::table('permission_groups')->where('id', $group->id)->update([
                    'permissions' => json_encode($updated),
                    'updated_at' => now(),
                ]);
            });
    }
};
