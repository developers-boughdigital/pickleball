<?php

namespace App\Support\Media;

use App\Support\Articles\Images;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * The square picture of a venue, club or coach: their photo or logo. People crop it in the browser;
 * this makes sure it's square, at most 800px, and WebP, then hands it to MediaStorage.
 */
class ListingPhotos extends Images
{
    public const SIZE = 800;

    /** The most System Settings allows: past this, pictures look visibly broken. */
    public const MAX_COMPRESSION = 80;

    /** 0 to 80: how much Image storage says to compress. */
    public static function compression(): int
    {
        return max(0, min(self::MAX_COMPRESSION, (int) config('media.compression')));
    }

    /** WebP quality for imagewebp(): lossless at 0%, else 100 minus the compression. */
    public static function quality(): int
    {
        return static::compression() === 0 ? IMG_WEBP_LOSSLESS : 100 - static::compression();
    }

    /** Kind => its folder under the storage folder. */
    public const KINDS = ['venue' => 'venues', 'club' => 'clubs', 'coach' => 'coaches'];

    /** The upload rule, the same wherever a picture is added. */
    public const RULES = ['required', 'image', 'mimes:png,jpg,jpeg,webp', 'max:8192'];

    /** Saves the new picture, then removes the one it replaces. Returns the new picture's address. */
    public static function replace(Model $listing, UploadedFile $file, string $kind): string
    {
        $old = $listing->photo;
        $listing->forceFill(['photo' => static::save($file, $kind)])->save();
        MediaStorage::delete($old);

        return MediaStorage::url($listing->photo);
    }

    public static function remove(Model $listing): void
    {
        MediaStorage::delete($listing->photo);
        $listing->forceFill(['photo' => null])->save();
    }

    public static function save(UploadedFile $file, string $kind): string
    {
        $image = static::open($file);
        [$w, $h] = [imagesx($image), imagesy($image)];
        $side = min(self::SIZE, $w, $h);

        // The middle square, kept see-through where a logo is.
        $square = imagecreatetruecolor($side, $side);
        imagealphablending($square, false);
        imagesavealpha($square, true);
        imagefill($square, 0, 0, imagecolorallocatealpha($square, 0, 0, 0, 127));
        $crop = min($w, $h);
        imagecopyresampled($square, $image, 0, 0, intdiv($w - $crop, 2), intdiv($h - $crop, 2), $side, $side, $crop, $crop);
        imagedestroy($image);

        ob_start();
        imagewebp($square, null, static::quality());
        $bytes = (string) ob_get_clean();
        imagedestroy($square);
        if ($bytes === '') {
            throw new RuntimeException('That picture couldn’t be saved. Try a JPG or PNG.');
        }

        return MediaStorage::put(self::KINDS[$kind].'/'.$kind.'-'.Str::lower(Str::random(12)).'.webp', $bytes, 'image/webp');
    }
}
