<?php

namespace App\Support\Articles;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Article images: every upload is resized and saved as WebP (brief: "automatic
 * resizing and WebP"), and a featured image also gets a 1200 x 630 crop for
 * sharing on social media.
 */
class Images
{
    public const FOLDER = 'uploads/articles';

    /** Widest an image in an article is ever shown; anything bigger is shrunk. */
    public const MAX_WIDTH = 1600;

    /** Saves the upload as WebP and returns its path from the public folder, e.g. uploads/articles/body-x.webp. */
    public static function store(UploadedFile $file, string $prefix, bool $withShareCrop = false): string
    {
        $image = static::open($file);
        $name = static::FOLDER.'/'.$prefix.'-'.Str::lower(Str::random(12)).'.webp';
        File::ensureDirectoryExists(public_path(static::FOLDER));

        static::saveWebp(static::fit($image, self::MAX_WIDTH), public_path($name));

        if ($withShareCrop) {
            static::saveWebp(static::cover($image, 1200, 630), public_path(Str::replaceLast('.webp', '-share.webp', $name)));
        }
        imagedestroy($image);

        return $name;
    }

    /** Deletes an image this class made (and its share crop). Never touches anything else. */
    public static function delete(?string $path): void
    {
        if ($path && Str::startsWith($path, static::FOLDER.'/') && ! Str::contains($path, '..')) {
            File::delete([public_path($path), public_path(Str::replaceLast('.webp', '-share.webp', $path))]);
        }
    }

    private static function open(UploadedFile $file): \GdImage
    {
        $image = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));
        if (! $image) {
            throw new RuntimeException('That file couldn’t be read as an image.');
        }

        // Photos from phones are often stored sideways with a note saying which way is up.
        if (function_exists('exif_read_data') && in_array($file->getMimeType(), ['image/jpeg', 'image/jpg'])) {
            $orientation = @exif_read_data($file->getRealPath())['Orientation'] ?? 1;
            $image = match ((int) $orientation) {
                3 => imagerotate($image, 180, 0),
                6 => imagerotate($image, -90, 0),
                8 => imagerotate($image, 90, 0),
                default => $image,
            };
        }

        return $image;
    }

    private static function fit(\GdImage $image, int $maxWidth): \GdImage
    {
        $width = imagesx($image);

        return $width <= $maxWidth ? $image : imagescale($image, $maxWidth, (int) round(imagesy($image) * $maxWidth / $width));
    }

    /** Scale to fill the box, then cut off the overhang evenly from both sides. */
    private static function cover(\GdImage $image, int $width, int $height): \GdImage
    {
        [$w, $h] = [imagesx($image), imagesy($image)];
        $scale = max($width / $w, $height / $h);
        [$cropW, $cropH] = [(int) round($width / $scale), (int) round($height / $scale)];

        $out = imagecreatetruecolor($width, $height);
        imagecopyresampled($out, $image, 0, 0, (int) (($w - $cropW) / 2), (int) (($h - $cropH) / 2), $width, $height, $cropW, $cropH);

        return $out;
    }

    private static function saveWebp(\GdImage $image, string $path): void
    {
        imagepalettetotruecolor($image);
        imagealphablending($image, true);
        imagesavealpha($image, true);
        imagewebp($image, $path, 82);
    }
}
