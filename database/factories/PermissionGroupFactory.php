<?php

namespace Database\Factories;

use App\Enums\Permission;
use App\Enums\PermissionGroupName;
use App\Models\PermissionGroup;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PermissionGroup>
 */
class PermissionGroupFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->jobTitle(),
            'permissions' => [],
        ];
    }

    /**
     * Indicate that the group grants every permission.
     */
    public function administrators(): static
    {
        return $this->state(fn (array $attributes) => [
            'name' => PermissionGroupName::Administrators->value,
            'permissions' => Permission::cases(),
        ]);
    }

    /**
     * Indicate that the group may view the calendar, view and edit the plan calendar and is told when a user
     * removes the availability of a day.
     */
    public function planners(): static
    {
        return $this->state(fn (array $attributes) => [
            'name' => PermissionGroupName::Planners->value,
            'permissions' => [Permission::ViewCalendar, Permission::ViewPlanCalendar, Permission::EditPlanCalendar, Permission::ReceivePlanEventChangeNotification, Permission::ReceivePlanAvailabilityRemovedNotification, Permission::ReceivePlanMonthPublishedNotification, Permission::ReceivePlanAssignmentChangeNotification],
        ]);
    }

    /**
     * Indicate that the group may view the calendar and the plan calendar and is told about the events its users
     * are assigned to.
     */
    public function viewers(): static
    {
        return $this->state(fn (array $attributes) => [
            'name' => PermissionGroupName::Viewers->value,
            'permissions' => [Permission::ViewCalendar, Permission::ViewPlanCalendar, Permission::ReceivePlanEventChangeNotification, Permission::ReceivePlanMonthPublishedNotification, Permission::ReceivePlanAssignmentChangeNotification],
        ]);
    }
}
