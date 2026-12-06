<?php

namespace App\Services\Circulars;

use App\Enums\CircularAudience;
use App\Enums\CircularStatus;
use App\Models\Circular;
use App\Models\CircularRead;
use App\Models\Directorate;
use App\Models\OfficeFile;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Services\DocumentPdfService;
use App\Services\DocumentSigner;
use App\Services\Files\FileService;
use App\Support\ReferenceNumber;
use App\Support\Roles;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/** Publishing, reading, acknowledging, reminding and withdrawing circulars. */
class CircularService
{
    public function __construct(private DocumentPdfService $pdfs, private FileService $files) {}

    /**
     * The people a circular goes to, fixed when it is published: all active
     * staff, everyone in the chosen directorates (and the EDs over them), or
     * the chosen people.
     *
     * @return Collection<int, int> user ids
     */
    public function audienceIds(Circular $circular): Collection
    {
        // ICT administrator logins with no HR record are not staff, so "all staff" leaves them out
        $active = User::active()->where(fn ($q) => $q->has('staffRecord')
            ->orWhereDoesntHave('roles', fn ($r) => $r->where('name', Roles::SUPER_ADMIN)));

        $ids = match ($circular->audience) {
            CircularAudience::All => $active->pluck('id'),
            CircularAudience::Directorates => $active->where(fn ($q) => $q->whereIn('directorate_id', $circular->directorate_ids ?? [])
                ->orWhereIn('id', Directorate::whereIn('id', $circular->directorate_ids ?? [])->whereNotNull('supervising_ed_id')->pluck('supervising_ed_id')))
                ->pluck('id'),
            CircularAudience::Users => $active->whereIn('id', $circular->user_ids ?? [])->pluck('id'),
        };

        // The issuer always keeps a copy
        return $ids->push($circular->issued_by)->unique()->values();
    }

    /** Publishes with the issuer's PIN: reference, signed PDF, recipients, file, notices. */
    public function publish(Circular $circular, User $issuer, string $verifiedBy): Circular
    {
        if (! $circular->isDraft() || $circular->issued_by !== $issuer->id) {
            throw ValidationException::withMessages(['signing_secret' => 'Only the issuer can publish this draft.']);
        }
        DocumentSigner::assertCanSign($issuer, 'signing_secret');

        $file = $circular->file_id ? OfficeFile::find($circular->file_id) : null;
        if (! $file && Setting::requireFile()) {
            throw ValidationException::withMessages(['file_id' => 'Choose the file this circular goes into, then publish.']);
        }
        $recipients = $this->audienceIds($circular);
        if ($recipients->count() < 2 && $circular->audience !== CircularAudience::Users) {
            throw ValidationException::withMessages(['audience' => 'Nobody active is in the chosen directorates.']);
        }

        DB::transaction(function () use ($circular, $issuer, $verifiedBy, $file, $recipients) {
            $circular->forceFill([
                'reference' => ReferenceNumber::circular($issuer->directorate?->abbreviation),
                'status' => CircularStatus::Published,
                'published_at' => now(),
                'directorate_id' => $issuer->directorate_id,
                'verification_code' => $this->pdfs->newCode(),
                'recipients_count' => $recipients->count(),
            ])->save();

            foreach ($recipients->chunk(500) as $chunk) {
                CircularRead::insert($chunk->map(fn ($id) => ['circular_id' => $circular->id, 'user_id' => $id])->values()->all());
            }
            // The issuer has read it by writing it
            $circular->reads()->where('user_id', $issuer->id)->update(['read_at' => now(), 'acknowledged_at' => now()]);

            $bytes = $this->renderPdf($circular->fresh(['issuer', 'attachments']));
            $path = 'circulars/'.$circular->id.'/'.str_replace('/', '-', $circular->reference).'.pdf';
            Storage::disk('local')->put($path, $bytes);
            $circular->forceFill(['pdf_path' => $path, 'pdf_sha256' => hash('sha256', $bytes)])->save();

            if ($file) {
                $this->files->fileCircular($circular, $file, $bytes, $issuer);
            }

            activity('circulars')->causedBy($issuer)->performedOn($circular)->event('published')
                ->withProperties(['reference' => $circular->reference, 'recipients' => $recipients->count(), 'verified_by' => $verifiedBy, 'ip' => request()->ip()])
                ->log('Published circular');
        });

        $this->notify($circular, $recipients->reject(fn ($id) => $id === $issuer->id), 'New circular');

        return $circular->fresh();
    }

