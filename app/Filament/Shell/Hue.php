<?php

declare(strict_types=1);

namespace App\Filament\Shell;

use App\Domain\Access\ScreenKey;
use App\Domain\Access\Screens;

/**
 * A screen's icon colour: one of the ten hues of the theme (--ae-hue-<name>).
 * It follows the screen's place among all the screens of its module group, so
 * it is the same for every user and page, and neighbours never share one. A
 * screen added in the middle of a group moves the colours of those after it.
 */
final class Hue
{
    /** @var list<string> */
    public const NAMES = ['teal', 'orange', 'violet', 'green', 'pink', 'blue', 'amber', 'indigo', 'red', 'purple'];

    /** The screen's position among all the screens of its module group (Screens::of, before any right or switch), through NAMES. */
    public static function of(ScreenKey $key): string
    {
        $position = (int) array_search($key, Screens::of($key->modul()), true);

        return self::NAMES[$position % count(self::NAMES)];
    }
}
