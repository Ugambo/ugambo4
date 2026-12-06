<?php

namespace App\Support;

/**
 * Draws a sample "signature" (the person's name in slanted script with a
 * flourish) as a transparent PNG. For DEMO users and tests only; real staff
 * upload or draw their own.
 */
final class DemoSignature
{
    public static function png(string $name): string
    {
        $img = imagecreatetruecolor(360, 110);
        imagealphablending($img, false);
        imagesavealpha($img, true);
        imagefill($img, 0, 0, imagecolorallocatealpha($img, 255, 255, 255, 127));
        imagealphablending($img, true);
        $ink = imagecolorallocate($img, 18, 35, 90);

        $parts = preg_split('/\s+/', trim($name));
        $text = mb_substr($parts[0] ?? 'X', 0, 1).'. '.($parts[count($parts) - 1] ?? '');
        $font = base_path('vendor/dompdf/dompdf/lib/fonts/DejaVuSerif-BoldItalic.ttf');

        if (function_exists('imagettftext') && is_file($font)) {
            imagettftext($img, 30, 6, 18, 72, $ink, $font, $text);
        } else {
            imagestring($img, 5, 20, 40, $text, $ink);
        }

        // Underline flourish
        imagesetthickness($img, 2);
        $prev = null;
        for ($x = 14; $x <= 330; $x += 6) {
            $y = (int) (92 + 6 * sin($x / 28) - ($x / 40));
            if ($prev) {
                imageline($img, $prev[0], $prev[1], $x, $y, $ink);
            }
            $prev = [$x, $y];
        }

        ob_start();
        imagepng($img);
        imagedestroy($img);

        return (string) ob_get_clean();
    }
}
