<?php

namespace App;

use Illuminate\Support\Facades\Storage;

/** The voluntary picture of a user: one small square JPEG per user, the uploaded file itself is never kept. */
class ProfilePicture
{
    const DISK = 'profile-pictures';
    const SIZE = 256;
    const MAX_KILOBYTES = 2048;
    const MAX_UPLOADS_PER_HOUR = 10;

    /**
     * Allowed formats with the highest number of pixels. While reading, GD needs 4 bytes per pixel for JPEG and 8 for
     * the others, so at most 64 MB. A small file can contain a huge picture, therefore this is checked before reading.
     */
    const MAX_PIXELS = [
        IMAGETYPE_JPEG => 16000000,
        IMAGETYPE_PNG => 8000000,
        IMAGETYPE_WEBP => 8000000,
    ];

    /** Why the file cannot be used, null if it can. Reads only the header. */
    public static function problem($path)
    {
        [$width, $height, $type] = @getimagesize($path) ?: [0, 0, null];
        if (!isset(self::MAX_PIXELS[$type]) || $width < 1 || $height < 1 || ($type == IMAGETYPE_WEBP && !(imagetypes() & IMG_WEBP))) {
            return 'Bitte wähle ein Bild im Format JPEG, PNG oder WebP.';
        }
        if ($width * $height > self::MAX_PIXELS[$type]) {
            return 'Das Bild hat zu viele Pixel. Erlaubt sind ' . self::MAX_PIXELS[$type] / 1000000 . ' Megapixel.';
        }
        return null;
    }

    /** The middle of the picture as a new JPEG without any other content of the file, null if it is damaged. */
    public static function encode($path)
    {
        [$width, $height, $type] = getimagesize($path);
        $image = match ($type) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($path),
            IMAGETYPE_PNG => @imagecreatefrompng($path),
            IMAGETYPE_WEBP => @imagecreatefromwebp($path),
        };
        if (!$image) {
            return null;
        }

        $square = imagecreatetruecolor(self::SIZE, self::SIZE);
        imagefill($square, 0, 0, imagecolorallocate($square, 255, 255, 255));
        $side = min($width, $height);
        imagecopyresampled($square, $image, 0, 0, intdiv($width - $side, 2), intdiv($height - $side, 2), self::SIZE, self::SIZE, $side, $side);

        ob_start();
        imagejpeg(self::turnUpright($square, $path, $type), null, 80);
        return ob_get_clean();
    }

    /** Phones store how the camera was held. The browser already considers this, here it is only for the original file. */
    private static function turnUpright($image, $path, $type)
    {
        $exif = $type == IMAGETYPE_JPEG && function_exists('exif_read_data') ? @exif_read_data($path) : false;
        $orientation = $exif['Orientation'] ?? 1;

        $angle = [3 => 180, 5 => -90, 6 => -90, 7 => 90, 8 => 90][$orientation] ?? 0;
        if ($angle) {
            $image = imagerotate($image, $angle, 0);
        }
        if (in_array($orientation, [2, 4, 5, 7])) {
            imageflip($image, $orientation == 4 ? IMG_FLIP_VERTICAL : IMG_FLIP_HORIZONTAL);
        }
        return $image;
    }

    /** The file name depends only on the user, so a new picture always replaces the old one. */
    public static function store(User $user, $jpeg)
    {
        Storage::disk(self::DISK)->put(self::fileName($user), $jpeg);
    }

    public static function read(User $user)
    {
        $disk = Storage::disk(self::DISK);
        return $disk->exists(self::fileName($user)) ? $disk->get(self::fileName($user)) : null;
    }

    public static function delete(User $user)
    {
        Storage::disk(self::DISK)->delete(self::fileName($user));
    }

    private static function fileName(User $user)
    {
        return $user->id . '.jpg';
    }
}
