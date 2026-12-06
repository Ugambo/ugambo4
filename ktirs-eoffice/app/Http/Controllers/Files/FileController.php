<?php

namespace App\Http\Controllers\Files;

use App\Enums\FileCategory;
use App\Enums\FileClassification;
use App\Enums\FileRequestStatus;
use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Directorate;
use App\Models\FileItem;
use App\Models\FileRequest;
use App\Models\OfficeFile;
use App\Models\Setting;
use App\Models\StaffRecord;
use App\Models\User;
use App\Services\DocumentPdfService;
use App\Services\Files\FileService;
use App\Support\CsvReader;
use App\Support\Office;
use App\Support\Roles;
use App\Support\UserOptions;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The file registry: list, open, show and edit files. */
class FileController extends Controller
{
    public function __construct(private FileService $files) {}

    public function index(Request $request): View|StreamedResponse
    {
        $user = $request->user();
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', new Enum(FileCategory::class)],
            'classification' => ['nullable', new Enum(FileClassification::class)],
            'status' => ['nullable', 'in:open,closed'],
            'directorate' => ['nullable', 'string', 'max:10'],
            'where' => ['nullable', 'in:in,out,overdue'],
            'mine' => ['nullable', 'in:with_me,custody'],
        ]);

        $query = OfficeFile::query()->visibleTo($user)->filter($filters)
            ->when(($filters['mine'] ?? null) === 'with_me', fn (Builder $q) => $q->where('holder_id', $user->id))
            ->when(($filters['mine'] ?? null) === 'custody', fn (Builder $q) => $q->where('custodian_id', $user->id))
            ->with('directorate', 'department', 'custodian', 'holder')
            ->withCount('items')
            ->orderBy('file_number');

        if ($request->query('export') === 'csv') {
            return response()->streamDownload(function () use ($query) {
                $out = fopen('php://output', 'w');
                fwrite($out, "\xEF\xBB\xBF");
                fputcsv($out, ['File number', 'Title', 'Category', 'Classification', 'Status', 'Directorate', 'Department', 'Custodian', 'With now', 'Due back', 'Location', 'Folios', 'Tags', 'Opened']);
                $query->chunk(500, function ($rows) use ($out) {
                    foreach ($rows as $f) {
                        fputcsv($out, array_map([CsvReader::class, 'safe'], [
                            $f->file_number, $f->title, $f->category->label(), $f->classification->label(), ucfirst($f->status),
                            $f->directorate?->abbreviation, $f->department?->name, $f->custodian?->name, $f->holder?->name ?? 'Custodian',
                            $f->due_back_on?->toDateString(), $f->location, $f->items_count, $f->tagLine(), $f->opened_on?->toDateString(),
                        ]));
                    }
                });
                fclose($out);
            }, 'file-register-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        // Papers and filed documents matching the search, in files the user may read
        $papers = collect();
        if (! empty($filters['q'])) {
            $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $filters['q']).'%';
            $papers = FileItem::query()
                ->whereHas('file', fn (Builder $f) => $f->readableBy($user))
                ->where(fn (Builder $w) => $w->where('title', 'like', $like)->orWhere('reference', 'like', $like)->orWhere('tags', 'like', $like))
                ->with('file')->latest('item_date')->limit(30)->get();
        }

        $decide = FileRequest::where('status', FileRequestStatus::Pending->value)
            ->whereHas('file', fn (Builder $f) => $user->isFileManager() ? $f : $f->where('custodian_id', $user->id));

        return view('files.index', [
            'files' => $query->paginate(25)->withQueryString(),
            'papers' => $papers,
            'filters' => $filters,
            'directorates' => Directorate::ordered()->get(['id', 'name', 'abbreviation']),
            'stats' => [
                'with_me' => OfficeFile::where('holder_id', $user->id)->count(),
                'decide' => $decide->count(),
                'out' => OfficeFile::visibleTo($user)->whereNotNull('holder_id')->count(),
                'overdue' => OfficeFile::visibleTo($user)->overdue()->count(),
            ],
            'canCreate' => $user->can('create', OfficeFile::class),
        ]);
    }

    public function create(Request $request): View
    {
        $this->authorize('create', OfficeFile::class);

        return view('files.form', $this->formData(new OfficeFile([
            'classification' => 'open', 'category' => 'subject', 'opened_on' => today(),
        ]), $request->user()));
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', OfficeFile::class);
        $user = $request->user();
        $data = $this->validated($request, null);
        // A P.A. opens files only for their own office
        if (! $user->isFileManager() && ! $user->paCovers(isset($data['directorate_id']) ? (int) $data['directorate_id'] : null)) {
            throw ValidationException::withMessages(['directorate_id' => 'You can open files only for directorates in '.Office::label($user->paTo).'.']);
        }

        $file = $this->files->open($data, $request->user());

        return redirect()->route('files.show', $file)->with('status', "File {$file->file_number} opened.");
    }

    public function show(Request $request, OfficeFile $file): View
    {
        $this->authorize('view', $file);
        $user = $request->user();
        $canRead = $user->can('read', $file);

        $file->load('directorate', 'department', 'custodian', 'holder', 'staffRecord', 'creator');
        $items = $canRead
            ? $file->items()->withTrashed()->with('document', 'attachments', 'adder', 'remover')->get()
            : collect();

        $canUpdate = $user->can('update', $file);
        $requests = FileRequest::where('file_id', $file->id)->with('requester', 'decider')->latest('id')
            ->when(! $canUpdate, fn ($q) => $q->where('requested_by', $user->id))->limit(30)->get();

        return view('files.show', [
            'file' => $file,
            'canRead' => $canRead,
            'items' => $items,
            'requests' => $requests,
            'movements' => $file->movements()->with('from', 'to', 'by')->get(),
            'canUpdate' => $canUpdate,
            'canManage' => $user->can('manage', $file),
            'canAddPapers' => $user->can('addPapers', $file),
            'canRequest' => $user->can('request', $file),
            'canReturn' => $user->can('returnFile', $file),
            'myPending' => $requests->first(fn ($r) => $r->requested_by === $user->id && $r->status === FileRequestStatus::Pending),
            'people' => $canUpdate ? UserOptions::active() : [],
            'maxUploadMb' => Setting::get('max_upload_mb'),
        ]);
    }

    public function edit(Request $request, OfficeFile $file): View
    {
        $this->authorize('update', $file);

        return view('files.form', $this->formData($file, $request->user()));
    }

    public function update(Request $request, OfficeFile $file): RedirectResponse
    {
        $this->authorize('update', $file);
        $user = $request->user();
        $data = $this->validated($request, $file);
        $newDir = isset($data['directorate_id']) ? (int) $data['directorate_id'] : null;
        if (! $user->isFileManager() && $newDir !== $file->directorate_id && $user->isPa() && ! $user->paCovers($newDir)) {
            throw ValidationException::withMessages(['directorate_id' => 'You can move files only between directorates in '.Office::label($user->paTo).'.']);
        }

        // Only Registry (or the office P.A.) changes the number or classification; the custodian edits the rest
        if (! $user->can('manage', $file)) {
            unset($data['file_number'], $data['classification']);
        }
        $file->fill(collect($data)->except(['file_number', 'custodian_id'])->all());
        if ($user->can('manage', $file) && ! empty($data['file_number'])) {
            $file->file_number = $data['file_number'];
        }
        $file->save();

        if ($user->can('manage', $file) && ! empty($data['custodian_id']) && (int) $data['custodian_id'] !== $file->custodian_id) {
            $this->files->changeCustodian($file, User::findOrFail($data['custodian_id']), $user, 'Changed on the file details.');
        }

        return redirect()->route('files.show', $file)->with('status', 'File details saved.');
    }

    /** The file's index of folios, for printing and putting on the physical jacket. */
    public function indexPdf(Request $request, OfficeFile $file): Response
    {
        $this->authorize('read', $file);
        $file->load('directorate', 'department', 'custodian');
        $pdfService = app(DocumentPdfService::class);

        activity('files')->causedBy($request->user())->performedOn($file)->event('printed')->log('Printed the file index');

        return Pdf::loadView('pdf.file-index', [
            'file' => $file,
            'items' => $file->items()->withTrashed()->with('document')->get(),
            'org' => ['name' => Setting::get('org_name'), 'address' => Setting::get('org_address')],
            'logo' => $pdfService->logoDataUri(),
            'printedBy' => $request->user(),
        ])->setPaper('a4')->stream(str_replace('/', '-', $file->file_number).'-index.pdf');
    }

    /** Files the user may put a document into, for the file chooser. */
    public function lookup(Request $request): JsonResponse
    {
        $user = $request->user();
        $term = trim((string) $request->query('q', ''));
        $confidential = $request->boolean('confidential');

        $files = OfficeFile::query()->readableBy($user)->where('status', OfficeFile::OPEN)
            ->when($confidential, fn (Builder $q) => $q->where('classification', FileClassification::Confidential->value))
            ->when($term !== '', function (Builder $q) use ($term) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';
                $q->where(fn (Builder $w) => $w->where('file_number', 'like', $like)->orWhere('title', 'like', $like)->orWhere('tags', 'like', $like));
            })
            ->with('directorate')->orderByRaw('CASE WHEN directorate_id = ? THEN 0 ELSE 1 END', [$user->directorate_id ?? 0])
            ->orderBy('file_number')->limit(60)->get()
            ->filter(fn (OfficeFile $f) => $user->can('addDocument', $f))->take(15);

        return response()->json($files->map(fn (OfficeFile $f) => [
            'id' => $f->id,
            'number' => $f->file_number,
            'title' => $f->title,
            'detail' => collect([$f->directorate?->abbreviation, $f->classification->label()])->filter()->join(' · '),
        ])->values());
    }

    private function formData(OfficeFile $file, User $user): array
    {
        $registry = User::active()->permission(Roles::MANAGE_FILES)->orderBy('name')->get();
        $canManage = $file->exists ? $user->can('manage', $file) : $user->isFileManager() || $user->isPa();
        // New files are kept by whoever opens them if they keep files, else by the office P.A.
        $keeper = $user->isFileManager() || $user->isPa() ? $user
            : (Office::pas(Office::principalForDirectorate($user->directorate_id))->first() ?? $registry->first());

        return [
            'file' => $file,
            'categories' => FileCategory::options(),
            'classifications' => FileClassification::cases(),
            'directorates' => Directorate::ordered()->get(['id', 'name', 'abbreviation'])
                ->when(! $user->isFileManager() && $user->isPa(), fn ($c) => $c->filter(fn ($d) => $user->paCovers($d->id) || $d->id === $file->directorate_id)),
            'noDirectorateAllowed' => $user->isFileManager() || ! $user->isPa() || $user->paCovers(null),
            'departments' => Department::orderBy('name')->get(['id', 'name', 'directorate_id']),
            'people' => UserOptions::active(),
            'defaultCustodian' => $file->custodian_id ?? $keeper?->id,
            'canManage' => $canManage,
            'numberFormat' => Setting::get('file_number_format'),
        ];
    }

    private function validated(Request $request, ?OfficeFile $file): array
    {
        $data = $request->validate([
            'file_number' => ['nullable', 'string', 'max:80', 'regex:/^[A-Za-z0-9\/\-\.\s()]+$/',
                Rule::unique('files', 'file_number')->ignore($file?->id)],
            'title' => ['required', 'string', 'max:250'],
            'description' => ['nullable', 'string', 'max:2000'],
            'category' => ['required', new Enum(FileCategory::class)],
            'classification' => [! $file || $request->user()->can('manage', $file) ? 'required' : 'nullable', new Enum(FileClassification::class)],
            'directorate_id' => ['nullable', 'integer', 'exists:directorates,id'],
            'department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')->where('directorate_id', $request->input('directorate_id'))],
            'custodian_id' => [! $file || $request->user()->can('manage', $file) ? 'required' : 'nullable', 'integer', Rule::exists('users', 'id')->where('is_active', true)],
            'location' => ['nullable', 'string', 'max:150'],
            'staff_file_number' => ['nullable', 'string', 'max:40'],
            'tags' => ['nullable', 'string', 'max:500'],
            'opened_on' => ['nullable', 'date', 'before_or_equal:today'],
        ], [
            'file_number.unique' => 'Another file already has this number.',
            'file_number.regex' => 'Use letters, numbers, / - . and spaces only.',
            'department_id.exists' => 'Choose a department of the chosen directorate.',
        ]);

        $data['tags'] = OfficeFile::parseTags($data['tags'] ?? null);
        $data['staff_record_id'] = null;
        if (! empty($data['staff_file_number'])) {
            $staff = StaffRecord::where('file_number', $data['staff_file_number'])->first();
            if (! $staff) {
                throw ValidationException::withMessages(['staff_file_number' => 'No staff record has this file number.']);
            }
            $data['staff_record_id'] = $staff->id;
        }
        unset($data['staff_file_number']);
        if (! $file && empty($data['opened_on'])) {
            unset($data['opened_on']);
        }

        return $data;
    }
}
