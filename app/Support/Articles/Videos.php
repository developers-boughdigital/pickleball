<?php

namespace App\Support\Articles;

use App\Models\Article;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/** Video files uploaded with a video article. Kept as uploaded: no transcoding on shared hosting. */
class Videos
{
    /** Our own ceiling, whatever the server allows: 1 GB. */
    public const CEILING_KB = 1024 * 1024;

    public static function store(UploadedFile $file): string
    {
        $extension = strtolower($file->getClientOriginalExtension());
        $extension = array_key_exists($extension, Article::VIDEO_FILES) ? $extension : 'mp4';
        $folder = Article::VIDEO_FOLDER.'/'.now()->format('Y/m');
        $name = Str::limit(Str::slug(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)), 60, '').'-'.Str::lower(Str::random(8)).'.'.$extension;

        File::ensureDirectoryExists(public_path($folder));
        $file->move(public_path($folder), ltrim($name, '-'));

        return $folder.'/'.ltrim($name, '-');
    }

    /** Only ever deletes from the videos folder. */
    public static function delete(?string $path): void
    {
        if ($path && str_starts_with($path, Article::VIDEO_FOLDER.'/') && ! str_contains($path, '..')) {
            File::delete(public_path($path));
        }
    }

    /** The biggest file this server takes, in KB: PHP's upload and post limits, and our own. */
    public static function maxKb(): int
    {
        $limits = array_filter([static::iniKb('upload_max_filesize'), static::iniKb('post_max_size')]);

        return min([self::CEILING_KB, ...$limits]);
    }

    public static function maxLabel(): string
    {
        $kb = static::maxKb();

        return $kb >= 1024 * 1024 ? round($kb / 1024 / 1024, 1).' GB' : round($kb / 1024).' MB';
    }

    /** "64M" style php.ini sizes, in KB. 0 means no limit. */
    private static function iniKb(string $key): int
    {
        $value = trim((string) ini_get($key));
        if ($value === '' || $value === '0' || $value === '-1') {
            return 0;
        }
        $number = (float) $value;

        return (int) match (strtolower(substr($value, -1))) {
            'g' => $number * 1024 * 1024,
            'm' => $number * 1024,
            'k' => $number,
            default => $number / 1024,
        };
    }
}
