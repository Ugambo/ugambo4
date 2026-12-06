<?php

namespace App\Support;

use App\Models\Document;
use App\Models\DocumentSequence;
use App\Models\Setting;
use Illuminate\Support\Facades\DB;

/**
 * Builds references such as KTIRS/DIRA/MEMO/2027/0001 from the format in Settings.
 * The running number is per directorate, type and year, taken under a row lock.
 */
final class ReferenceNumber
{
    public static function assign(Document $document): string
    {
        $dir = $document->directorate?->abbreviation ?? 'EC';
        $type = $document->type->code();
        $year = now()->format('Y');
        $scope = "{$dir}|{$type}|{$year}";

        $number = DB::transaction(function () use ($scope) {
            DocumentSequence::query()->insertOrIgnore([
                'scope' => $scope, 'last_number' => 0, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $sequence = DocumentSequence::where('scope', $scope)->lockForUpdate()->first();
            $sequence->increment('last_number');

            return $sequence->last_number;
        });

        $padding = (int) Setting::get('reference_seq_padding', 4);
        $reference = strtr((string) Setting::get('reference_format'), [
            '{DIR}' => $dir,
            '{TYPE}' => $type,
            '{YEAR}' => $year,
            '{SEQ}' => str_pad((string) $number, $padding, '0', STR_PAD_LEFT),
        ]);

        // Guard against a format that does not make references unique (e.g. no {DIR})
        while (Document::withTrashed()->where('reference', $reference)->exists()) {
            $reference .= '-'.$number;
        }

        return $reference;
    }
}
