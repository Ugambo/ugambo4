<?php

namespace App\Support;

use App\Enums\DocumentType;
use App\Models\Dispatch;
use App\Models\Document;
use App\Models\DocumentSequence;
use App\Models\Setting;
use Illuminate\Support\Facades\DB;

/**
 * Builds references such as KTIRS/DIRA/MEMO/2027/0001 from the format in Settings.
 * The running number is per directorate, type and year, taken under a row lock.
 * Registry entries (incoming letters, dispatches) use one central series, REG.
 */
final class ReferenceNumber
{
    public const REGISTRY = 'REG';

    public static function assign(Document $document): string
    {
        $dir = $document->type === DocumentType::Incoming
            ? self::REGISTRY
            : ($document->directorate?->abbreviation ?? 'EC');

        return self::make($dir, $document->type->code(),
            fn (string $ref) => Document::withTrashed()->where('reference', $ref)->exists());
    }

    /** Dispatch register number, e.g. KTIRS/REG/DSP/2027/0001. */
    public static function dispatch(): string
    {
        return self::make(self::REGISTRY, 'DSP', fn (string $ref) => Dispatch::where('dispatch_number', $ref)->exists());
    }

    private static function make(string $dir, string $type, callable $taken): string
    {
        $year = now()->format('Y');
        $number = self::next("{$dir}|{$type}|{$year}");

        $padding = (int) Setting::get('reference_seq_padding', 4);
        $reference = strtr((string) Setting::get('reference_format'), [
            '{DIR}' => $dir,
            '{TYPE}' => $type,
            '{YEAR}' => $year,
            '{SEQ}' => str_pad((string) $number, $padding, '0', STR_PAD_LEFT),
        ]);

        // Guard against a format that does not make references unique (e.g. no {DIR})
        while ($taken($reference)) {
            $reference .= '-'.$number;
        }

        return $reference;
    }

    private static function next(string $scope): int
    {
        return DB::transaction(function () use ($scope) {
            DocumentSequence::query()->insertOrIgnore([
                'scope' => $scope, 'last_number' => 0, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $sequence = DocumentSequence::where('scope', $scope)->lockForUpdate()->first();
            $sequence->increment('last_number');

            return $sequence->last_number;
        });
    }
}
