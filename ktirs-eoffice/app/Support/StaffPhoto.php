<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * A staff photo as kept on the record: re-encoded as JPEG (which strips metadata and anything hidden in the file),
 * at most 600 px on the longer side, on the private disk. Used by the HR screen and the old-system import.
 */
final class StaffPhoto
{
    /** Stores the image and returns its path on the private disk, or null if the bytes are not an image. */
    public static function store(string $bytes): ?string
    {
        $image = @imagecreatefromstring($bytes);
        if (! $image) {
            return null;
        }
        $w = imagesx($image);
        $h = imagesy($image);
        $scale = min(1, 600 / max($w, $h));
        $out = imagecreatetruecolor((int) round($w * $scale), (int) round($h * $scale));
        imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
        imagecopyresampled($out, $image, 0, 0, 0, 0, imagesx($out), imagesy($out), $w, $h);
        ob_start();
        imagejpeg($out, null, 85);
        $jpeg = (string) ob_get_clean();
        imagedestroy($image);
        imagedestroy($out);

        $path = 'staff-photos/'.Str::random(40).'.jpg';
        Storage::disk('local')->put($path, $jpeg);

        return $path;
    }
}
