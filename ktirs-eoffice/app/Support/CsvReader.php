<?php

namespace App\Support;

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

    /** Neutralises spreadsheet formulas in exported cells (CSV injection). */
    public static function safe(mixed $value): string
    {
        $value = (string) $value;

        return $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$value : $value;
    }
}
