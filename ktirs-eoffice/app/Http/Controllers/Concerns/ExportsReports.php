<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Setting;
use App\Models\User;
use App\Services\DocumentPdfService;
use App\Support\CsvReader;
use Barryvdh\DomPDF\Facade\Pdf;
use Symfony\Component\HttpFoundation\Response;

/**
 * Exports a report built as ['title', 'intro', 'tables' => [['title', 'columns', 'rows', 'foot', 'note']]]
 * to Excel (CSV) or a landscape PDF. A cell may be ['text' => …, 'url' => …].
 */
trait ExportsReports
{
    protected function reportCsv(string $filename, array $result, string $subtitle): Response
    {
        return response()->streamDownload(function () use ($result, $subtitle) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [CsvReader::safe($result['title'])]);
            fputcsv($out, [CsvReader::safe($subtitle)]);
            foreach ($result['tables'] as $table) {
                fputcsv($out, []);
                fputcsv($out, [CsvReader::safe($table['title'])]);
                fputcsv($out, array_map(fn ($c) => CsvReader::safe($c[0]), $table['columns']));
                foreach ($table['rows'] as $row) {
                    fputcsv($out, array_map(fn ($cell) => CsvReader::safe(is_array($cell) ? $cell['text'] : $cell), $row));
                }
                if (! empty($table['foot'])) {
                    fputcsv($out, array_map(fn ($cell) => CsvReader::safe($cell), $table['foot']));
                }
            }
            fclose($out);
        }, $filename.'-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    protected function reportPdf(string $filename, array $result, string $subtitle, User $user): Response
    {
        return Pdf::loadView('pdf.report', [
            'result' => $result,
            'subtitle' => $subtitle,
            'org' => ['name' => Setting::get('org_name'), 'short' => Setting::get('org_short_name')],
            'logo' => app(DocumentPdfService::class)->logoDataUri(),
            'printedBy' => $user,
        ])->setPaper('a4', 'landscape')->setOption(['isRemoteEnabled' => false])
            ->download($filename.'-'.now()->format('Y-m-d').'.pdf');
    }
}
