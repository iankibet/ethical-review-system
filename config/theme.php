<?php

// Brand colours for the SPA. Injected into app.blade.php as CSS variables
// (--sh-primary / --sh-secondary); every shade, both colour modes, the
// sh-tailwind components and swal dialogs derive from them. Changing a value
// needs `php artisan config:clear` (or a deploy), not a frontend rebuild.
//
// In .env, QUOTE hex values: THEME_PRIMARY="#e11d48". Unquoted, "#..." is read
// as a comment and the value is empty. Also accepted: "e11d48" (no #) and CSS
// colour names (THEME_PRIMARY=red). Anything invalid falls back to the default.

use App\Support\BrandColor;

return [
    'primary' => BrandColor::normalize(env('THEME_PRIMARY'), '#0b8265'),
    'secondary' => BrandColor::normalize(env('THEME_SECONDARY'), '#d97706'),

    // Text/icon colour drawn on top of each brand colour. Use a dark value
    // (e.g. #111827) when the brand colour is very light.
    'on_primary' => BrandColor::normalize(env('THEME_ON_PRIMARY'), '#ffffff'),
    'on_secondary' => BrandColor::normalize(env('THEME_ON_SECONDARY'), '#ffffff'),
];
