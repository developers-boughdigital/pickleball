<?php

// System Settings overrides these.
return [
    // "inside": Articles in the main dashboard's menu. "separate": its own dashboard at /{path}.
    'mode' => env('STUDIO_MODE', 'inside'),

    // The separate dashboard's address, e.g. "studio" for https://example.com/studio.
    'path' => env('STUDIO_PATH', 'studio'),

    // Roles that can open the separate dashboard, as a JSON list. The Platform admin always can.
    'roles' => env('STUDIO_ROLES'),

    // Public URLs: /{section}, /{section}/{category}, /{section}/{folder}/{slug}.
    'public' => [
        'section' => env('ARTICLES_SECTION', 'university'),
        'folder' => env('ARTICLES_FOLDER', 'articles'),
        // Earlier addresses as a JSON list of {section, folder}; they redirect (301) to the current ones.
        'history' => null,
    ],
];
