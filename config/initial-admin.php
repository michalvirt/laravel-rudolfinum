<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Data
    |--------------------------------------------------------------------------
    |
    | The migrations that create the default permission groups and the temporary
    | administrator of a new installation do nothing when this is false. The test
    | suite sets it to false to keep its database empty.
    |
    */

    'seed_default_data' => (bool) env('SEED_DEFAULT_DATA', true),

    /*
    |--------------------------------------------------------------------------
    | Temporary Administrator
    |--------------------------------------------------------------------------
    |
    | The account that lets you log in to a new installation. Create a real
    | administrator with it and delete it afterwards. Without
    | INITIAL_ADMIN_PASSWORD the password is the publicly known "password", which
    | outside production is fine. In production the migration refuses to create
    | the account unless INITIAL_ADMIN_PASSWORD has at least 12 characters.
    | An empty environment variable uses the default.
    |
    */

    'email' => env('INITIAL_ADMIN_EMAIL') ?: 'temporary@administrator.local',
    'password' => env('INITIAL_ADMIN_PASSWORD') ?: 'password',
    'name' => env('INITIAL_ADMIN_NAME') ?: 'Temporary',
    'surname' => env('INITIAL_ADMIN_SURNAME') ?: 'Administrator',
    'phone' => env('INITIAL_ADMIN_PHONE') ?: '+420123456789',

];
