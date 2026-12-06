<?php

namespace App\Support;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * Turns photographed pages (e.g. taken with a phone camera at the Registry
 * desk) into one PDF, one page per photo, so a letter is filed as a single
 * scan. Each photo is decoded and re-encoded by GD (which also strips any
 * hidden content), turned upright from its camera orientation, and scaled
 * down to a sensible size for reading and printing.
 */
final class ScanBundler
{
    private const MAX_SIDE = 1800;

    private const QUALITY = 78;

    /** @param UploadedFile[] $images */
    public static function toPdf(array $images, string $title): string
    {
        $pages = [];
        foreach (array_values($images) as $i => $file) {
            $pages[] = 'data:image/jpeg;base64,'.base64_encode(self::cleanJpeg($file, $i + 1));
        }

        return Pdf::loadView('pdf.scan-bundle', ['pages' => $pages, 'title' => $title])
            ->setPaper('a4')
            ->setOption(['isRemoteEnabled' => false, 'dpi' => 150])
            ->output();
    }

    public static function isImage(UploadedFile $file): bool
    {
        return in_array($file->getMimeType(), ['image/jpeg', 'image/png'], true);
    }

    private static function cleanJpeg(UploadedFile $file, int $page): string
    {
        $path = $file->getRealPath();
        $image = @imagecreatefromstring((string) file_get_contents($path));
        if (! $image) {
            throw ValidationException::withMessages(['scans' => "Page {$page} is not a readable JPG or PNG image."]);
        }

        $image = self::upright($image, $path, $file->getMimeType());

        $w = imagesx($image);
        $h = imagesy($image);
        $scale = min(1, self::MAX_SIDE / max($w, $h));
        $out = imagecreatetruecolor(max(1, (int) round($w * $scale)), max(1, (int) round($h * $scale)));
        imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255)); // transparent PNG areas become white paper
        imagecopyresampled($out, $image, 0, 0, 0, 0, imagesx($out), imagesy($out), $w, $h);
        imagedestroy($image);

        ob_start();
        imagejpeg($out, null, self::QUALITY);
        imagedestroy($out);

        return (string) ob_get_clean();
    }

    /** Applies the camera's EXIF orientation, where the PHP exif extension is available. */
    private static function upright(\GdImage $image, string $path, ?string $mime): \GdImage
    {
        if ($mime !== 'image/jpeg' || ! function_exists('exif_read_data')) {
            return $image;
        }
        $orientation = (int) (@exif_read_data($path)['Orientation'] ?? 1);
        $angle = match ($orientation) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };

        return $angle ? (imagerotate($image, $angle, 0) ?: $image) : $image;
    }
}
