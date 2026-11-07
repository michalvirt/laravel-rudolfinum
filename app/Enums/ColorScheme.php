<?php

namespace App\Enums;

enum ColorScheme: string
{
    /**
     * The session key holding the light or dark choice the user made with the toggle in the navigation.
     */
    public const string SESSION_KEY = 'color_scheme';

    case Light = 'light';
    case Dark = 'dark';
    case System = 'system';

    /**
     * The schemes the toggle in the navigation can switch to (the system scheme is only a saved preference).
     *
     * @return list<self>
     */
    public static function toggleable(): array
    {
        return [self::Light, self::Dark];
    }
}
