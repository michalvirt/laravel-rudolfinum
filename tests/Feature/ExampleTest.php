<?php

use App\Models\User;

test('returns a successful response for a signed in user', function () {
    $response = $this->actingAs(User::factory()->create())->get(route('home'));

    $response->assertOk();
});
