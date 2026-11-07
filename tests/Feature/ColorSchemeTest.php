<?php

use App\Enums\ColorScheme;
use App\Models\User;
use Inertia\Testing\AssertableInertia;

/**
 * @return array<string, string|null>
 */
function profilePayloadWithColorScheme(string $colorScheme): array
{
    return [
        'name' => 'Jana',
        'surname' => 'Nováková',
        'email' => 'jana.novakova@example.com',
        'phone' => null,
        'color_scheme' => $colorScheme,
        'locale' => 'cs',
    ];
}

test('it defaults the saved color scheme of a user to light', function () {
    $user = User::factory()->create();

    expect($user->refresh()->color_scheme)->toBe(ColorScheme::Light);
});

test('it shows the light scheme to guests', function () {
    $this->get(route('login'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('color_scheme', 'light')
            ->where('active_color_scheme', 'light'));
});

test('it saves every color scheme with the profile', function (string $colorScheme) {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->put(route('profile.update'), profilePayloadWithColorScheme($colorScheme))
        ->assertSessionHasNoErrors();

    expect($user->refresh()->color_scheme)->toBe(ColorScheme::from($colorScheme));
})->with(['light', 'dark', 'system']);

test('it rejects an invalid or a missing color scheme in the profile', function (?string $colorScheme) {
    $user = User::factory()->create(['color_scheme' => ColorScheme::Dark]);

    $this->actingAs($user)
        ->put(route('profile.update'), profilePayloadWithColorScheme($colorScheme ?? ''))
        ->assertSessionHasErrors('color_scheme');

    expect($user->refresh()->color_scheme)->toBe(ColorScheme::Dark);
})->with(['sepia', null]);

test('it shares the saved color scheme as the active one until the toggle is used', function () {
    $user = User::factory()->create(['color_scheme' => ColorScheme::System]);

    $this->actingAs($user)
        ->get(route('home'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('color_scheme', 'system')
            ->where('active_color_scheme', 'system'));
});

test('it lets the toggle switch the theme for the session without touching the database', function (string $colorScheme) {
    $user = User::factory()->create(['color_scheme' => ColorScheme::Light]);

    $this->actingAs($user)
        ->put(route('color-scheme.update'), ['color_scheme' => $colorScheme])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $this->get(route('home'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('color_scheme', 'light')
            ->where('active_color_scheme', $colorScheme));

    expect($user->refresh()->color_scheme)->toBe(ColorScheme::Light);
})->with(['light', 'dark']);

test('it prefers the toggle over the saved color scheme', function () {
    $user = User::factory()->create(['color_scheme' => ColorScheme::System]);

    $this->actingAs($user)
        ->withSession([ColorScheme::SESSION_KEY => 'dark'])
        ->get(route('home'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('color_scheme', 'system')
            ->where('active_color_scheme', 'dark'));
});

test('it ignores an invalid value in the session', function (string $value) {
    $user = User::factory()->create(['color_scheme' => ColorScheme::Dark]);

    $this->actingAs($user)
        ->withSession([ColorScheme::SESSION_KEY => $value])
        ->get(route('home'))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('active_color_scheme', 'dark'));
})->with(['sepia', 'system']);

test('it does not let the toggle choose the system scheme or an invalid one', function (?string $colorScheme) {
    $this->actingAs(User::factory()->create())
        ->put(route('color-scheme.update'), ['color_scheme' => $colorScheme])
        ->assertSessionHasErrors('color_scheme')
        ->assertSessionMissing(ColorScheme::SESSION_KEY);
})->with(['system', 'sepia', null]);

test('it redirects guests who use the toggle to the login form', function () {
    $this->put(route('color-scheme.update'), ['color_scheme' => 'dark'])->assertRedirect(route('login'));
});

test('it clears the toggle when the profile is saved', function () {
    $user = User::factory()->create(['color_scheme' => ColorScheme::Light]);

    $this->actingAs($user)
        ->withSession([ColorScheme::SESSION_KEY => 'dark'])
        ->put(route('profile.update'), profilePayloadWithColorScheme('light'))
        ->assertSessionMissing(ColorScheme::SESSION_KEY);

    $this->get(route('home'))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('active_color_scheme', 'light'));
});

test('it returns to the saved color scheme after logging out and in again', function () {
    $user = User::factory()->create(['color_scheme' => ColorScheme::Light, 'password' => 'secret-password']);

    $this->actingAs($user)->put(route('color-scheme.update'), ['color_scheme' => 'dark']);
    $this->post(route('logout'));
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'secret-password']);

    $this->get(route('home'))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('active_color_scheme', 'light'));
});

test('it sets the active scheme on the html element so the page never flashes the wrong theme', function (string $colorScheme) {
    $user = User::factory()->create(['color_scheme' => ColorScheme::from($colorScheme)]);

    $this->actingAs($user)
        ->get(route('home'))
        ->assertSee('data-mui-color-scheme="'.$colorScheme.'"', false);
})->with(['light', 'dark']);

test('it lets the browser resolve the system scheme before the page renders', function () {
    $user = User::factory()->create(['color_scheme' => ColorScheme::System]);

    $this->actingAs($user)
        ->get(route('home'))
        ->assertSee("setAttribute('data-mui-color-scheme'", false)
        ->assertDontSee('<html lang="en" data-mui-color-scheme', false);
});

test('it renders guests with the light scheme on the html element', function () {
    $this->get(route('login'))->assertSee('data-mui-color-scheme="light"', false);
});
