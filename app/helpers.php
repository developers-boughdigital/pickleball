<?php

use App\Models\PageText;

if (! function_exists('page_text')) {
    /** Wording that can be changed in Content > Pages, e.g. page_text('home.title'). */
    function page_text(string $key): string
    {
        return PageText::get($key);
    }
}
