<?php

namespace App\Support;

use App\Models\Attachment;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Upload rules and private storage for attachments. Files are checked by their
 * real content type (not just the name), limited by the size set in Settings,
 * stored under a random name in storage/app/private, and fingerprinted (SHA-256).
 */
final class Attachments
{
    public const MAX_FILES = 10;

    /** @return string[] */
    public static function extensions(): array
    {
        return array_values(array_filter(array_map('trim', explode(',', strtolower((string) Setting::get('allowed_extensions'))))));
    }

    public static function maxKilobytes(): int
    {
        return (int) Setting::get('max_upload_mb', 10) * 1024;
    }

    /** Validation rules for an "attachments" array field. */
    public static function rules(string $field = 'attachments'): array
    {
        return [
            $field => ['nullable', 'array', 'max:'.self::MAX_FILES],
            $field.'.*' => ['file', 'max:'.self::maxKilobytes(), 'mimes:'.implode(',', self::extensions())],
        ];
    }

    public static function messages(string $field = 'attachments'): array
    {
        return [
            $field.'.*.mimes' => 'Each attachment must be one of: '.implode(', ', self::extensions()).'.',
            $field.'.*.max' => 'Each attachment may be at most '.Setting::get('max_upload_mb').' MB.',
            $field.'.max' => 'Attach at most '.self::MAX_FILES.' files at a time.',
        ];
    }

    public static function store(UploadedFile $file, Model $owner, User $by, ?string $category = null): Attachment
    {
        $extension = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension());
        $path = $file->storeAs('documents/'.now()->format('Y/m'), Str::random(40).'.'.$extension, 'local');

        return $owner->attachments()->create([
            'disk' => 'local',
            'path' => $path,
            'original_name' => Str::limit(basename($file->getClientOriginalName()), 200, ''),
            'mime' => $file->getMimeType() ?: 'application/octet-stream',
            'size' => $file->getSize(),
            'sha256' => hash_file('sha256', $file->getRealPath()),
            'uploaded_by' => $by->id,
            'category' => $category,
        ]);
    }

    /** @param UploadedFile[]|null $files */
    public static function storeMany(?array $files, Model $owner, User $by, ?string $category = null): void
    {
        foreach ($files ?? [] as $file) {
            self::store($file, $owner, $by, $category);
        }
    }

    /** Stores generated content (e.g. photographed pages combined into one PDF). */
    public static function storeBytes(string $bytes, string $name, string $mime, Model $owner, User $by, ?string $category = null): Attachment
    {
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION) ?: 'bin');
        $path = 'documents/'.now()->format('Y/m').'/'.Str::random(40).'.'.$extension;
        Storage::disk('local')->put($path, $bytes);

        return $owner->attachments()->create([
            'disk' => 'local',
            'path' => $path,
            'original_name' => Str::limit(str_replace(['/', '\\'], '-', $name), 200, ''), // e.g. a reference KTIRS/DIRA/OUT/…
            'mime' => $mime,
            'size' => strlen($bytes),
            'sha256' => hash('sha256', $bytes),
            'uploaded_by' => $by->id,
            'category' => $category,
        ]);
    }
}
