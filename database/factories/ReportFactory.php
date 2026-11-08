<?php

namespace Database\Factories;

use App\Enums\ReportKind;
use App\Enums\ReportStatus;
use App\Models\Report;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Report>
 */
class ReportFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'kind' => fake()->randomElement(ReportKind::cases()),
            'title' => fake()->sentence(4),
            'description' => fake()->paragraph(),
            'admin_notes' => null,
            'status' => ReportStatus::Todo,
            'position' => 0,
        ];
    }
}
