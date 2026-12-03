<?php

namespace Database\Seeders;

use App\Enums\PermissionGroupName;
use App\Models\EmailNotificationLog;
use App\Models\PermissionGroup;
use App\Models\PlanAvailability;
use App\Models\PlanEvent;
use App\Models\PlanEventCategory;
use App\Models\PlanEventObject;
use App\Models\PlanMonthSetting;
use App\Models\Report;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use RuntimeException;

/**
 * Data for the load test in `tests/Performance/load-test.mjs`: 100 accounts (5 administrators, 15 planners and
 * 80 viewers, emails `loadtest-001@example.test` to `loadtest-100@example.test`, password `password`) and a plan of
 * the current and the next month. Never run it against production data.
 */
class LoadTestSeeder extends Seeder
{
    use WithoutModelEvents;

    public const int ADMINISTRATORS = 5;

    public const int PLANNERS = 15;

    public const int VIEWERS = 80;

    /**
     * Seed the load test accounts and plan. Accounts that already exist are not created again.
     */
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('The load test data must not be seeded in production.');
        }

        $this->call(PermissionGroupSeeder::class);
        $this->call(PlanEventCategorySeeder::class);

        if (User::query()->where('email', self::email(1))->exists()) {
            return;
        }

        $groups = PermissionGroup::query()->pluck('id', 'name');

        $this->createUsers(1, self::ADMINISTRATORS, $groups[PermissionGroupName::Administrators->value]);
        $this->createUsers(self::ADMINISTRATORS + 1, self::PLANNERS, $groups[PermissionGroupName::Planners->value]);
        $viewers = $this->createUsers(self::ADMINISTRATORS + self::PLANNERS + 1, self::VIEWERS, $groups[PermissionGroupName::Viewers->value]);

        $this->createPlan($viewers);

        Report::factory()
            ->count(20)
            ->sequence(fn ($sequence): array => [
                'user_id' => $viewers[$sequence->index % $viewers->count()]->id,
                'position' => $sequence->index,
            ])
            ->create();

        EmailNotificationLog::factory()->count(20)->create();
        EmailNotificationLog::factory()->count(20)->sent()->create();
        EmailNotificationLog::factory()->count(20)->failed()->create();
    }

    /**
     * The email of the load test account with the given number (1 to 100).
     */
    public static function email(int $number): string
    {
        return sprintf('loadtest-%03d@example.test', $number);
    }

    /**
     * @return Collection<int, User>
     */
    private function createUsers(int $firstNumber, int $count, string $permissionGroupId): Collection
    {
        return User::factory()
            ->count($count)
            ->sequence(fn ($sequence): array => ['email' => self::email($firstNumber + $sequence->index)])
            ->create(['permission_group_id' => $permissionGroupId]);
    }

    /**
     * Two events a day in the current and the next month. The first one has a viewer as its operator and another as
     * its engineer (both ready to work that day), every fifth day it carries an accepted change waiting to be confirmed.
     *
     * @param  Collection<int, User>  $viewers
     */
    private function createPlan(Collection $viewers): void
    {
        $firstDay = CarbonImmutable::today()->startOfMonth();
        $lastDay = $firstDay->addMonthNoOverflow()->endOfMonth();
        $categoryIds = PlanEventCategory::query()->pluck('id')->all();

        foreach ([$firstDay, $lastDay] as $month) {
            PlanMonthSetting::query()->updateOrCreate(['month' => $month->format('Y-m')], ['staff_visible' => true]);
        }

        for ($day = $firstDay, $index = 0; $day <= $lastDay; $day = $day->addDay(), $index++) {
            $operator = $viewers[(2 * $index) % $viewers->count()];
            $engineer = $viewers[(2 * $index + 1) % $viewers->count()];

            $events = [
                PlanEvent::factory()->create([
                    'date' => $day->toDateString(),
                    'original_text_changed' => $index % 5 === 0,
                    'operator_1' => $operator->id,
                    'engineer_1' => $engineer->id,
                ]),
                PlanEvent::factory()->create(['date' => $day->toDateString()]),
            ];

            foreach ($events as $event) {
                foreach ([0, 1] as $position) {
                    PlanEventObject::factory()->create([
                        'plan_event_id' => $event->id,
                        'plan_event_category_id' => $categoryIds[($index + $position) % count($categoryIds)],
                        'position' => $position,
                    ]);
                }
            }

            foreach ([$operator, $engineer] as $user) {
                PlanAvailability::query()->create(['user_id' => $user->id, 'date' => $day->toDateString()]);
            }
        }
    }
}
