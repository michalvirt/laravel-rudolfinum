<?php

use App\Enums\ColorScheme;
use App\Enums\Locale;
use App\Models\PermissionGroup;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

dataset('profile viewports', [
    'phone portrait 360x640' => [360, 640],
    'phone landscape 844x390' => [844, 390],
    'tablet portrait 768x1024' => [768, 1024],
]);

beforeEach(function () {
    $this->user = User::factory()
        ->english()
        ->for(PermissionGroup::factory()->viewers())
        ->create([
            'name' => 'Jana',
            'surname' => 'Nováková',
            'email' => 'jana.novakova@example.com',
            'phone' => '+420 123 456 789',
            'password' => 'current-password',
        ]);
    $this->actingAs($this->user);
});

test('it shows the profile and security cards without horizontal overflow', function (int $width, int $height) {
    $page = visit(route('home'))->resize($width, $height);

    $page->assertSee('JN')
        ->assertSee('Jana Nováková')
        ->assertSee('jana.novakova@example.com')
        ->assertSee('+420 123 456 789')
        ->assertSee('Viewers')
        ->assertSee('Edit profile')
        ->assertSee('Change password')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoJavaScriptErrors();
})->with('profile viewports');

test('it stacks the cards in one column on portrait screens and puts them side by side on landscape tablets', function () {
    $columns = fn (int $width, int $height) => visit(route('home'))->resize($width, $height)->script(<<<'JS'
        (() => {
            const profile = document.querySelector('[data-testid="profile-card"]').getBoundingClientRect();
            const security = document.querySelector('[data-testid="security-card"]').getBoundingClientRect();

            return { sideBySide: security.left >= profile.right - 1 && Math.abs(security.top - profile.top) < 2 };
        })()
    JS);

    expect($columns(360, 640)['sideBySide'])->toBeFalse()
        ->and($columns(768, 1024)['sideBySide'])->toBeFalse()
        ->and($columns(1024, 768)['sideBySide'])->toBeTrue();
});

test('it edits the profile and the theme in a dialog', function (int $width, int $height) {
    $page = visit(route('home'))->resize($width, $height);

    $page->click('Edit profile')
        ->assertVisible('[role="dialog"]')
        ->assertSee('Theme');

    $metrics = $page->script(<<<'JS'
        (() => {
            const dialog = document.querySelector('[role="dialog"]').getBoundingClientRect();
            const actions = document.querySelector('[role="dialog"] .MuiDialogActions-root').getBoundingClientRect();

            return { width: dialog.width, height: dialog.height, actionsBottom: actions.bottom, innerWidth: window.innerWidth, innerHeight: window.innerHeight };
        })()
    JS);

    expect($metrics['actionsBottom'])->toBeLessThanOrEqual($metrics['innerHeight'] + 1);

    if ($width < 600) {
        expect($metrics['width'])->toEqualWithDelta($metrics['innerWidth'], 1)
            ->and($metrics['height'])->toEqualWithDelta($metrics['innerHeight'], 1);
    }

    $page->type('[role="dialog"] [name="name"]', 'Janička')
        ->select('[role="dialog"] [name="color_scheme"]', 'dark')
        ->click('[role="dialog"] button[type="submit"]')
        ->waitForText('Your profile was updated.')
        ->assertMissing('[role="dialog"]')
        ->assertSee('Janička Nováková')
        ->assertScript('document.documentElement.getAttribute("data-mui-color-scheme") === "dark"')
        ->assertNoJavaScriptErrors();

    expect($this->user->refresh())
        ->name->toBe('Janička')
        ->color_scheme->toBe(ColorScheme::Dark);
})->with('profile viewports');

test('it switches the whole page to Czech and back when the language is saved', function (int $width, int $height) {
    $page = visit(route('home'))->resize($width, $height);

    $page->click('Edit profile')
        ->assertSee('Language')
        ->select('[role="dialog"] [name="locale"]', 'cs')
        ->click('[role="dialog"] button[type="submit"]')
        ->waitForText('Váš profil byl upraven.')
        ->assertMissing('[role="dialog"]')
        ->assertSee('Upravit profil')
        ->assertSee('Zabezpečení')
        ->assertSee('Jazyk: Čeština')
        ->assertScript('document.documentElement.lang === "cs"')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoJavaScriptErrors();

    expect($this->user->refresh()->locale)->toBe(Locale::Cs);

    $page->click('Upravit profil')
        ->select('[role="dialog"] [name="locale"]', 'en')
        ->click('[role="dialog"] button[type="submit"]')
        ->waitForText('Your profile was updated.')
        ->assertSee('Edit profile')
        ->assertScript('document.documentElement.lang === "en"')
        ->assertNoJavaScriptErrors();

    expect($this->user->refresh()->locale)->toBe(Locale::En);
})->with('profile viewports');

test('it shows the validation error of the profile dialog and keeps it open', function () {
    $page = visit(route('home'))->resize(360, 640);

    $page->click('Edit profile')
        ->type('[role="dialog"] [name="email"]', 'not-an-email')
        ->click('[role="dialog"] button[type="submit"]')
        ->assertVisible('[role="dialog"]')
        ->assertNoJavaScriptErrors();

    expect($this->user->refresh()->email)->toBe('jana.novakova@example.com');
});

test('it closes the profile dialog without saving when it is cancelled', function () {
    $page = visit(route('home'))->resize(360, 640);

    $page->click('Edit profile')
        ->type('[role="dialog"] [name="name"]', 'Změněno')
        ->click('[role="dialog"] button:has-text("Cancel")')
        ->assertMissing('[role="dialog"]')
        ->assertDontSee('Změněno');

    expect($this->user->refresh()->name)->toBe('Jana');
});

test('it changes the password in a dialog', function (int $width, int $height) {
    $page = visit(route('home'))->resize($width, $height);

    $page->click('Change password')
        ->assertVisible('[role="dialog"]')
        ->assertSee('Your other sessions will be signed out.')
        ->type('[role="dialog"] [name="current_password"]', 'wrong-password')
        ->type('[role="dialog"] [name="password"]', 'new-password')
        ->type('[role="dialog"] [name="password_confirmation"]', 'new-password')
        ->click('[role="dialog"] button[type="submit"]')
        ->waitForText('The password is incorrect.')
        ->assertVisible('[role="dialog"]');

    expect(Hash::check('current-password', $this->user->refresh()->password))->toBeTrue();

    $page->type('[role="dialog"] [name="current_password"]', 'current-password')
        ->type('[role="dialog"] [name="password"]', 'new-password')
        ->type('[role="dialog"] [name="password_confirmation"]', 'new-password')
        ->click('[role="dialog"] button[type="submit"]')
        ->waitForText('Your password was changed.')
        ->assertMissing('[role="dialog"]')
        ->assertNoJavaScriptErrors();

    expect(Hash::check('new-password', $this->user->refresh()->password))->toBeTrue();
})->with('profile viewports');
