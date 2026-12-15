<?php

namespace App\Services\Records;

use App\Models\Attachment;
use App\Models\Setting;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Process\ExecutableFinder;
use Throwable;
use ZipArchive;

/**
 * Reads the words of an attachment so it can be searched: text PDFs with
 * pdftotext, Word files (.docx) and plain text directly, and scans (image
 * PDFs, photos) by OCR with Tesseract when the server has it. Programs are
 * run without a shell, with fixed arguments, and with a time limit.
 */
class TextExtractor
{
    public const MAX_CHARS = 500_000;

    private const DOCX = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';

    private const IMAGES = ['image/png', 'image/jpeg', 'image/tiff', 'image/bmp', 'image/webp'];

    public static function enabled(): bool
    {
        return (bool) (int) Setting::get('scan_text_enabled', '1');
    }

    public static function supports(?string $mime): bool
    {
        return in_array($mime, ['application/pdf', self::DOCX, 'text/plain', 'text/csv'], true) || in_array($mime, self::IMAGES, true);
    }

    /** Whether scans can be read: Tesseract (and pdftoppm, for scanned PDFs) are installed. */
    public static function ocrAvailable(): bool
    {
        return self::binary('tesseract') !== null;
    }

    public static function pdfAvailable(): bool
    {
        return self::binary('pdftotext') !== null;
    }

    /** The full path of a configured program, or null when it is not installed. */
    public static function binary(string $name): ?string
    {
        $configured = (string) config("eoffice.{$name}_binary", $name);
        if ($configured === '') {
            return null;
        }
        if (str_contains($configured, '/')) {
            return is_file($configured) && is_executable($configured) ? $configured : null;
        }

        return (new ExecutableFinder)->find($configured);
    }

    /** Reads the attachment and saves what was found on it. */
    public function run(Attachment $attachment): void
    {
        try {
            [$status, $method, $text] = $this->extract($attachment);
        } catch (Throwable $e) {
            report($e);
            [$status, $method, $text] = [Attachment::TEXT_FAILED, null, null];
        }

        $attachment->forceFill([
            'text' => $text, 'text_status' => $status, 'text_method' => $method, 'text_extracted_at' => now(),
        ])->saveQuietly();
    }

    /** @return array{0:string,1:?string,2:?string} status, method, text */
    public function extract(Attachment $attachment): array
    {
        if (! self::supports($attachment->mime)) {
            return [Attachment::TEXT_UNSUPPORTED, null, null];
        }

        return $this->withLocalCopy($attachment, function (string $path) use ($attachment) {
            if ($attachment->mime === 'application/pdf') {
                $text = $this->pdfText($path);
                if (self::meaningful($text)) {
                    return $this->found($text, 'pdf');
                }

                // A scanned PDF: pages are pictures
                return self::ocrAvailable() && self::binary('pdftoppm')
                    ? $this->found($this->ocrPdf($path), 'ocr')
                    : [Attachment::TEXT_EMPTY, 'pdf', null];
            }
            if (in_array($attachment->mime, self::IMAGES, true)) {
                return self::ocrAvailable() ? $this->found($this->ocrImage($path), 'ocr') : [Attachment::TEXT_EMPTY, null, null];
            }
            if ($attachment->mime === self::DOCX) {
                return $this->found($this->docxText($path), 'docx');
            }

            return $this->found((string) file_get_contents($path, false, null, 0, self::MAX_CHARS * 2), 'plain');
        });
    }

    /** @return array{0:string,1:?string,2:?string} */
    private function found(?string $text, string $method): array
    {
        $text = self::clean((string) $text);

        return self::meaningful($text) ? [Attachment::TEXT_DONE, $method, $text] : [Attachment::TEXT_EMPTY, $method, null];
    }

    public static function clean(string $text): string
    {
        $text = mb_convert_encoding($text, 'UTF-8', 'UTF-8');
        $text = preg_replace('/[^\P{C}\n\t]+/u', ' ', $text) ?? '';   // control characters
        $text = preg_replace("/[ \t]+/u", ' ', $text) ?? '';
        $text = preg_replace("/\n{3,}/", "\n\n", $text) ?? '';

        return Str::limit(trim($text), self::MAX_CHARS, '');
    }

    /** At least a few real words, not just stray marks from a scan. */
    private static function meaningful(?string $text): bool
    {
        return preg_match_all('/\p{L}{2,}/u', (string) $text) >= 3;
    }

    private function pdfText(string $path): string
    {
        $bin = self::binary('pdftotext');
        if (! $bin) {
            return '';
        }
        $result = Process::timeout(120)->run([$bin, '-layout', '-enc', 'UTF-8', '-q', $path, '-']);

        return $result->successful() ? $result->output() : '';
    }

    private function ocrPdf(string $path): string
    {
        $dir = storage_path('app/tmp/ocr-'.Str::random(16));
        File::ensureDirectoryExists($dir);
        try {
            $pages = (int) Setting::get('ocr_max_pages', 20);
            $render = Process::timeout(300)->run([self::binary('pdftoppm'), '-r', '200', '-gray', '-png', '-f', '1', '-l', (string) $pages, $path, $dir.'/page']);
            if (! $render->successful()) {
                return '';
            }
            $images = collect(File::files($dir))->map->getPathname()->sort(SORT_NATURAL)->values();

            return $images->map(fn (string $image) => $this->ocrImage($image))->filter()->join("\n\n");
        } finally {
            File::deleteDirectory($dir);
        }
    }

    private function ocrImage(string $path): string
    {
        $language = (string) Setting::get('ocr_language', 'eng');
        if (! preg_match('/^[a-z_]{3,}(\+[a-z_]{3,})*$/', $language)) {
            $language = 'eng';
        }
        $result = Process::timeout(180)->run([self::binary('tesseract'), $path, 'stdout', '-l', $language]);

        return $result->successful() ? $result->output() : '';
    }

    private function docxText(string $path): string
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            return '';
        }
        $xml = (string) $zip->getFromName('word/document.xml');
        $zip->close();
        if ($xml === '' || strlen($xml) > 50_000_000) {
            return '';
        }
        // Paragraph and line breaks become new lines, then the markup is dropped
        $xml = preg_replace(['#</w:p>#', '#<w:br[^>]*/>#', '#<w:tab[^>]*/>#'], ["\n", "\n", "\t"], $xml);

        return html_entity_decode(strip_tags((string) $xml), ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    /** Runs $work on a path on this server (copying the file down from another disk first). */
    private function withLocalCopy(Attachment $attachment, callable $work): array
    {
        $disk = Storage::disk($attachment->disk);
        if (! $disk->exists($attachment->path)) {
            return [Attachment::TEXT_FAILED, null, null];
        }
        if ($attachment->disk === 'local') {
            return $work($disk->path($attachment->path));
        }
        $tmp = storage_path('app/tmp/'.Str::random(24));
        File::ensureDirectoryExists(dirname($tmp));
        try {
            file_put_contents($tmp, $disk->get($attachment->path));

            return $work($tmp);
        } finally {
            @unlink($tmp);
        }
    }
}
