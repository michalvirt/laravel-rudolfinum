<?php

use App\Models\PermissionGroup;
use App\Models\User;

beforeEach(function () {
    $this->administrator = User::factory()
        ->english()
        ->for(PermissionGroup::factory()->administrators())
        ->create(['name' => 'Jana', 'surname' => 'Nováková']);
});

dataset('drawer viewports', [
    'phone portrait' => [360, 640],
    'phone landscape' => [844, 390],
    'tablet portrait' => [768, 1024],
]);

dataset('horizontal navigation viewports', [
    'tablet landscape' => [1024, 768],
    'desktop' => [1440, 900],
]);

test('it shows guests a navigation bar with only the application name', function () {
    visit(route('login'))
        ->assertSee('Log in')
        ->assertVisible('[aria-label="Main navigation"]')
        ->assertSeeIn('[aria-label="Main navigation"]', config('app.name'))
        ->assertMissing('[aria-label="Main navigation"] button')
        ->assertMissing('[aria-label="Main navigation"] a')
        ->assertMissing('[role="tablist"]')
        ->assertMissing('[aria-label="Open navigation menu"]')
        ->assertNoJavaScriptErrors();
});

test('it shows the hamburger and the drawer navigation', function (int $width, int $height) {
    $this->actingAs($this->administrator);

    $page = visit(route('home'))->resize($width, $height);

    $page->assertVisible('[aria-label="Open navigation menu"]')
        ->assertScript('document.querySelector(\'[role="tablist"]\').offsetParent === null')
        ->assertScript('document.querySelector(\'header\').scrollWidth <= window.innerWidth')
        ->click('[aria-label="Open navigation menu"]')
        ->assertSee('Jana Nováková')
        ->assertSee('Administrators')
        ->assertSee('Log out')
        ->assertScript(
            'document.querySelector(\'.MuiDrawer-paper nav a[href$="/plan-categories"]\').getBoundingClientRect().height >= 48',
        )
        ->click('.MuiDrawer-paper nav a[href$="/plan-categories"]')
        ->assertPathIs('/plan-categories')
        ->assertMissing('.MuiDrawer-paper')
        ->assertNoJavaScriptErrors();
})->with('drawer viewports');

test('it shows the horizontal navigation and no hamburger', function (int $width, int $height) {
    $this->actingAs($this->administrator);

    $page = visit(route('home'))->resize($width, $height);

    $page->assertScript('document.querySelector(\'[aria-label="Open navigation menu"]\').offsetParent === null')
        ->assertVisible('[role="tablist"]')
        ->assertSee('Jana Nováková')
        ->assertSee('Log out')
        ->assertScript('document.querySelector(\'header\').scrollWidth <= window.innerWidth')
        ->assertNoJavaScriptErrors();
})->with('horizontal navigation viewports');

test('it opens the profile from the name of the user in the horizontal navigation', function (int $width, int $height) {
    $this->actingAs($this->administrator);

    visit(route('reports.index'))->resize($width, $height)
        ->assertDontSeeIn('[role="tablist"]', 'Home')
        ->click('header a[href="/"]')
        ->assertPathIs('/')
        ->assertAttribute('header a[href="/"]', 'aria-current', 'page')
        ->assertNoJavaScriptErrors();
})->with('horizontal navigation viewports');

test('it opens the profile from the name of the user in the drawer', function (int $width, int $height) {
    $this->actingAs($this->administrator);

    visit(route('reports.index'))->resize($width, $height)
        ->click('[aria-label="Open navigation menu"]')
        ->assertDontSeeIn('.MuiDrawer-paper', 'Home')
        ->click('.MuiDrawer-paper a[href="/"]')
        ->assertPathIs('/')
        ->assertMissing('.MuiDrawer-paper')
        ->assertNoJavaScriptErrors();
})->with('drawer viewports');
