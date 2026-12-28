<?php

namespace App;

/**
 * Adds a version to the links of the own CSS and JavaScript files. After an update the links are new,
 * so no browser and no service worker can combine a new page with old files.
 */
class Assets
{
    /**
     * Runs for every Blade template before it is compiled: href="/css/a.css" becomes href="/css/a.css?v=..."
     */
    public static function addVersions(string $template): string
    {
        return preg_replace(
            '~\b(href|src)="(/?(?:css|js|plugins)/[^"?{}\']+\.(?:css|js))"~',
            '$1="$2?v={{\App\Assets::version(\'$2\')}}"',
            $template
        );
    }

    public static function version(string $path): int
    {
        return (int) @filemtime(public_path($path));
    }
}
