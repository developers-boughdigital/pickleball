<?php

namespace App\Support\Coaches;

use App\Support\Articles\Images;

/**
 * Coach photos: resized and saved as WebP like article images, in their own folder.
 * Images refers to its folder through static::FOLDER, so this is all it takes.
 */
class CoachPhotos extends Images
{
    public const FOLDER = 'uploads/coaches';

    public const PREFIX = 'coach';
}
