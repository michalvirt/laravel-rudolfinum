<?php

use App\Models\PlanEvent;
use App\Models\User;
use Database\Seeders\LoadTestSeeder;
use Illuminate\Support\Facades\Hash;

test('it seeds 100 load test accounts split into the default groups', function () {
    $this->seed(LoadTestSeeder::class);

    $countsPerGroup = User::with('permissionGroup')->get()
        ->countBy(fn (User $user): ?string => $user->permissionGroup?->name)
        ->all();

    expect($countsPerGroup)->toEqual(['Administrators' => 5, 'Planners' => 15, 'Viewers' => 80])
        ->and(User::where('email', 'loadtest-100@example.test')->exists())->toBeTrue()
        ->and(Hash::check('password', User::where('email', 'loadtest-001@example.test')->value('password')))->toBeTrue();
});

test('it plans two events a day with assigned viewers who are ready to work', function () {
    $this->seed(LoadTestSeeder::class);

    $assignedEvent = PlanEvent::whereNotNull('operator_1')->with('objects')->firstOrFail();
    $operator = User::findOrFail($assignedEvent->operator_1);

    expect(PlanEvent::count())->toBe(2 * PlanEvent::distinct()->count('date'))
        ->and($assignedEvent->objects)->toHaveCount(2)
        ->and($operator->planAvailabilities()->whereDate('date', $assignedEvent->date)->exists())->toBeTrue();
});

test('it does not create the accounts again when seeded twice', function () {
    $this->seed(LoadTestSeeder::class);
    $this->seed(LoadTestSeeder::class);

    expect(User::count())->toBe(100);
});

test('it refuses to seed in production', function () {
    app()['env'] = 'production';

    app(LoadTestSeeder::class)->run();
})->throws(RuntimeException::class, 'The load test data must not be seeded in production.');
