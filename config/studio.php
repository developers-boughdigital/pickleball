<?php

/*
 * Where the article studio lives. Usually set by the Platform admin in
 * System Settings › Article studio dashboard, which overrides these.
 */
return [
    // "inside": Articles in the main dashboard's menu. "separate": its own dashboard at /{path}.
    'mode' => env('STUDIO_MODE', 'inside'),

    // The separate dashboard's address, e.g. "studio" for https://example.com/studio.
    'path' => env('STUDIO_PATH', 'studio'),

    // Roles that can open the separate dashboard, as a JSON list. The Platform admin always can.
    'roles' => env('STUDIO_ROLES'),

    // The public pages, whichever dashboard the studio is in. The brief's defaults give
    // /university, /university/{category}, /university/articles/{slug} and /university/authors/{slug}.
    'public' => [
        'section' => env('ARTICLES_SECTION', 'university'),
        'folder' => env('ARTICLES_FOLDER', 'articles'),
        // Earlier addresses as a JSON list of {section, folder}; they redirect (301) to the current ones.
        'history' => null,
    ],
];
