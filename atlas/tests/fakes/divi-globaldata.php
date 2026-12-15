<?php

/**
 * Minimal stand-in for Divi 5's global colour store, for tests only.
 */

declare(strict_types=1);

namespace ET\Builder\Packages\GlobalData;

class GlobalData
{
    /** @var array<string, array<string, mixed>> */
    public static array $colors = [];

    /** @return array<string, array<string, mixed>> */
    public static function get_global_colors(): array
    {
        return self::$colors;
    }

    /** @param array<string, array<string, mixed>> $colors */
    public static function set_global_colors(array $colors): void
    {
        self::$colors = $colors;
    }
}
