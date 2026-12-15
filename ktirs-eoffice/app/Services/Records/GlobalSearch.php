<?php

namespace App\Services\Records;

use App\Enums\CircularStatus;
use App\Models\Attachment;
use App\Models\Circular;
use App\Models\Dispatch;
use App\Models\Document;
use App\Models\FileItem;
use App\Models\IctTicket;
use App\Models\LegalMatter;
use App\Models\Meeting;
use App\Models\OfficeFile;
use App\Models\PurchaseRequest;
use App\Models\ServiceCase;
use App\Models\StaffRecord;
use App\Models\Taxpayer;
use App\Models\User;
use App\Policies\StaffRecordPolicy;
use App\Support\FileAccess;
use App\Support\IctAccess;
use App\Support\LegalAccess;
use App\Support\MeetingAccess;
use App\Support\ProcurementAccess;
use App\Support\Roles;
use App\Support\TaxAdminAccess;
use App\Support\TaxpayerServiceAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * One search across the e-Office. Each module is searched through its own
 * access rules, so a person only ever finds what they could open from that
 * module's own pages. Every word typed must appear (in any of the fields
 * searched); attachments are searched by the text read from them.
 */
class GlobalSearch
{
    public const MIN_LENGTH = 2;

    public const PER_GROUP = 6;

    /** @var string[] */
    private array $words = [];

    private string $term = '';

    /**
     * Groups with results for $term, in a fixed order.
     *
     * @return array<int, array{key:string,label:string,icon:string,count:int,results:array,more:?string}>
     */
    public function search(User $user, string $term, ?string $only = null): array
    {
        $this->term = trim($term);
        $this->words = self::words($this->term);
        if (! $this->words) {
            return [];
        }

        $groups = [];
        foreach ($this->modules($user) as $key => $module) {
            if ($only && $only !== $key) {
                continue;
            }
            /** @var Builder $query */
            $query = $module['query']();
            $count = (clone $query)->count();
            if ($count === 0) {
                continue;
            }
            $limit = $only ? 50 : self::PER_GROUP;
            $groups[] = [
                'key' => $key, 'label' => $module['label'], 'icon' => $module['icon'], 'count' => $count,
                'results' => $query->limit($limit)->get()->map($module['row'])->all(),
                'more' => $count > $limit ? ($module['more'] ?? null) : null,
            ];
        }

        return $groups;
    }

    /** Module key => label, for the filter. @return array<string,string> */
    public function labels(User $user): array
    {
        return collect($this->modules($user))->map(fn ($m) => $m['label'])->all();
    }

    /** @return string[] */
    public static function words(string $term): array
    {
        return collect(preg_split('/\s+/u', trim($term)) ?: [])
            ->map(fn ($w) => trim($w, " \t\"'.,;:()"))
            ->filter(fn ($w) => mb_strlen($w) >= self::MIN_LENGTH)
            ->unique()->take(6)->values()->all();
    }

    /** Every word must appear in one of the columns (or in $also, a whereHas for the word). */
    private function matching(Builder $query, array $columns, ?callable $also = null): Builder
    {
        foreach ($this->words as $word) {
            $query->where(function (Builder $w) use ($columns, $also, $word) {
                foreach ($columns as $column) {
                    $w->orWhere($column, 'like', "%{$word}%");
                }
                if ($also) {
                    $also($w, $word);
                }
            });
        }

        return $query;
    }

    private function snippet(?string $text): ?string
    {
        if (! $text) {
            return null;
        }
        $plain = html_entity_decode(strip_tags(str_replace(['</div>', '<br>', '</p>'], ' ', $text)), ENT_QUOTES);
        foreach ($this->words as $word) {
            if ($piece = Attachment::excerpt($plain, $word, 70)) {
                return $piece;
            }
        }

        return null;
    }

    /** The first attachment of $owner whose text has one of the words, as "In name: …text…". */
    private function attachmentHit($owner): ?string
    {
        $hit = $owner->attachments()->whereNotNull('text')
            ->where(fn ($q) => collect($this->words)->each(fn ($w) => $q->orWhere('text', 'like', "%{$w}%")))
            ->first(['id', 'original_name', 'text']);
        if (! $hit) {
            return null;
        }
        foreach ($this->words as $word) {
            if ($piece = $hit->snippet($word, 70)) {
                return 'In '.$hit->original_name.': '.$piece;
            }
        }

        return null;
    }

    private function inText(): callable
    {
        return fn (Builder $w, string $word) => $w->orWhereHas('attachments', fn ($a) => $a->where('text', 'like', "%{$word}%"));
    }

