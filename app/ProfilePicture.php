<?php

namespace App;

use Illuminate\Support\Facades\Storage;

/**
 * The voluntary picture of a user: one small square JPEG per user. The browser turns every photo into a small JPEG
 * before sending it (public/js/profile-picture.js), nothing else is accepted.
 */
class ProfilePicture
{
    const DISK = 'profile-pictures';
    const SIZE = 256;
    const MAX_UPLOAD_SIZE = 512; //width and height
    const MAX_KILOBYTES = 300;
    const MAX_SCANS = 20;
    const MAX_UPLOADS_PER_HOUR = 10;

    /** The uploaded file as a new JPEG without any other content of the file, null if it cannot be used. */
    public static function encode($upload)
    {
        $size = self::uploadSize($upload);
        //a JPEG can repeat parts of the picture (scans) thousands of times, which would keep the server busy
        $image = $size && substr_count($upload, "\xff\xda") <= self::MAX_SCANS ? @imagecreatefromstring($upload) : false;
        if (!$image) {
            return null;
        }

        $picture = imagecreatetruecolor(self::SIZE, self::SIZE);
        imagecopyresampled($picture, $image, 0, 0, 0, 0, self::SIZE, self::SIZE, $size, $size);
        ob_start();
        imagejpeg($picture, null, 80);
        return ob_get_clean();
    }

    /**
     * Width and height of a square JPEG, null if the file is anything else or too large. Checked before the picture is
     * opened, because a small file can contain a huge picture. Not with getimagesize: a manipulated file can show it
     * another size than the one that is opened later. So everything unusual before the size is refused.
     */
    private static function uploadSize($jpeg)
    {
        if (!str_starts_with($jpeg, "\xff\xd8")) {
            return null;
        }
        for ($position = 2; strlen($head = substr($jpeg, $position, 9)) == 9; $position += 2 + $length) {
            ['start' => $start, 'marker' => $marker, 'length' => $length, 'height' => $height, 'width' => $width]
                = unpack('Cstart/Cmarker/nlength/Cbits/nheight/nwidth', $head);
            if ($start != 0xff || $length < 2) {
                return null;
            }
            if (in_array($marker, [0xc0, 0xc1, 0xc2])) {
                return $width == $height && $width > 0 && $width <= self::MAX_UPLOAD_SIZE ? $width : null;
            }
            //only tables, comments and data of applications may come before the size
            if (!in_array($marker, [0xc4, 0xdb, 0xdd, 0xfe]) && ($marker < 0xe0 || $marker > 0xef)) {
                return null;
            }
        }
        return null;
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
