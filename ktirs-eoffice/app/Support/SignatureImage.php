<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Turns an uploaded photo/scan or a drawn signature into a clean, transparent
 * PNG: re-encoded (so nothing but pixels survives), scaled to at most 600×240,
 * and with a near-white paper background made transparent.
 */
final class SignatureImage
{
    public const MAX_WIDTH = 600;

    public const MAX_HEIGHT = 240;

    public static function fromUpload(UploadedFile $file): string
    {
        return self::normalise((string) file_get_contents($file->getRealPath()), removeWhite: true);
    }

    /** A "data:image/png;base64,..." string from the drawing pad. */
    public static function fromDataUrl(string $dataUrl): string
    {
        if (! preg_match('#^data:image/png;base64,([A-Za-z0-9+/=]+)$#', $dataUrl, $m)) {
            throw ValidationException::withMessages(['signature_data' => 'The drawn signature could not be read. Please try again.']);
        }
        $bytes = base64_decode($m[1], true);
        if ($bytes === false || strlen($bytes) > 2 * 1024 * 1024) {
            throw ValidationException::withMessages(['signature_data' => 'The drawn signature could not be read. Please try again.']);
        }

        return self::normalise($bytes, removeWhite: false);
    }

    /** Saves the PNG as $user's signature (replacing the previous image). */
    public static function storeFor(User $user, string $png): void
    {
        $path = 'signatures/users/'.Str::random(40).'.png';
        Storage::disk('local')->put($path, $png);

        $old = $user->signature_path;
        $user->forceFill(['signature_path' => $path, 'signature_updated_at' => now()])->save();

        // Documents keep their own copy of the image, so the old file is no longer needed
        if ($old && $old !== $path) {
            Storage::disk('local')->delete($old);
        }
    }

    public static function normalise(string $bytes, bool $removeWhite): string
    {
        $info = @getimagesizefromstring($bytes);
        if (! $info || ! in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG], true)) {
            throw ValidationException::withMessages(['signature_file' => 'Upload a PNG or JPG image of your signature.']);
        }
        [$w, $h] = $info;
        if ($w < 60 || $h < 20 || $w > 4000 || $h > 4000) {
            throw ValidationException::withMessages(['signature_file' => 'The image is too small or too large to be a signature.']);
        }

        $src = @imagecreatefromstring($bytes);
        if (! $src) {
            throw ValidationException::withMessages(['signature_file' => 'The image could not be read.']);
        }

        $scale = min(1, self::MAX_WIDTH / $w, self::MAX_HEIGHT / $h);
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));

        $dst = imagecreatetruecolor($nw, $nh);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 255, 255, 255, 127));
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        imagedestroy($src);

        $ink = 0;
        for ($y = 0; $y < $nh; $y++) {
            for ($x = 0; $x < $nw; $x++) {
                $rgba = imagecolorat($dst, $x, $y);
                $a = ($rgba >> 24) & 0x7F;
                $r = ($rgba >> 16) & 0xFF;
                $g = ($rgba >> 8) & 0xFF;
                $b = $rgba & 0xFF;
                if ($removeWhite && $a < 127 && $r > 200 && $g > 200 && $b > 200) {
                    imagesetpixel($dst, $x, $y, imagecolorallocatealpha($dst, 255, 255, 255, 127));
                } elseif ($a < 100) {
                    $ink++;
                }
            }
        }

        if ($ink < 30) {
            imagedestroy($dst);
            throw ValidationException::withMessages([$removeWhite ? 'signature_file' : 'signature_data' => 'No signature could be seen in the image.']);
        }

        ob_start();
        imagepng($dst, null, 6);
        imagedestroy($dst);

        return (string) ob_get_clean();
    }
}
