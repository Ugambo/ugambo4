<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Organisation\StructureImporter;
use App\Support\CsvReader;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Loading the organisation structure from Excel (CSV), and downloading it. */
class StructureImportController extends Controller
{
    private const MAX_ROWS = 2000;

    public function __construct(private StructureImporter $importer) {}

    public function create(): View
    {
        return view('admin.structure.import', ['levels' => StructureImporter::LEVELS]);
    }

    /** The current structure in the import format: edit it in Excel and upload it again. */
    public function export(Request $request): StreamedResponse
    {
        activity('admin')->causedBy($request->user())->event('export')->log('Downloaded the organisation structure');

        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, StructureImporter::COLUMNS);
            foreach ($this->importer->export() as $row) {
                fputcsv($out, array_map([CsvReader::class, 'safe'], $row));
            }
            fclose($out);
        }, 'ktirs-structure-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv']);
    }

    public function store(Request $request): RedirectResponse|View
    {
        $request->validate([
            'file' => ['required', 'file', 'max:2048', 'mimes:csv,txt', 'mimetypes:text/csv,text/plain,application/csv,application/vnd.ms-excel'],
        ]);
        [$rows, $headerError] = CsvReader::read($request->file('file')->getRealPath(), ['level', 'code', 'name'], self::MAX_ROWS);
        if ($headerError) {
            return back()->withErrors(['file' => $headerError]);
        }
        if (! $rows) {
            return back()->withErrors(['file' => 'The file has no data rows.']);
        }
        if (count($rows) > self::MAX_ROWS) {
            return back()->withErrors(['file' => 'Import at most '.self::MAX_ROWS.' rows per file.']);
        }

        try {
            $result = $this->importer->import($rows, $request->user());
        } catch (\RuntimeException $e) {
            return back()->withErrors(['file' => $e->getMessage().' Nothing was imported.']);
        }
        if ($result['errors']) {
            return view('hr.import.errors', ['errors_by_line' => $result['errors'], 'total' => count($rows), 'back' => route('admin.structure.import')]);
        }

        return redirect()->route('organisation')->with('status', "Structure imported: {$result['created']} added, {$result['updated']} updated.");
    }
}
