<?php

use Inertia\Testing\AssertableInertia as Assert;

test('it shares the configured position of the icon', function (string $position) {
    config(['app.icon_position' => $position]);

    $this->get(route('login'))
        ->assertInertia(fn (Assert $page) => $page->where('icon_position', $position));
})->with(['start', 'middle', 'end']);

test('it links the favicons generated from the configured icon', function () {
    config(['app.icon' => 'TheaterComedy']);
    $version = md5('TheaterComedy');

    $this->get(route('login'))
        ->assertSee("href=\"/app-icon/favicon.ico?v={$version}\"", false)
        ->assertSee("href=\"/app-icon/favicon.svg?v={$version}\"", false)
        ->assertSee("href=\"/app-icon/apple-touch-icon.png?v={$version}\"", false)
        ->assertDontSee('href="/favicon.svg"', false);
});

test('it links the default favicons when no icon is configured', function (?string $icon) {
    config(['app.icon' => $icon]);

    $this->get(route('login'))
        ->assertSee('href="/favicon.ico"', false)
        ->assertSee('href="/favicon.svg"', false)
        ->assertSee('href="/apple-touch-icon.png"', false)
        ->assertDontSee('/app-icon/', false);
})->with(['missing' => [null], 'empty' => ['']]);

test('it places the icon at the start when the position is invalid or missing', function (?string $position) {
    config(['app.icon_position' => $position]);

    $this->get(route('login'))
        ->assertInertia(fn (Assert $page) => $page->where('icon_position', 'start'));
})->with(['invalid' => ['top'], 'missing' => [null]]);
