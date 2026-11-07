<?php

use App\Enums\Locale;
use App\Models\PermissionGroup;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

/**
 * @param  array<string, string|null>  $overrides
 * @return array<string, string|null>
 */
function profilePayloadWithLocale(?string $locale, array $overrides = []): array
{
    return [
        'name' => 'Jana',
        'surname' => 'Nováková',
        'email' => 'jana.novakova@example.com',
        'phone' => null,
        'color_scheme' => 'light',
        'locale' => $locale,
        ...$overrides,
    ];
}

test('it defaults the language of a user to Czech', function () {
    $user = User::factory()->create();

    expect($user->refresh()->locale)->toBe(Locale::Cs);
});

test('it gives rows that existed before the language column Czech', function () {
    DB::table('users')->insert([
        'id' => (string) Str::uuid(),
        'name' => 'Jana',
        'surname' => 'Nováková',
        'email' => 'jana.novakova@example.com',
        'password' => 'secret',
    ]);

    expect(User::sole()->locale)->toBe(Locale::Cs);
});

test('it lets the factory create Czech and English users', function () {
    expect(User::factory()->czech()->create()->locale)->toBe(Locale::Cs)
        ->and(User::factory()->english()->create()->locale)->toBe(Locale::En);
});

test('it gives guests the default language of the application', function (string $default) {
    config(['app.locale' => $default]);

    $this->get(route('login'))
        ->assertSee('<html lang="'.$default.'"', false)
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('locale', $default)
            ->where('auth.user', null));

    expect(app()->getLocale())->toBe($default);
})->with(['cs', 'en']);

test('it applies the language of the signed in user whatever the default is', function (string $userLocale, string $default) {
    config(['app.locale' => $default]);
    $user = User::factory()->create(['locale' => $userLocale]);

    $this->actingAs($user)
        ->get(route('home'))
        ->assertSee('<html lang="'.$userLocale.'"', false)
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('locale', $userLocale)
            ->where('auth.user.locale', $userLocale));

    expect(app()->getLocale())->toBe($userLocale);
})->with([
    'Czech user, English default' => ['cs', 'en'],
    'English user, Czech default' => ['en', 'cs'],
]);

test('it shares the languages and the dictionary of the active language', function () {
    $this->actingAs(User::factory()->english()->create())
        ->get(route('home'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('locales', [
                ['value' => 'cs', 'label' => 'Čeština'],
                ['value' => 'en', 'label' => 'English'],
            ])
            ->where('translations', fn ($translations) => $translations['common.save'] === 'Save'));

    $this->actingAs(User::factory()->czech()->create())
        ->get(route('home'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('translations', fn ($translations) => $translations['common.save'] === 'Uložit'));
});

test('it saves every language with the profile', function (string $locale) {
    $user = User::factory()->create(['locale' => $locale === 'cs' ? Locale::En : Locale::Cs]);

    $this->actingAs($user)
        ->put(route('profile.update'), profilePayloadWithLocale($locale))
        ->assertSessionHasNoErrors();

    expect($user->refresh()->locale)->toBe(Locale::from($locale));
})->with(['cs', 'en']);

test('it rejects an invalid or a missing language in the profile', function (?string $locale) {
    $user = User::factory()->english()->create();

    $this->actingAs($user)
        ->put(route('profile.update'), profilePayloadWithLocale($locale))
        ->assertSessionHasErrors('locale');

    expect($user->refresh()->locale)->toBe(Locale::En);
})->with(['de', null]);

test('it confirms the profile update in the new language', function (string $before, string $after, string $message) {
    $user = User::factory()->create(['locale' => $before]);

    $this->actingAs($user)
        ->put(route('profile.update'), profilePayloadWithLocale($after))
        ->assertSessionHas('inertia.flash_data.success', $message);
})->with([
    'Czech to English' => ['cs', 'en', 'Your profile was updated.'],
    'English to Czech' => ['en', 'cs', 'Váš profil byl upraven.'],
]);

test('it shows validation errors in the language of the user', function (string $locale, string $message) {
    $user = User::factory()->create(['locale' => $locale]);

    $this->actingAs($user)
        ->put(route('profile.update'), profilePayloadWithLocale($locale, ['name' => '']))
        ->assertSessionHasErrors(['name' => $message]);
})->with([
    'Czech' => ['cs', 'Pole jméno je povinné.'],
    'English' => ['en', 'The name field is required.'],
]);

test('it lets an administrator choose the language of a new account', function () {
    $administrator = User::factory()->for(PermissionGroup::factory()->administrators())->create();
    $payload = [
        'name' => 'Jana',
        'surname' => 'Nováková',
        'email' => 'jana.novakova@example.com',
        'password' => 'new-password',
        'password_confirmation' => 'new-password',
    ];

    $this->actingAs($administrator)
        ->post(route('accounts.store'), [...$payload, 'locale' => 'en'])
        ->assertSessionHasNoErrors();
    $this->post(route('accounts.store'), [...$payload, 'email' => 'petr.novak@example.com'])
        ->assertSessionHasNoErrors();

    expect(User::firstWhere('email', 'jana.novakova@example.com')->locale)->toBe(Locale::En)
        ->and(User::firstWhere('email', 'petr.novak@example.com')->locale)->toBe(Locale::Cs);
});

test('it lets an administrator change the language of an account and rejects an invalid one', function () {
    $administrator = User::factory()->for(PermissionGroup::factory()->administrators())->create();
    $account = User::factory()->create();
    $payload = ['name' => 'Jana', 'surname' => 'Nováková', 'email' => 'jana.novakova@example.com'];

    $this->actingAs($administrator)
        ->put(route('accounts.update', $account), [...$payload, 'locale' => 'de'])
        ->assertSessionHasErrors('locale');
    expect($account->refresh()->locale)->toBe(Locale::Cs);

    $this->put(route('accounts.update', $account), [...$payload, 'locale' => 'en'])
        ->assertSessionHasNoErrors();
    expect($account->refresh()->locale)->toBe(Locale::En);

    $this->put(route('accounts.update', $account), $payload)->assertSessionHasNoErrors();
    expect($account->refresh()->locale)->toBe(Locale::En);
});
