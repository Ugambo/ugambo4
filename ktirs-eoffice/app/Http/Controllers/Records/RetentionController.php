<?php

namespace App\Http\Controllers\Records;

use App\Enums\FileCategory;
use App\Enums\RetentionAction;
use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\OfficeFile;
use App\Models\RetentionRule;
use App\Models\Setting;
use App\Services\Records\RetentionService;
use App\Services\Records\TextExtractor;
use App\Support\RecordsAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Retention rules, files coming due, the archive and dormant files. */
class RetentionController extends Controller
{
    public function __construct(private RetentionService $retention) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless(RecordsAccess::sees($user), 403);
        $filters = $request->validate([
            'view' => ['nullable', 'in:due,dormant,archived,destroyed'],
            'category' => ['nullable', Rule::enum(FileCategory::class)],
            'q' => ['nullable', 'string', 'max:100'],
        ]);
        $view = $filters['view'] ?? 'due';

        $query = match ($view) {
            'due' => $this->retention->dueQuery()->orderBy('retention_due_on'),
            'dormant' => $this->retention->dormantQuery()->orderBy('updated_at'),
            'archived' => OfficeFile::where('archive_status', OfficeFile::ARCHIVED)->latest('archived_on'),
            'destroyed' => OfficeFile::where('archive_status', OfficeFile::DESTROYED)->with('disposal')->latest('updated_at'),
        };
        $files = $query
            ->when($filters['category'] ?? null, fn ($q, $c) => $q->where('category', $c))
            ->when($filters['q'] ?? null, fn ($q, $t) => $q->where(fn ($w) => $w->where('file_number', 'like', "%{$t}%")->orWhere('title', 'like', "%{$t}%")->orWhere('archive_box', 'like', "%{$t}%")))
            ->with(['directorate:id,abbreviation', 'holder:id,name'])
            ->paginate(25)->withQueryString();

        $rules = RetentionRule::effective();

        return view('records.retention.index', [
            'view' => $view, 'filters' => $filters, 'files' => $files, 'rules' => $rules,
            'rulesByCategory' => $rules->keyBy(fn ($r) => $r->category->value),
            'counts' => [
                'due' => $this->retention->dueQuery()->count(),
                'overdue' => $this->retention->dueQuery(false)->count(),
                'dormant' => $this->retention->dormantQuery()->count(),
                'archived' => OfficeFile::where('archive_status', OfficeFile::ARCHIVED)->count(),
                'destroyed' => OfficeFile::where('archive_status', OfficeFile::DESTROYED)->count(),
            ],
            'manages' => RecordsAccess::manages($user),
            'setsRules' => RecordsAccess::setsRules($user),
            'categories' => FileCategory::options(),
            'actions' => RetentionAction::options(),
            'noticeDays' => (int) Setting::get('retention_notice_days', 90),
            'dormantYears' => (int) Setting::get('dormant_file_years', 3),
            'ocr' => ['enabled' => TextExtractor::enabled(), 'pdf' => TextExtractor::pdfAvailable(), 'ocr' => TextExtractor::ocrAvailable(),
                'pending' => Attachment::where('text_status', Attachment::TEXT_PENDING)->count(),
                'searchable' => Attachment::where('text_status', Attachment::TEXT_DONE)->count(),
                'empty' => Attachment::whereIn('text_status', [Attachment::TEXT_EMPTY, Attachment::TEXT_FAILED])->count()],
        ]);
    }

    public function updateRules(Request $request): RedirectResponse
    {
        abort_unless(RecordsAccess::setsRules($request->user()), 403);
        $data = $request->validate([
            'rules' => ['required', 'array'],
            'rules.*.retain_years' => ['required', 'integer', 'min:1', 'max:100'],
            'rules.*.action' => ['required', Rule::enum(RetentionAction::class)],
            'rules.*.notes' => ['nullable', 'string', 'max:300'],
        ], [], ['rules.*.retain_years' => 'years', 'rules.*.action' => 'action']);

        $changed = 0;
        foreach ($data['rules'] as $category => $row) {
            $cat = FileCategory::tryFrom((string) $category);
            if (! $cat) {
                continue;
            }
            $current = RetentionRule::for($cat);
            if (! $current->exists || $current->retain_years !== (int) $row['retain_years'] || $current->action->value !== $row['action'] || $current->notes !== ($row['notes'] ?? null)) {
                $this->retention->saveRule($cat, (int) $row['retain_years'], RetentionAction::from($row['action']), $row['notes'] ?? null, $request->user());
                $changed++;
            }
        }

        return redirect()->route('records.retention.index', ['view' => 'due'])->with('status', $changed ? 'Retention rules saved. Closed files waiting were given their new dates.' : 'Nothing changed.');
    }

    public function archive(Request $request, OfficeFile $file): RedirectResponse
    {
        abort_unless(RecordsAccess::manages($request->user()), 403);
        $data = $request->validate([
            'box' => ['required', 'string', 'max:60'],
            'archive_location' => ['nullable', 'string', 'max:150'],
            'note' => ['nullable', 'string', 'max:500'],
        ], [], ['box' => 'box number']);
        $this->retention->archive($file, $data['box'], $data['archive_location'] ?? null, $data['note'] ?? null, $request->user());

        return back()->with('status', "{$file->file_number} sent to the archive (box {$data['box']}).");
    }

    public function keep(Request $request, OfficeFile $file): RedirectResponse
    {
        abort_unless(RecordsAccess::manages($request->user()), 403);
        $data = $request->validate([
            'years' => ['required', 'integer', 'min:1', 'max:50'],
            'note' => ['required', 'string', 'max:500'],
        ], ['note.required' => 'Say why it is kept longer.']);
        $this->retention->keepLonger($file, (int) $data['years'], $data['note'], $request->user());

        return back()->with('status', "{$file->file_number} kept for {$data['years']} more year(s).");
    }
}
