<?php

use App\Enums\EmailNotificationAction;
use App\Models\EmailNotificationActionSetting;
use App\Models\EmailNotificationLog;
use App\Models\GoogleSheetImportSetting;
use App\Models\PermissionGroup;
use App\Models\PlanEventCategory;
use App\Models\User;

dataset('card viewports', [
    'phone portrait 360x640' => [360, 640],
    'phone portrait 430x932' => [430, 932],
]);

dataset('table viewports', [
    'phone landscape 844x390' => [844, 390],
    'tablet portrait 768x1024' => [768, 1024],
    'tablet landscape 1024x768' => [1024, 768],
    'desktop 1440x900' => [1440, 900],
]);

dataset('admin pages', [
    'accounts' => ['accounts.index', 'accounts-table'],
    'plan categories' => ['plan-categories.index', 'plan-categories-table'],
    'email notifications' => ['email-notifications.index', 'email-notifications-table'],
    'plan import' => ['plan-import.index', 'plan-imports-table'],
]);

beforeEach(function () {
    $this->administrator = User::factory()
        ->english()
        ->for(PermissionGroup::factory()->administrators())
        ->create(['name' => 'Jana', 'surname' => 'Nováková']);
    $this->actingAs($this->administrator);

    PlanEventCategory::factory()->count(2)->create();
    EmailNotificationLog::factory()->count(2)->create();
    GoogleSheetImportSetting::factory()->count(2)->create();
    EmailNotificationActionSetting::for(EmailNotificationAction::PlanEventChange);
});

test('it turns every table row into a card with labelled pairs on phones', function (string $route, string $testId, int $width, int $height) {
    $page = visit(route($route))->resize($width, $height);

    $page->assertVisible('[data-testid="'.$testId.'"]')
        ->assertMissing('table[data-testid="'.$testId.'"]')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth');

    $page->assertPresent('[data-testid="responsive-table-card"] dt')
        ->assertPresent('[data-testid="responsive-table-card"] dd')
        ->assertNoJavaScriptErrors();
})->with('admin pages')->with('card viewports');

test('it keeps normal tables in landscape and on desktop without page overflow', function (string $route, string $testId, int $width, int $height) {
    $page = visit(route($route))->resize($width, $height);

    $page->assertPresent('[data-testid="'.$testId.'"] table')
        ->assertScript('document.querySelector(\'[data-testid="responsive-table-card"]\').offsetParent === null')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoJavaScriptErrors();
})->with('admin pages')->with('table viewports');

test('it collapses the card actions into a menu that opens the edit dialog', function () {
    $page = visit(route('plan-categories.index'))->resize(360, 640);

    $page->click('[data-testid="responsive-table-card"]:first-of-type button[aria-label="More actions"]')
        ->assertVisible('[role="menu"]')
        ->assertSee('Edit')
        ->assertSee('Delete')
        ->assertScript('[...document.querySelectorAll(\'[role="menu"] [role="menuitem"]\')].every((item) => item.getBoundingClientRect().height >= 48)')
        ->click('[role="menu"] [role="menuitem"]:has-text("Edit")')
        ->assertVisible('[role="dialog"]')
        ->assertSee('Edit category')
        ->assertNoJavaScriptErrors();
});

test('it stacks the account dialog fields in a full-screen dialog on a phone', function () {
    $page = visit(route('accounts.index'))->resize(360, 640);

    $page->click('Add account')
        ->assertVisible('[role="dialog"]')
        ->assertScript('document.querySelector(\'[role="dialog"]\').getBoundingClientRect().width === window.innerWidth')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoJavaScriptErrors();
});

test('it stacks the notification action settings on a phone', function () {
    $page = visit(route('email-notifications.index'))->resize(360, 640);

    $page->assertPresent('[data-testid="action-setting"]')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoJavaScriptErrors();
});

test('it uses a smaller top spacing on the login page of a phone', function () {
    auth()->logout();

    $page = visit(route('login'))->resize(360, 640);

    $page->assertScript('document.querySelector("h1").getBoundingClientRect().top < 140')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoJavaScriptErrors();
});
