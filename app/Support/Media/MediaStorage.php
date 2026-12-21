<?php

namespace App\Support\Media;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Where uploaded pictures go: a folder in the website's public folder (uploads/ unless System Settings
 * names another), or S3 once its settings have passed the check there.
 *
 * What's kept in the database says where each file is: a path inside the public folder, or the file's
 * full web address on S3. Changing the setting later moves nothing; old pictures keep showing from
 * where they were saved, and new ones go to the new place.
 */
class MediaStorage
{
    /** A folder name: lower-case words, numbers, - and _, separated by /. */
    public const FOLDER_PATTERN = '~^[a-z0-9][a-z0-9_-]*(?:/[a-z0-9][a-z0-9_-]*)*$~';

    /** Folders the site already uses for its own files. */
    public const TAKEN_FOLDERS = ['build', 'images', 'css', 'js', 'vendor', 'storage', 'fonts'];

    public static function usesS3(): bool
    {
        return config('media.driver') === 's3' && S3Client::fromConfig()->ready();
    }

    public static function folder(): string
    {
        $folder = Str::lower(trim((string) config('media.folder'), '/ '));

        return preg_match(self::FOLDER_PATTERN, $folder) && ! in_array(Str::before($folder, '/'), self::TAKEN_FOLDERS, true) ? $folder : 'uploads';
    }

    /** Saves the file under the folder and returns what to keep in the database. */
    public static function put(string $name, string $bytes, string $type): string
    {
        $path = static::folder().'/'.$name;

        if (static::usesS3()) {
            $s3 = S3Client::fromConfig();
            $s3->put($path, $bytes, $type);

            return $s3->url($path);
        }

        File::ensureDirectoryExists(dirname(public_path($path)));
        File::put(public_path($path), $bytes);

        return $path;
    }

    public static function url(?string $stored): ?string
    {
        return match (true) {
            blank($stored) => null,
            Str::startsWith($stored, ['http://', 'https://']) => $stored,
            default => asset($stored),
        };
    }

    /**
     * Deletes a picture this site saved, wherever it went. Anything else (a link to another site,
     * a path the site didn't make) is left alone.
     */
    public static function delete(?string $stored): void
    {
        if (blank($stored) || Str::contains($stored, '..')) {
            return;
        }

        if (Str::startsWith($stored, ['http://', 'https://'])) {
            $s3 = S3Client::fromConfig();
            $key = $s3->ready() ? $s3->keyFor($stored) : null;
            if ($key !== null && static::madeHere($key)) {
                rescue(fn () => $s3->delete($key), report: false);
            }

            return;
        }

        if (static::madeHere($stored)) {
            File::delete(public_path($stored));
        }
    }

    /** venues/venue-x7k2m9q4p1z8.webp and the like, in any folder: the names ListingPhotos gives. */
    private static function madeHere(string $path): bool
    {
        return preg_match('~^(?:[a-z0-9_-]+/)*(?:venues/venue|clubs/club|coaches/coach)-[a-z0-9]{12}\.webp$~', $path) === 1;
    }
}
