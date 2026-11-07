<?php

namespace App\Enums;

/**
 * The languages of the application. The value is the Laravel locale and the name of the `lang/{locale}.json` file.
 */
enum Locale: string
{
    case Cs = 'cs';
    case En = 'en';

    /**
     * The locale used for guests and for every user who has not chosen one (`APP_LOCALE`).
     */
    public static function default(): self
    {
        return self::tryFrom((string) config('app.locale')) ?? self::Cs;
    }

    /**
     * The values of all locales.
     *
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $locale): string => $locale->value, self::cases());
    }

    /**
     * The name of the language in the language itself, so it is never translated.
     */
    public function label(): string
    {
        return match ($this) {
            self::Cs => 'Čeština',
            self::En => 'English',
        };
    }
}