    public function markRead(Circular $circular, User $user): void
    {
        $circular->reads()->where('user_id', $user->id)->whereNull('read_at')->update(['read_at' => now()]);
    }

    public function acknowledge(Circular $circular, User $user): void
    {
        if (! $circular->isPublished() || ! $circular->requires_ack) {
            throw ValidationException::withMessages(['acknowledge' => 'This circular does not ask for acknowledgment.']);
        }
        $this->markRead($circular, $user);
        $updated = $circular->reads()->where('user_id', $user->id)->whereNull('acknowledged_at')->update(['acknowledged_at' => now()]);
        if ($updated) {
            activity('circulars')->causedBy($user)->performedOn($circular)->event('acknowledged')
                ->withProperties(['reference' => $circular->reference, 'ip' => request()->ip()])->log('Acknowledged circular');
        }
    }

    /** Reminds those who have not read (or not acknowledged) it; once a day per person. Returns how many. */
    public function remind(Circular $circular, User $by): int
    {
        $pending = $circular->reads()
            ->where(fn ($q) => $circular->requires_ack ? $q->whereNull('acknowledged_at') : $q->whereNull('read_at'))
            ->where(fn ($q) => $q->whereNull('reminded_at')->orWhere('reminded_at', '<', now()->subDay()))
            ->pluck('user_id');
        if ($pending->isEmpty()) {
            return 0;
        }
        $circular->reads()->whereIn('user_id', $pending)->update(['reminded_at' => now()]);
        $this->notify($circular, $pending, $circular->requires_ack ? 'Reminder: please acknowledge this circular' : 'Reminder: please read this circular');

        activity('circulars')->causedBy($by)->performedOn($circular)->event('reminded')
            ->withProperties(['reference' => $circular->reference, 'people' => $pending->count()])->log('Sent reminders');

        return $pending->count();
    }

    public function withdraw(Circular $circular, User $by, string $reason): void
    {
        $circular->forceFill([
            'status' => CircularStatus::Withdrawn,
            'withdrawn_at' => now(),
            'withdrawn_by' => $by->id,
            'withdrawal_reason' => $reason,
        ])->save();

        activity('circulars')->causedBy($by)->performedOn($circular)->event('withdrawn')
            ->withProperties(['reference' => $circular->reference, 'reason' => $reason])->log('Withdrew circular');
    }

    public function renderPdf(Circular $circular): string
    {
        $verifyUrl = $circular->verification_code ? route('verify.show', $circular->verification_code) : null;
        $issuer = $circular->issuer;

        $html = view('pdf.circular', [
            'circular' => $circular,
            'issuer' => $issuer,
            'signature' => $this->pdfs->privateImageDataUri($issuer->signature_path),
            'logo' => $this->pdfs->logoDataUri(),
            'verifyUrl' => $verifyUrl,
            'qr' => $verifyUrl ? $this->pdfs->qr($verifyUrl) : null,
            'org' => [
                'name' => Setting::get('org_name'),
                'short' => Setting::get('org_short_name'),
                'address' => Setting::get('org_address'),
                'phone' => Setting::get('org_phone'),
                'email' => Setting::get('org_email'),
                'website' => Setting::get('org_website'),
            ],
        ])->render();

        return Pdf::loadHTML($html)->setPaper('a4')
            ->setOption(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'isJavascriptEnabled' => false, 'isFontSubsettingEnabled' => true, 'defaultFont' => 'DejaVu Sans'])
            ->output();
    }

    /** @param  Collection<int, int>  $userIds */
    private function notify(Circular $circular, Collection $userIds, string $headline): void
    {
        foreach ($userIds->chunk(200) as $chunk) {
            Notification::send(User::whereIn('id', $chunk)->get(),
                new OfficeNotice($headline, $circular->title, 'circulars.show', ['circular' => $circular->id], $circular->reference));
        }
    }
}
