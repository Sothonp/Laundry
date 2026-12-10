<?php

namespace App\Support;

/** Server-side Lucide icons (see scripts/build-icons.mjs). */
final class Icons
{
    /** @var array<string, string>|null */
    private static ?array $icons = null;

    public static function inner(string $name): string
    {
        self::$icons ??= require resource_path('icons.php');

        return self::$icons[$name] ?? self::$icons['circle-exclamation-point'];
    }
}
