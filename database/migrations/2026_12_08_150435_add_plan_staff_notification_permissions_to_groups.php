<?php

use App\Enums\Permission;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations: give every permission group the receiver permissions of the
     * "plan month published" and "plan assignment change" notifications. A permission a group has already is
     * kept once.
     */
    public function up(): void
    {
        $this->changePermissions(function (array $permissions, array $added): array {
            return [...$permissions, ...array_values(array_diff($added, $permissions))];
        });
    }

    /**
     * Reverse the migrations: take the permissions away from the groups again.
     */
    public function down(): void
    {
        $this->changePermissions(function (array $permissions, array $added): array {
            return array_values(array_diff($permissions, $added));
        });
    }

    /**
     * Rewrite the permissions of every group, only the ones that change.
     *
     * @param  callable(list<string>, list<string>): list<string>  $change  gets the permissions of a group and the new permissions
     */
    private function changePermissions(callable $change): void
    {
        $added = [
            Permission::ReceivePlanMonthPublishedNotification->value,
            Permission::ReceivePlanAssignmentChangeNotification->value,
        ];

        DB::table('permission_groups')
            ->get(['id', 'permissions'])
            ->each(function (object $group) use ($change, $added): void {
                $current = json_decode($group->permissions, true);
                $current = is_array($current) ? array_values($current) : [];
                $updated = $change($current, $added);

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
