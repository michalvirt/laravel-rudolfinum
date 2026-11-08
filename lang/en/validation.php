<?php

/*
 * English validation messages stay the framework defaults. Only the attribute
 * names are added here, so a message says "API key" instead of "api_key".
 */

$validation = require dirname(__DIR__, 2).'/vendor/laravel/framework/src/Illuminate/Translation/lang/en/validation.php';

$validation['attributes'] = [
    ...($validation['attributes'] ?? []),
    'name' => 'name',
    'surname' => 'surname',
    'email' => 'email',
    'phone' => 'phone',
    'password' => 'password',
    'current_password' => 'current password',
    'password_confirmation' => 'password confirmation',
    'color_scheme' => 'theme',
    'locale' => 'language',
    'permission_group_id' => 'permission group',
    'permissions' => 'permissions',
    'api_key' => 'API key',
    'spreadsheet_id' => 'sheet id',
    'sheet_name' => 'tab',
    'first_row' => 'first row',
    'last_row' => 'last row',
    'year' => 'year',
    'cron_expression' => 'cron expression',
    'label' => 'label',
    'background_color' => 'background color',
    'font_color' => 'font color',
    'text' => 'text',
    'plan_event_id' => 'event',
    'plan_event_category_id' => 'category',
    'language' => 'language',
    'receiver_permission' => 'receiver permission',
    'batch_interval_minutes' => 'batch interval',
    'send_mode' => 'sending',
    'is_enabled' => 'enabled',
];

return $validation;
