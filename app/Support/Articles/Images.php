<?php

namespace App\Support\Articles;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;

/** Uploads are resized and saved as WebP. Featured images also get a 1200x630 share crop. */
class Images
{
    public const FOLDER = 'uploads/articles';

    /** Widest an article image is ever shown. */
    public const MAX_WIDTH = 1600;

    /** Returns the path relative to public/. */
    public static function store(UploadedFile $file, string $prefix, bool $withShareCrop = false): string
    {
        return static::keep(static::open($file), $prefix, $withShareCrop);
    }

    /** The same, for an image that arrives as bytes: one Gemini drew, or a photo we fetched. */
    public static function storeBytes(string $bytes, string $prefix, bool $withShareCrop = false): string
    {
        $image = @imagecreatefromstring($bytes);
        if (! $image) {
            throw new RuntimeException('That image couldn’t be read.');
        }

        return static::keep($image, $prefix, $withShareCrop);
    }

    /**
     * A picture for an email: Outlook can't show WebP, so it's saved as JPEG, or PNG when it has
     * see-through parts (a logo). Emails are at most 600px wide; 1200 keeps it sharp on phones.
     */
    public static function storeForEmail(UploadedFile $file): string
    {
        $image = static::fit(static::open($file), 1200);
        $clear = static::hasClearParts($image);
        $name = 'uploads/email/'.Str::lower(Str::random(12)).($clear ? '.png' : '.jpg');
        File::ensureDirectoryExists(public_path('uploads/email'));

        imagepalettetotruecolor($image);
        if ($clear) {
            imagesavealpha($image, true);
            imagepng($image, public_path($name), 7);
        } else {
            imagejpeg($image, public_path($name), 85);
        }
        imagedestroy($image);

        return $name;
    }

    /** Looks at a grid of points rather than every pixel: enough to spot a transparent background. */
    private static function hasClearParts(\GdImage $image): bool
    {
        if (! imageistruecolor($image)) {
            return imagecolortransparent($image) >= 0;
        }

        [$w, $h] = [imagesx($image), imagesy($image)];
        for ($x = 0; $x < $w; $x += max(1, intdiv($w, 24))) {
            for ($y = 0; $y < $h; $y += max(1, intdiv($h, 24))) {
                if ((imagecolorat($image, $x, $y) >> 24) > 0) {
                    return true;
                }
            }
        }

        return false;
    }

    /** True for a featured image this class saved, so a path sent back by the editor can be trusted. */
    public static function isOurs(?string $path, string $prefix): bool
    {
        return $path !== null && preg_match('#^'.preg_quote(static::FOLDER, '#').'/'.preg_quote($prefix, '#').'-[a-z0-9]{12}\.webp$#', $path) === 1
            && File::exists(public_path($path));
    }

    private static function keep(\GdImage $image, string $prefix, bool $withShareCrop): string
    {
        $name = static::FOLDER.'/'.$prefix.'-'.Str::lower(Str::random(12)).'.webp';
        File::ensureDirectoryExists(public_path(static::FOLDER));

        static::saveWebp(static::fit($image, self::MAX_WIDTH), public_path($name));

        if ($withShareCrop) {
            static::saveWebp(static::cover($image, 1200, 630), public_path(Str::replaceLast('.webp', '-share.webp', $name)));
        }
        imagedestroy($image);

        return $name;
    }

    /** Only ever deletes files this class made, plus their share crop. */
    public static function delete(?string $path): void
    {
        if ($path && Str::startsWith($path, static::FOLDER.'/') && ! Str::contains($path, '..')) {
            File::delete([public_path($path), public_path(Str::replaceLast('.webp', '-share.webp', $path))]);
        }
    }

    protected static function open(UploadedFile $file): \GdImage
    {
        $image = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));
        if (! $image) {
            throw new RuntimeException('That file couldn’t be read as an image.');
        }

        // Phone photos are often stored sideways with an EXIF orientation flag.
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
