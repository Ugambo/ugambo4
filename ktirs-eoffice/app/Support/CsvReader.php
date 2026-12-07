<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * Reads a CSV upload into rows keyed by lower-case header names. Handles the
 * byte-order mark Excel adds, skips blank lines and stops past a row limit.
 */
final class CsvReader
{
    /**
     * @param  string[]  $required  columns that must be present
     * @return array{0: array<int, array<string,string>>, 1: ?string} rows, error
     */
    public static function read(string $path, array $required, int $maxRows): array
    {
        $handle = fopen($path, 'r');
        $header = $handle ? fgetcsv($handle) : false;
        if (! $header) {
            $handle && fclose($handle);

            return [[], 'The file is empty.'];
        }
        $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $header[0]);
        $header = array_map(fn ($h) => strtolower(trim((string) $h)), $header);

        $missing = array_diff($required, $header);
        if ($missing) {
            fclose($handle);

            return [[], 'Missing column(s): '.implode(', ', $missing).'. Download the template to see the expected columns.'];
        }

        $rows = [];
        while (($cells = fgetcsv($handle)) !== false) {
            if (count(array_filter($cells, fn ($c) => trim((string) $c) !== '')) === 0) {
                continue;
            }
            $row = [];
            foreach ($header as $i => $column) {
                $row[$column] = trim((string) ($cells[$i] ?? ''));
            }
            $rows[] = $row;
            if (count($rows) > $maxRows) {
                break;
            }
        }
        fclose($handle);

        return [$rows, null];
    }

    /** Neutralises spreadsheet formulas in exported cells (CSV injection); plain numbers such as -1,250.00 are left as they are. */
    public static function safe(mixed $value): string
    {
        $value = (string) $value;
        if ($value === '' || preg_match('/^-?[0-9][0-9,]*(\.[0-9]+)?%?$/', $value)) {
            return $value;
        }

        return in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$value : $value;
    }

    /** A strict date from a CSV cell: YYYY-MM-DD or DD/MM/YYYY, and a real day (no 31/02). */
    public static function date(string $value): ?CarbonImmutable
    {
        $value = trim($value);
        if (preg_match('#^(\d{4})-(\d{1,2})-(\d{1,2})$#', $value, $m)) {
            [$y, $mo, $d] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#', $value, $m)) {
            [$d, $mo, $y] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } else {
            return null;
        }

        return checkdate($mo, $d, $y) ? CarbonImmutable::create($y, $mo, $d) : null;
    }
}
