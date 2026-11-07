<?php

use App\Enums\ColorScheme;
use App\Models\PermissionGroup;
use App\Models\User;

/**
 * The scheme set on the html element, and the colors the user sees.
 *
 * @return array<string, mixed>
 */
function colorSchemeState(mixed $page): array
{
    return $page->script(<<<'JS'
        (() => ({
            attribute: document.documentElement.getAttribute('data-mui-color-scheme'),
            background: getComputedStyle(document.body).backgroundColor,
            storedMode: window.localStorage.getItem('mui-mode'),
        }))()
    JS);
}

beforeEach(function () {
    $this->user = User::factory()
        ->english()
        ->for(PermissionGroup::factory()->administrators())
        ->create(['name' => 'Jana', 'surname' => 'Nováková', 'color_scheme' => ColorScheme::Light]);
    $this->actingAs($this->user);
});

test('it switches to the dark theme with the toggle in the app bar and keeps it for the session only', function () {
    $page = visit(route('home'))->resize(1440, 900);

    expect(colorSchemeState($page))->attribute->toBe('light');

    $page->assertVisible('[aria-label="Switch to dark theme"]')
        ->click('[aria-label="Switch to dark theme"]')
        ->assertScript('document.documentElement.getAttribute("data-mui-color-scheme") === "dark"')
        ->assertVisible('[aria-label="Switch to light theme"]');

    expect(colorSchemeState($page))->background->toBe('rgb(18, 18, 18)');

    $page->script('window.location.reload()');
    $page->assertSee('Jana Nováková')
        ->assertScript('document.documentElement.getAttribute("data-mui-color-scheme") === "dark"')
        ->assertNoJavaScriptErrors();

    expect($this->user->refresh()->color_scheme)->toBe(ColorScheme::Light);
});

test('it switches the theme with the button in the drawer on a phone', function () {
    $page = visit(route('home'))->resize(360, 640);

    $page->assertScript('document.querySelector(\'[aria-label="Switch to dark theme"]\').offsetParent === null')
        ->click('[aria-label="Open navigation menu"]')
        ->assertSee('Dark theme')
        ->assertScript('[...document.querySelectorAll(".MuiDrawer-paper button")].find((button) => button.textContent.includes("Dark theme")).getBoundingClientRect().height >= 48')
        ->click('.MuiDrawer-paper button:has-text("Dark theme")')
        ->assertScript('document.documentElement.getAttribute("data-mui-color-scheme") === "dark"')
        ->assertSee('Light theme')
        ->assertNoJavaScriptErrors();

    expect($this->user->refresh()->color_scheme)->toBe(ColorScheme::Light);
});

test('it renders the saved dark scheme at once and ignores the mode kept by MUI in local storage', function () {
    $this->user->update(['color_scheme' => ColorScheme::Dark]);

    $page = visit(route('home'))->resize(1440, 900);

    expect(colorSchemeState($page))
        ->attribute->toBe('dark')
        ->background->toBe('rgb(18, 18, 18)')
        ->storedMode->toBeNull();

    $page->assertNoJavaScriptErrors();
});

test('it follows the system preference for the system scheme', function (string $preference) {
    $this->user->update(['color_scheme' => ColorScheme::System]);

    $page = $preference === 'dark'
        ? visit(route('home'))->inDarkMode()->resize(1440, 900)
        : visit(route('home'))->inLightMode()->resize(1440, 900);

    expect(colorSchemeState($page))->attribute->toBe($preference);

    $page->assertNoJavaScriptErrors();
})->with(['light', 'dark']);

test('it shows guests the light scheme without a toggle', function () {
    auth()->logout();

    $page = visit(route('login'))->inDarkMode()->resize(1440, 900);

    expect(colorSchemeState($page))->attribute->toBe('light');

    $page->assertMissing('[aria-label="Switch to dark theme"]')->assertNoJavaScriptErrors();
});

test('it keeps the pages readable in the dark scheme without horizontal overflow', function (string $route, int $width, int $height) {
    $this->user->update(['color_scheme' => ColorScheme::Dark]);

    $page = visit(route($route))->resize($width, $height);

    $page->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertScript('document.documentElement.getAttribute("data-mui-color-scheme") === "dark"')
        ->assertNoJavaScriptErrors();
})->with([
    'home phone' => ['home', 360, 640],
    'plan view phone' => ['plan-calendar-view', 360, 640],
    'plan view landscape' => ['plan-calendar-view', 844, 390],
    'plan edit tablet' => ['plan-calendar-edit', 768, 1024],
    'calendar phone' => ['calendar', 360, 640],
    'accounts phone' => ['accounts.index', 360, 640],
]);
