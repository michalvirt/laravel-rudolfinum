<?php

use App\Enums\PermissionGroupName;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Run the migrations: create the temporary administrator that lets you log in to a new installation.
     * An installation that has a user already is left alone, so an upgrade never adds a known account.
     * In production the account needs INITIAL_ADMIN_PASSWORD, the publicly known default is never used there.
     */
    public function up(): void
    {
        if (! config('initial-admin.seed_default_data') || DB::table('users')->exists()) {
            return;
        }

        $administratorsId = DB::table('permission_groups')
            ->where('name', PermissionGroupName::Administrators->value)
            ->value('id');

        if ($administratorsId === null) {
            return;
        }

        DB::table('users')->insert([
            'id' => (string) Str::uuid7(),
            'name' => config('initial-admin.name'),
            'surname' => config('initial-admin.surname'),
            'email' => config('initial-admin.email'),
            'phone' => config('initial-admin.phone'),
            'permission_group_id' => $administratorsId,
            'permissions' => '[]',
            'email_verified_at' => now(),
            'password' => Hash::make($this->password()),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * The password of the temporary administrator: the configured one, or the publicly known default outside production.
     */
    private function password(): string
    {
        $password = config('initial-admin.password');

        if (! app()->isProduction()) {
            return $password ?? 'password';
        }

        if (! is_string($password) || mb_strlen($password) < 12) {
            throw new RuntimeException(
                'Set INITIAL_ADMIN_PASSWORD to at least 12 characters before the first migration in production. '
                .'The temporary administrator is not created with a publicly known password.',
            );
        }

        return $password;
    }

    /**
     * Reverse the migrations: delete the temporary administrator.
     */
    public function down(): void
    {
        DB::table('users')->where('email', config('initial-admin.email'))->delete();
    }
};
