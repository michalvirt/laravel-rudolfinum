<?php

use App\Enums\Permission;
use App\Enums\PermissionGroupName;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations: give the Administrators group the permission to manage reports.
     * A group that has it already or does not exist is skipped. Planners and Viewers are left unchanged.
     */
    public function up(): void
    {
        $this->changePermissions(function (array $permissions, string $permission): array {
            return in_array($permission, $permissions, true) ? $permissions : [...$permissions, $permission];
        });
    }

    /**
     * Reverse the migrations: take the permission away from the Administrators group again.
     */
    public function down(): void
    {
        $this->changePermissions(function (array $permissions, string $permission): array {
            return array_values(array_filter($permissions, fn (string $value): bool => $value !== $permission));
        });
    }

    /**
     * Rewrite the permissions of the Administrators group, only when they change.
     *
     * @param  callable(list<string>, string): list<string>  $change  gets the permissions of a group and the new permission
     */
    private function changePermissions(callable $change): void
    {
        $permission = Permission::ManageReports->value;

        DB::table('permission_groups')
            ->where('name', PermissionGroupName::Administrators->value)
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
