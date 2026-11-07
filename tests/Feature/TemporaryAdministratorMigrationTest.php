<?php

use App\Models\PermissionGroup;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Load the data migration that creates the temporary administrator of a new installation.
 */
function temporaryAdministratorMigration(): Migration
{
    return require database_path('migrations/2026_11_07_164217_create_temporary_administrator.php');
}

beforeEach(function () {
    config(['initial-admin.seed_default_data' => true]);
});

test('it creates the temporary administrator in the Administrators group of a new installation', function () {
    PermissionGroup::factory()->administrators()->create();

    temporaryAdministratorMigration()->up();

    $user = User::with('permissionGroup')->sole();

    expect($user->email)->toBe('temporary@administrator.local')
        ->and($user->name)->toBe('Temporary')
        ->and($user->surname)->toBe('Administrator')
        ->and($user->phone)->toBe('+420123456789')
        ->and($user->permissionGroup->name)->toBe('Administrators')
        ->and($user->email_verified_at)->not->toBeNull()
        ->and(Str::isUuid($user->id))->toBeTrue()
        ->and($user->password)->not->toBe('password')
        ->and(Hash::check('password', $user->password))->toBeTrue();
});

test('it creates the temporary administrator from the configured values', function () {
    PermissionGroup::factory()->administrators()->create();
    config([
        'initial-admin.email' => 'first@example.com',
        'initial-admin.password' => 'a-secret-password',
        'initial-admin.name' => 'First',
        'initial-admin.surname' => 'Admin',
        'initial-admin.phone' => '+420999888777',
    ]);

    temporaryAdministratorMigration()->up();

    $user = User::sole();

    expect($user->email)->toBe('first@example.com')
        ->and($user->name)->toBe('First')
        ->and($user->surname)->toBe('Admin')
        ->and($user->phone)->toBe('+420999888777')
        ->and(Hash::check('a-secret-password', $user->password))->toBeTrue();
});

test('it refuses to create the account in production without a strong INITIAL_ADMIN_PASSWORD', function (?string $password) {
    PermissionGroup::factory()->administrators()->create();
    app()['env'] = 'production';
    config(['initial-admin.password' => $password]);

    expect(fn () => temporaryAdministratorMigration()->up())->toThrow(RuntimeException::class, 'INITIAL_ADMIN_PASSWORD');

    expect(User::count())->toBe(0);
})->with([
    'not set' => [null],
    'too short' => ['short-pass'],
]);

test('it creates the account in production with a strong INITIAL_ADMIN_PASSWORD', function () {
    PermissionGroup::factory()->administrators()->create();
    app()['env'] = 'production';
    config(['initial-admin.password' => 'a-long-secret-password']);

    temporaryAdministratorMigration()->up();

    expect(Hash::check('a-long-secret-password', User::sole()->password))->toBeTrue();
});

test('it creates no account in an installation that has a user already', function () {
    PermissionGroup::factory()->administrators()->create();
    User::factory()->create(['email' => 'jana.novakova@example.com']);

    temporaryAdministratorMigration()->up();

    expect(User::pluck('email')->all())->toBe(['jana.novakova@example.com']);
});

test('it creates no account without an Administrators group', function () {
    temporaryAdministratorMigration()->up();

    expect(User::count())->toBe(0);
});

test('it creates no account when the default data is switched off', function () {
    PermissionGroup::factory()->administrators()->create();
    config(['initial-admin.seed_default_data' => false]);

    temporaryAdministratorMigration()->up();

    expect(User::count())->toBe(0);
});

test('it deletes the temporary administrator when it is rolled back', function () {
    PermissionGroup::factory()->administrators()->create();
    temporaryAdministratorMigration()->up();
    User::factory()->create(['email' => 'jana.novakova@example.com']);

    temporaryAdministratorMigration()->down();

    expect(User::pluck('email')->all())->toBe(['jana.novakova@example.com']);
});
