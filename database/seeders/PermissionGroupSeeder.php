<?php

namespace Database\Seeders;

use App\Models\PermissionGroup;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class PermissionGroupSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the default permission groups. A group that already exists (by name) is left as it is.
     */
    public function run(): void
    {
        foreach ([
            PermissionGroup::factory()->administrators(),
            PermissionGroup::factory()->planners(),
            PermissionGroup::factory()->viewers(),
        ] as $factory) {
            $group = $factory->make();

            PermissionGroup::query()->firstOrCreate(['name' => $group->name], ['permissions' => $group->permissions]);
        }
    }
}
