<?php

namespace App\Http\Controllers\Circulars;

use App\Enums\CircularAudience;
use App\Enums\CircularStatus;
use App\Enums\FileClassification;
use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\Circular;
use App\Models\CircularRead;
use App\Models\Directorate;
use App\Models\OfficeFile;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Policies\CircularPolicy;
use App\Services\Circulars\CircularService;
use App\Support\Attachments;
use App\Support\CsvReader;
use App\Support\HtmlBody;
use App\Support\Roles;
use App\Support\SigningGuard;
use App\Support\UserOptions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CircularController extends Controller
{
    public function __construct(private CircularService $circulars) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $canSeeAll = $user->isEc() || $user->can(Roles::AUDIT_DOCUMENTS);
        $filters = $request->validate([
            'view' => ['nullable', 'in:mine,issued,all'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);
        $view = $filters['view'] ?? 'mine';
        if ($view === 'all' && ! $canSeeAll) {
            $view = 'mine';
        }
        $canIssue = $user->can('create', Circular::class);

        $query = Circular::query()->with('issuer')
            ->when($filters['q'] ?? null, function (Builder $q, $t) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $t).'%';
                $q->where(fn ($w) => $w->where('title', 'like', $like)->orWhere('reference', 'like', $like));
            });

        match ($view) {
            'mine' => $query->forUser($user)->with(['reads' => fn ($r) => $r->where('user_id', $user->id)]),
            'issued' => $query->where(fn ($w) => $w->where('issued_by', $user->id)->orWhere('created_by', $user->id)
                ->when($user->pa_to_id, fn ($p) => $p->orWhere('issued_by', $user->pa_to_id))),
            'all' => $query->where('status', '!=', CircularStatus::Draft->value),
        };
        $query->orderByRaw('CASE WHEN published_at IS NULL THEN 0 ELSE 1 END')->orderByDesc('published_at')->orderByDesc('id');

        return view('circulars.index', [
            'circulars' => $query->paginate(20)->withQueryString(),
            'view' => $view,
            'filters' => $filters,
            'canIssue' => $canIssue,
            'canSeeAll' => $canSeeAll,
            'waiting' => Circular::waitingFor($user)->count(),
            'user' => $user,
        ]);
    }

    public function create(Request $request): View
    {
        $this->authorize('create', Circular::class);

        return view('circulars.form', $this->formData($request->user(), new Circular(['audience' => 'all'])));
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', Circular::class);

        return $this->save($request, new Circular);
    }

    public function edit(Request $request, Circular $circular): View
    {
        $this->authorize('update', $circular);

        return view('circulars.form', $this->formData($request->user(), $circular->load('attachments', 'file')));
    }

    public function update(Request $request, Circular $circular): RedirectResponse
    {
        $this->authorize('update', $circular);

        return $this->save($request, $circular);
    }

    public function destroy(Request $request, Circular $circular): RedirectResponse
    {
        $this->authorize('update', $circular);
        $circular->attachments->each(fn (Attachment $a) => Storage::disk($a->disk)->delete($a->path) && $a->delete());
        $circular->delete();

        return redirect()->route('circulars.index', ['view' => 'issued'])->with('status', 'Draft deleted.');
    }

    public function show(Request $request, Circular $circular): View
    {
        $this->authorize('view', $circular);
        $user = $request->user();
        if (! $circular->isDraft()) {
            $this->circulars->markRead($circular, $user);
        }
        $circular->load('issuer', 'creator', 'withdrawer', 'attachments', 'file');

        $data = [
            'circular' => $circular,
            'mine' => $circular->reads()->where('user_id', $user->id)->first(),
            'canTrack' => $user->can('track', $circular),
            'canEdit' => $user->can('update', $circular),
            'canPublish' => $user->can('publish', $circular),
            'canRemind' => $user->can('remind', $circular),
            'canWithdraw' => $user->can('withdraw', $circular),
        ];

        if ($data['canTrack']) {
            $pendingColumn = $circular->requires_ack ? 'acknowledged_at' : 'read_at';
            $data['stats'] = [
                'total' => $circular->reads()->count(),
                'read' => $circular->reads()->whereNotNull('read_at')->count(),
                'acknowledged' => $circular->reads()->whereNotNull('acknowledged_at')->count(),
            ];
            $data['pending'] = $circular->reads()->whereNull($pendingColumn)->with('user.directorate')
                ->join('users', 'users.id', '=', 'circular_reads.user_id')->orderBy('users.name')
                ->select('circular_reads.*')->paginate(50, ['*'], 'pending_page')->withQueryString();
            $data['byDirectorate'] = DB::table('circular_reads')->join('users', 'users.id', '=', 'circular_reads.user_id')
                ->leftJoin('directorates', 'directorates.id', '=', 'users.directorate_id')
                ->where('circular_id', $circular->id)
                ->selectRaw("COALESCE(directorates.abbreviation, 'EC office') as unit, count(*) as total, count(circular_reads.read_at) as read_count, count(circular_reads.acknowledged_at) as ack_count")
                ->groupBy('unit')->orderBy('unit')->get();
        }

        return view('circulars.show', $data);
    }

    public function publish(Request $request, Circular $circular): RedirectResponse
    {
        $this->authorize('publish', $circular);
        $verifiedBy = SigningGuard::check($request->user(), $request->input('signing_secret'));
        $circular = $this->circulars->publish($circular, $request->user(), $verifiedBy);

        return redirect()->route('circulars.show', $circular)
            ->with('status', "Published as {$circular->reference} to {$circular->recipients_count} ".($circular->recipients_count === 1 ? 'person' : 'people').'.');
    }

    public function acknowledge(Request $request, Circular $circular): RedirectResponse
    {
        $this->authorize('view', $circular);
        $this->circulars->acknowledge($circular, $request->user());

        return back()->with('status', 'Thank you. Your acknowledgment is recorded.');
    }

    public function remind(Request $request, Circular $circular): RedirectResponse
    {
        $this->authorize('remind', $circular);
        $n = $this->circulars->remind($circular, $request->user());

        return back()->with('status', $n ? "Reminder sent to {$n} ".($n === 1 ? 'person' : 'people').'.' : 'Nobody to remind: everyone has responded or was reminded in the last day.');
    }

    public function withdraw(Request $request, Circular $circular): RedirectResponse
    {
        $this->authorize('withdraw', $circular);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']], ['reason.required' => 'Give the reason for withdrawing it.']);
        $this->circulars->withdraw($circular, $request->user(), $data['reason']);

        return back()->with('status', 'Circular withdrawn. Recipients now see that it is no longer in force.');
    }

    /** The signed PDF (or a draft preview for the issuer's office). */
    public function pdf(Request $request, Circular $circular): Response
    {
        $this->authorize('view', $circular);
        activity('circulars')->causedBy($request->user())->performedOn($circular)->event('pdf')
            ->withProperties(['reference' => $circular->reference, 'ip' => $request->ip()])->log('Opened circular PDF');

        $headers = ['Content-Type' => 'application/pdf', 'Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff'];
        $name = str_replace('/', '-', $circular->reference ?? 'draft-circular').'.pdf';
        if ($circular->pdf_path && Storage::disk('local')->exists($circular->pdf_path)) {
            return Storage::disk('local')->response($circular->pdf_path, $name, $headers);
        }

        return response($this->circulars->renderPdf($circular->load('issuer', 'attachments', 'file')), 200, $headers + ['Content-Disposition' => 'inline; filename="'.$name.'"']);
    }

    public function attachment(Request $request, Circular $circular, Attachment $attachment): Response
    {
        $this->authorize('view', $circular);
        abort_unless($attachment->attachable_type === $circular->getMorphClass() && (int) $attachment->attachable_id === $circular->id, 404);
        abort_unless(Storage::disk($attachment->disk)->exists($attachment->path), 404);
        activity('circulars')->causedBy($request->user())->performedOn($circular)->event('download')
            ->withProperties(['file' => $attachment->original_name, 'ip' => $request->ip()])->log('Downloaded circular attachment');

        return Storage::disk($attachment->disk)->download($attachment->path, $attachment->original_name, [
            'Content-Type' => $attachment->mime, 'Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Who it went to and when each read and acknowledged it (CSV). */
    public function readers(Request $request, Circular $circular): StreamedResponse
    {
        $this->authorize('track', $circular);
        activity('circulars')->causedBy($request->user())->performedOn($circular)->event('export')
            ->withProperties(['reference' => $circular->reference])->log('Exported circular readers');

        return response()->streamDownload(function () use ($circular) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Staff ID', 'Name', 'Designation', 'Directorate', 'Read', 'Acknowledged', 'Last reminded']);
            CircularRead::where('circular_id', $circular->id)->with('user.directorate')->chunkById(500, function ($rows) use ($out) {
                foreach ($rows as $r) {
                    fputcsv($out, array_map([CsvReader::class, 'safe'], [
                        $r->user?->staff_id, $r->user?->name, $r->user?->designation, $r->user?->directorate?->abbreviation ?? 'EC office',
                        $r->read_at?->format('Y-m-d H:i'), $r->acknowledged_at?->format('Y-m-d H:i'), $r->reminded_at?->format('Y-m-d H:i'),
                    ]));
                }
            });
            fclose($out);
        }, 'circular-readers-'.str_replace('/', '-', (string) $circular->reference).'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function formData(User $user, Circular $circular): array
    {
        return [
            'circular' => $circular,
            'issuers' => $circular->exists ? collect([$circular->issuer]) : $user->circularIssuers(),
            'directorates' => Directorate::ordered()->get(['id', 'name', 'abbreviation']),
            'people' => UserOptions::active(),
            'audiences' => CircularAudience::cases(),
            'requireFile' => Setting::requireFile(),
            'attachmentExtensions' => Attachments::extensions(),
            'maxUploadMb' => Setting::get('max_upload_mb'),
            'user' => $user,
        ];
    }

    private function save(Request $request, Circular $circular): RedirectResponse
    {
        $user = $request->user();
        $intent = $request->input('intent');
        $data = $request->validate(array_merge([
            'intent' => ['required', 'in:draft,submit,publish'],
            'issuer_id' => [$circular->exists ? 'nullable' : 'required', 'integer'],
            'title' => ['required', 'string', 'max:250'],
            'body' => ['nullable', 'string', 'max:200000'],
            'audience' => ['required', new Enum(CircularAudience::class)],
            'directorate_ids' => ['nullable', 'array', 'max:50'],
            'directorate_ids.*' => ['integer', 'exists:directorates,id'],
            'user_ids' => ['nullable', 'array', 'max:500'],
            'user_ids.*' => ['integer', Rule::exists('users', 'id')->where('is_active', true)],
            'requires_ack' => ['boolean'],
            'expires_on' => ['nullable', 'date', 'after_or_equal:today'],
            'file_id' => ['nullable', 'integer', 'exists:files,id'],
        ], Attachments::rules()), Attachments::messages(), ['issuer_id' => 'issued by', 'expires_on' => '"in force until" date']);

        $issuer = $circular->exists ? $circular->issuer
            : $user->circularIssuers()->firstWhere('id', (int) $data['issuer_id']);
        if (! $issuer) {
            throw ValidationException::withMessages(['issuer_id' => 'You cannot write circulars for that person.']);
        }

        $audience = CircularAudience::from($data['audience']);
        $dirs = $audience === CircularAudience::Directorates ? array_values(array_unique(array_map('intval', $data['directorate_ids'] ?? []))) : [];
        $people = $audience === CircularAudience::Users ? array_values(array_unique(array_map('intval', $data['user_ids'] ?? []))) : [];
        if ($audience === CircularAudience::Directorates && ! $dirs) {
            throw ValidationException::withMessages(['directorate_ids' => 'Choose at least one directorate.']);
        }
        if ($audience === CircularAudience::Users && ! $people) {
            throw ValidationException::withMessages(['user_ids' => 'Choose the people it goes to.']);
        }
        if (! CircularPolicy::allows($issuer, $audience, $dirs)) {
            throw ValidationException::withMessages(['audience' => 'A Director issues circulars to their own directorate or to chosen people.']);
        }

        $file = ! empty($data['file_id']) ? OfficeFile::find($data['file_id']) : null;
        if ($file && (int) $file->id !== (int) $circular->file_id) {
            if ($file->classification === FileClassification::Confidential) {
                throw ValidationException::withMessages(['file_id' => 'A circular goes into an open or restricted file, not a confidential one.']);
            }
            if (! $user->can('addDocument', $file) && ! $issuer->can('addDocument', $file)) {
                throw ValidationException::withMessages(['file_id' => 'You cannot put papers into '.$file->file_number.'.']);
            }
        }
        if ($intent !== 'draft' && ! $file && Setting::requireFile()) {
            throw ValidationException::withMessages(['file_id' => 'Choose the file this circular goes into.']);
        }

        $verifiedBy = null;
        if ($intent === 'publish') {
            if (! $issuer->is($user)) {
                throw ValidationException::withMessages(['signing_secret' => 'Only '.$issuer->name.' can publish it. Send it to them instead.']);
            }
            $verifiedBy = SigningGuard::check($user, $request->input('signing_secret'));
        }

        DB::transaction(function () use ($circular, $data, $request, $user, $issuer, $audience, $dirs, $people, $file) {
            $circular->fill([
                'title' => $data['title'],
                'body' => HtmlBody::clean($data['body'] ?? null),
                'audience' => $audience,
                'directorate_ids' => $dirs ?: null,
                'user_ids' => $people ?: null,
                'requires_ack' => $request->boolean('requires_ack'),
                'expires_on' => $data['expires_on'] ?? null,
            ]);
            $circular->file_id = $file?->id;
            if (! $circular->exists) {
                $circular->issued_by = $issuer->id;
                $circular->created_by = $user->id;
            }
            $circular->save();
            Attachments::storeMany($request->file('attachments'), $circular, $user);
        });

        if ($intent === 'publish') {
            $circular = $this->circulars->publish($circular->fresh(), $user, $verifiedBy);

            return redirect()->route('circulars.show', $circular)
                ->with('status', "Published as {$circular->reference} to {$circular->recipients_count} ".($circular->recipients_count === 1 ? 'person' : 'people').'.');
        }
        if ($intent === 'submit' && ! $issuer->is($user)) {
            $issuer->notify(new OfficeNotice('Circular ready for you to publish', $circular->title, 'circulars.show', ['circular' => $circular->id], 'Draft circular'));

            return redirect()->route('circulars.show', $circular)->with('status', 'Sent to '.$issuer->name.' to check and publish.');
        }

        return redirect()->route('circulars.edit', $circular)->with('status', 'Draft saved.');
    }
}
