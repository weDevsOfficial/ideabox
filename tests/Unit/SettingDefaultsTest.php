<?php

declare(strict_types=1);

use App\Models\Setting;

it('only uses local default image paths that exist in public/', function () {
    foreach (Setting::definitions() as $group) {
        foreach ($group['settings'] as $key => $definition) {
            $default = $definition['default'] ?? null;

            if (! is_string($default) || ! preg_match('/^\/images\/.+\.(svg|png|jpe?g|webp|gif|ico)$/i', $default)) {
                continue;
            }

            expect(file_exists(dirname(__DIR__, 2).'/public'.$default))
                ->toBeTrue("Default for setting [{$key}] points to missing file {$default}");
        }
    }
});
