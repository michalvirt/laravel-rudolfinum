<?php

namespace App\Enums;

/**
 * Where the icon is placed in the application name in the navigation: before it, after it, or between its words
 * (the name is split at the space closest to its middle, a single word name gets the icon at the end).
 */
enum AppIconPosition: string
{
    case Start = 'start';
    case Middle = 'middle';
    case End = 'end';
}