    private function modules(User $user): array
    {
        $q = $this->term;
        $modules = [];

        $modules['documents'] = [
            'label' => 'Documents and letters', 'icon' => 'inbox',
            'query' => fn () => $this->matching(Document::visibleTo($user),
                ['reference', 'subject', 'external_reference', 'external_party', 'body'], $this->inText())
                ->with(['creator:id,name', 'directorate:id,abbreviation'])->latest('id'),
            'row' => fn (Document $d) => [
                'title' => $d->subject ?: '(no subject)', 'url' => route('documents.show', $d),
                'meta' => collect([$d->reference ?: 'Draft', $d->type->label(), $d->creator?->name, $d->directorate?->abbreviation, ($d->sent_at ?? $d->created_at)?->format('j M Y')])->filter()->join(' · '),
                'snippet' => $this->snippet($d->body) ?? $this->attachmentHit($d),
                'badge' => $d->is_confidential ? 'Confidential' : null,
            ],
            'more' => route('search.documents', ['q' => $q]),
        ];

        $modules['files'] = [
            'label' => 'Files', 'icon' => 'folder',
            'query' => fn () => $this->matching(FileAccess::visibleScope(OfficeFile::query(), $user), ['file_number', 'title', 'description', 'tags'])
                ->with('custodian:id,name')->orderBy('file_number'),
            'row' => fn (OfficeFile $f) => [
                'title' => $f->file_number.' — '.$f->title, 'url' => route('files.show', $f),
                'meta' => collect([$f->category->label(), $f->isClosed() ? 'Closed' : 'Open', $f->archive_status ? Str::ucfirst($f->archive_status) : null, $f->custodian ? 'Custodian: '.$f->custodian->name : null])->filter()->join(' · '),
                'snippet' => $this->snippet($f->description), 'badge' => null,
            ],
            'more' => route('files.index', ['q' => $q]),
        ];

        $modules['papers'] = [
            'label' => 'Papers in files', 'icon' => 'copy',
            'query' => fn () => $this->matching(FileItem::query()->whereNull('document_id')
                ->whereHas('file', fn ($f) => FileAccess::readableScope($f, $user)), ['title', 'reference', 'notes'], $this->inText())
                ->with('file:id,file_number,title')->latest('id'),
            'row' => fn (FileItem $i) => [
                'title' => $i->title, 'url' => route('files.show', $i->file_id).'#folio-'.$i->folio,
                'meta' => collect(['Folio '.$i->folio.' of '.$i->file?->file_number, $i->reference, $i->item_date?->format('j M Y')])->filter()->join(' · '),
                'snippet' => $this->attachmentHit($i) ?? $this->snippet($i->notes), 'badge' => null,
            ],
        ];

        if ($user->canSeeRegistry()) {
            $modules['dispatch'] = [
                'label' => 'Dispatch register', 'icon' => 'truck',
                'query' => fn () => $this->matching(Dispatch::inRegisterOf($user),
                    ['dispatch_number', 'reference', 'subject', 'addressee_name', 'addressee_organisation', 'addressee_email'])->latest('id'),
                'row' => fn (Dispatch $d) => [
                    'title' => $d->subject, 'url' => route('dispatch.show', $d),
                    'meta' => collect([$d->dispatch_number, $d->reference, 'To '.$d->addresseeLine(), $d->status->label()])->filter()->join(' · '),
                    'snippet' => null, 'badge' => null,
                ],
                'more' => route('dispatch.index', ['q' => $q]),
            ];
        }

        $modules['circulars'] = [
            'label' => 'Circulars', 'icon' => 'megaphone',
            'query' => fn () => $this->matching(Circular::query()->where(fn ($w) => $w
                ->where(fn ($m) => $m->forUser($user))
                ->orWhere('created_by', $user->id)->orWhere('issued_by', $user->id)
                ->when($user->isEc() || $user->can(Roles::AUDIT_DOCUMENTS), fn ($a) => $a->orWhere('status', '!=', CircularStatus::Draft->value))),
                ['reference', 'title', 'body'])->latest('id'),
            'row' => fn (Circular $c) => [
                'title' => $c->title, 'url' => route('circulars.show', $c),
                'meta' => collect([$c->reference ?: 'Draft', $c->published_at?->format('j M Y')])->filter()->join(' · '),
                'snippet' => $this->snippet($c->body), 'badge' => null,
            ],
            'more' => route('circulars.index', ['q' => $q, 'view' => $user->isEc() || $user->can(Roles::AUDIT_DOCUMENTS) ? 'all' : 'mine']),
        ];

        $modules['meetings'] = [
            'label' => 'Meetings', 'icon' => 'users',
            'query' => fn () => $this->matching(MeetingAccess::scopeMeetings(Meeting::query(), $user), ['number', 'title', 'venue'])
                ->with('committee:id,name')->latest('starts_at'),
            'row' => fn (Meeting $m) => [
                'title' => $m->title, 'url' => route('meetings.show', $m),
                'meta' => collect([$m->number, $m->committee?->name, $m->starts_at?->format('j M Y, g:i a')])->filter()->join(' · '),
                'snippet' => null, 'badge' => null,
            ],
            'more' => route('meetings.index', ['q' => $q]),
        ];

        // People: anyone can find a colleague; their HR record only where the person may open it
        $seesRoll = StaffRecordPolicy::seesWholeRoll($user);
        $modules['people'] = [
            'label' => 'People', 'icon' => 'id-card',
            'query' => fn () => $this->matching(User::query()->where('is_active', true), ['name', 'staff_id', 'designation'])
                ->with(['department:id,name', 'directorate:id,abbreviation', 'staffRecord:id,user_id'])->orderBy('name'),
            'row' => fn (User $p) => [
                'title' => $p->name,
                'url' => $p->staffRecord && ($seesRoll || StaffRecord::visibleTo($user)->whereKey($p->staffRecord->id)->exists()) ? route('hr.staff.show', $p->staffRecord) : null,
                'meta' => collect([$p->designation ?: $p->rank->label(), $p->department?->name, $p->directorate?->abbreviation, $p->staff_id])->filter()->join(' · '),
                'snippet' => null, 'badge' => null,
            ],
        ];

        if ($user->canSeeTaxpayers()) {
            $modules['taxpayers'] = [
                'label' => 'Taxpayers', 'icon' => 'building',
                'query' => fn () => $this->matching($user->readsAllTaxpayers() ? Taxpayer::query() : TaxAdminAccess::scope(Taxpayer::query(), $user),
                    ['name', 'tin', 'phone', 'rc_number'])->orderBy('name'),
                'row' => fn (Taxpayer $t) => [
                    'title' => $t->name, 'url' => route('tax-admin.taxpayers.show', $t),
                    'meta' => collect([$t->tin ? 'TIN '.$t->tin : null, $t->type?->label(), $t->rc_number])->filter()->join(' · '),
                    'snippet' => null, 'badge' => null,
                ],
            ];
        }

        if (TaxpayerServiceAccess::hasAny($user)) {
            $modules['service_cases'] = [
                'label' => 'Taxpayer service cases', 'icon' => 'user-group',
                'query' => fn () => $this->matching(TaxpayerServiceAccess::scopeCases(ServiceCase::query(), $user), ['number', 'subject', 'contact_name', 'tin', 'details'])->latest('id'),
                'row' => fn (ServiceCase $c) => [
                    'title' => $c->subject, 'url' => route('taxpayer-service.cases.show', $c),
                    'meta' => collect([$c->number, $c->contact_name, $c->received_at?->format('j M Y')])->filter()->join(' · '),
                    'snippet' => $this->snippet($c->details), 'badge' => null,
                ],
            ];
        }

        if (LegalAccess::seesMatters($user)) {
            $modules['legal'] = [
                'label' => 'Legal matters', 'icon' => 'briefcase',
                'query' => fn () => $this->matching(LegalAccess::scopeMatters(LegalMatter::query(), $user), ['number', 'title', 'other_party', 'suit_number'])->latest('id'),
                'row' => fn (LegalMatter $m) => [
                    'title' => $m->title, 'url' => route('legal.matters.show', $m),
                    'meta' => collect([$m->number, $m->other_party, $m->suit_number])->filter()->join(' · '),
                    'snippet' => null, 'badge' => null,
                ],
            ];
        }

        $modules['procurement'] = [
            'label' => 'Purchase requests', 'icon' => 'cube',
            'query' => fn () => $this->matching(ProcurementAccess::scopeRequests(PurchaseRequest::query(), $user), ['number', 'title', 'justification'])->latest('id'),
            'row' => fn (PurchaseRequest $r) => [
                'title' => $r->title, 'url' => route('procurement.requests.show', $r),
                'meta' => collect([$r->number, $r->status?->label(), $r->created_at?->format('j M Y')])->filter()->join(' · '),
                'snippet' => null, 'badge' => null,
            ],
            'more' => route('procurement.requests.index', ['q' => $q]),
        ];

        $modules['ict'] = [
            'label' => 'ICT help desk', 'icon' => 'squares',
            'query' => fn () => $this->matching(IctAccess::scopeTickets(IctTicket::query(), $user), ['number', 'subject', 'details'])->latest('id'),
            'row' => fn (IctTicket $t) => [
                'title' => $t->subject, 'url' => route('ict.tickets.show', $t),
                'meta' => collect([$t->number, $t->status?->label(), $t->created_at?->format('j M Y')])->filter()->join(' · '),
                'snippet' => $this->snippet($t->details), 'badge' => null,
            ],
        ];

        return $modules;
    }
}
