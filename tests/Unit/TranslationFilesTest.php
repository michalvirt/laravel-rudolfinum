<?php

use App\Enums\Locale;

const PLURAL_FORMS = ['one', 'few', 'many', 'other'];

/** The plural forms every language needs (CLDR categories used for whole numbers). */
const REQUIRED_PLURAL_FORMS = ['cs' => ['one', 'few', 'other'], 'en' => ['one', 'other']];

/**
 * The frontend dictionary of a language.
 *
 * @return array<string, string>
 */
function dictionaryOf(string $locale): array
{
    return json_decode((string) file_get_contents(__DIR__."/../../lang/{$locale}.json"), true, flags: JSON_THROW_ON_ERROR);
}

/**
 * The dictionary grouped by base key: `count.events_one` and `count.events_other` form one entry `count.events`.
 *
 * @return array<string, array<string, string>> base key => form (`value` for a plain key) => text
 */
function dictionaryByBaseKey(string $locale): array
{
    $grouped = [];

    foreach (dictionaryOf($locale) as $key => $text) {
        if (preg_match('/^(.+)_('.implode('|', PLURAL_FORMS).')$/', $key, $matches) === 1) {
            $grouped[$matches[1]][$matches[2]] = $text;
        } else {
            $grouped[$key]['value'] = $text;
        }
    }

    return $grouped;
}

/**
 * The placeholders ({name} in the dictionary, :name in the PHP files) of a text.
 *
 * @return list<string>
 */
function placeholdersOf(string $text): array
{
    preg_match_all('/\{(\w+)\}|:(\w+)/', $text, $matches);

    $names = array_unique([...array_filter($matches[1]), ...array_filter($matches[2])]);
    sort($names);

    return $names;
}

/**
 * The dotted keys of a translation file, without the custom messages and attribute names of the validation file.
 *
 * @param  array<string, mixed>  $lines
 * @return list<string>
 */
function translationKeys(array $lines, string $prefix = ''): array
{
    $keys = [];

    foreach ($lines as $key => $value) {
        if ($prefix === '' && in_array($key, ['custom', 'attributes'], true)) {
            continue;
        }

        $path = $prefix === '' ? (string) $key : "{$prefix}.{$key}";

        array_push($keys, ...(is_array($value) ? translationKeys($value, $path) : [$path]));
    }

    sort($keys);

    return $keys;
}

test('it has a dictionary for every locale with the same keys', function () {
    $keys = array_map(fn (Locale $locale): array => array_keys(dictionaryByBaseKey($locale->value)), Locale::cases());

    expect($keys)->not->toBeEmpty();

    foreach ($keys as $localeKeys) {
        expect($localeKeys)->toEqualCanonicalizing($keys[0]);
    }
});

test('it has no empty translation in the dictionaries', function (string $locale) {
    $empty = array_keys(array_filter(dictionaryOf($locale), fn (mixed $text): bool => ! is_string($text) || trim($text) === ''));

    expect($empty)->toBe([]);
})->with(Locale::values());

test('it uses the same placeholders in every language of a translation', function () {
    $dictionaries = array_map(fn (Locale $locale): array => dictionaryByBaseKey($locale->value), Locale::cases());

    foreach ($dictionaries[0] as $key => $forms) {
        $expected = placeholdersOf(implode(' ', $forms));

        foreach ($dictionaries as $dictionary) {
            expect(placeholdersOf(implode(' ', $dictionary[$key] ?? [])))->toBe($expected, "Placeholders of \"{$key}\" differ.");
        }
    }
});

test('it has the plural forms every language needs', function (string $locale) {
    $incomplete = [];

    foreach (dictionaryByBaseKey($locale) as $key => $forms) {
        if (array_key_exists('value', $forms)) {
            continue;
        }

        if (array_diff(REQUIRED_PLURAL_FORMS[$locale], array_keys($forms)) !== []) {
            $incomplete[] = $key;
        }
    }

    expect($incomplete)->toBe([]);
})->with(Locale::values());

test('it translates the framework messages like the framework defines them', function (string $file) {
    $english = require __DIR__.'/../../vendor/laravel/framework/src/Illuminate/Translation/lang/en/'.$file.'.php';
    $czech = require __DIR__."/../../lang/cs/{$file}.php";

    expect(translationKeys($czech))->toBe(translationKeys($english));
})->with(['auth', 'pagination', 'passwords', 'validation']);

test('it has the same email notification templates in every language', function () {
    $czech = require __DIR__.'/../../lang/cs/email_notifications.php';
    $english = require __DIR__.'/../../lang/en/email_notifications.php';

    expect(translationKeys($czech))->toBe(translationKeys($english));
});
