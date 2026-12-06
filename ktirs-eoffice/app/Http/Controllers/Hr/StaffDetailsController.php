<?php

namespace App\Http\Controllers\Hr;

use App\Enums\HistoryKind;
use App\Enums\Rank;
use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\StaffHistory;
use App\Models\StaffNextOfKin;
use App\Models\StaffQualification;
use App\Models\StaffRecord;
use App\Support\Attachments;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Symfony\Component\HttpFoundation\Response;

/** Next of kin, qualifications, career history (promotions etc.) and the personnel file of a record. */
class StaffDetailsController extends Controller
{
    public const QUALIFICATIONS = ['FSLC', 'SSCE / WAEC / NECO', 'NCE', 'OND', 'HND', 'B.Sc / B.A / B.Ed', 'LL.B / BL', 'PGD', 'M.Sc / M.A / MBA', 'Ph.D', 'Professional (ICAN, CITN, ANAN …)', 'Other'];

    public function storeKin(Request $request, StaffRecord $staff): RedirectResponse
    {
        $this->authorize('update', $staff);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'relationship' => ['required', 'string', 'max:50'],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+\-\s()]+$/'],
            'address' => ['nullable', 'string', 'max:300'],
        ]);
        $staff->nextOfKin()->create($data);
        $this->log($request, $staff, 'kin_added', 'Next of kin added');

        return $this->back($staff, 'family', 'Next of kin added.');
    }

    public function destroyKin(Request $request, StaffRecord $staff, StaffNextOfKin $kin): RedirectResponse
    {
        $this->authorize('update', $staff);
        abort_unless($kin->staff_record_id === $staff->id, 404);
        $kin->delete();
        $this->log($request, $staff, 'kin_removed', 'Next of kin removed');

        return $this->back($staff, 'family', 'Next of kin removed.');
    }

    public function storeQualification(Request $request, StaffRecord $staff): RedirectResponse
    {
        $this->authorize('update', $staff);
        $data = $request->validate([
            'qualification' => ['required', 'string', 'max:100'],
            'course' => ['nullable', 'string', 'max:150'],
            'institution' => ['nullable', 'string', 'max:150'],
            'year_obtained' => ['nullable', 'integer', 'min:1950', 'max:'.now()->year],
        ]);
        $staff->qualifications()->create($data);
        $this->log($request, $staff, 'qualification_added', 'Qualification added', ['qualification' => $data['qualification']]);

        return $this->back($staff, 'family', 'Qualification added.');
    }

    public function destroyQualification(Request $request, StaffRecord $staff, StaffQualification $qualification): RedirectResponse
    {
        $this->authorize('update', $staff);
        abort_unless($qualification->staff_record_id === $staff->id, 404);
        $qualification->delete();
        $this->log($request, $staff, 'qualification_removed', 'Qualification removed');

        return $this->back($staff, 'family', 'Qualification removed.');
    }

    /**
     * Adds to the career history. A promotion also updates the record's grade,
     * step, designation and rank (and so the login account), keeping the before/after.
     */
    public function storeHistory(Request $request, StaffRecord $staff): RedirectResponse
    {
        $this->authorize('update', $staff);
        $kinds = array_keys(HistoryKind::options());
        $promotion = $request->input('kind') === HistoryKind::Promotion->value;

        $data = $request->validate([
            'kind' => ['required', Rule::in($kinds)],
            'event_date' => ['required', 'date', 'before_or_equal:'.today()->addMonths(3)->toDateString()],
            'title' => [$promotion ? 'nullable' : 'required', 'string', 'max:200'],
            'details' => ['nullable', 'string', 'max:3000'],
            'reference' => ['nullable', 'string', 'max:80'],
            'new_grade_level' => [$promotion ? 'required' : 'nullable', 'integer', 'min:1', 'max:17'],
            'new_step' => ['nullable', 'integer', 'min:1', 'max:15'],
            'new_designation' => ['nullable', 'string', 'max:150'],
            'new_rank' => ['nullable', new Enum(Rank::class)],
        ], [], ['new_grade_level' => 'new grade level', 'event_date' => 'date']);

        DB::transaction(function () use ($request, $staff, $data, $promotion) {
            $extra = null;
            $title = $data['title'] ?? null;
            if ($promotion) {
                $before = ['grade_level' => $staff->grade_level, 'step' => $staff->step, 'designation' => $staff->designation, 'rank' => $staff->rank->value];
                $staff->grade_level = (int) $data['new_grade_level'];
                $staff->step = $data['new_step'] ?? 1;
                if (! empty($data['new_designation'])) {
                    $staff->designation = $data['new_designation'];
                }
                if (! empty($data['new_rank'])) {
                    $staff->rank = Rank::from($data['new_rank']);
                }
                $staff->date_of_present_appointment = $data['event_date'];
                $staff->updated_by = $request->user()->id;
                $staff->save();
                $after = ['grade_level' => $staff->grade_level, 'step' => $staff->step, 'designation' => $staff->designation, 'rank' => $staff->rank->value];
                $extra = ['before' => $before, 'after' => $after];
                $title ??= 'Promoted from GL '.($before['grade_level'] ?? '—').' to GL '.$staff->grade_level.($staff->designation ? ' ('.$staff->designation.')' : '');
            }

            $staff->history()->create([
                'kind' => $data['kind'],
                'event_date' => $data['event_date'],
                'title' => $title,
                'details' => $data['details'] ?? null,
                'reference' => $data['reference'] ?? null,
                'data' => $extra,
                'recorded_by' => $request->user()->id,
            ]);
            $this->log($request, $staff, 'history_added', 'Career history: '.HistoryKind::from($data['kind'])->label(), ['title' => $title]);
        });

        return $this->back($staff, 'history', $promotion ? 'Promotion recorded; the grade and designation are updated.' : 'Added to the career history.');
    }

    public function destroyHistory(Request $request, StaffRecord $staff, StaffHistory $history): RedirectResponse
    {
        $this->authorize('update', $staff);
        abort_unless($history->staff_record_id === $staff->id, 404);
        abort_if(in_array($history->kind, [HistoryKind::Promotion, HistoryKind::Status], true), 422,
            'Promotions and status changes stay on the record. Record a correcting entry instead.');
        $history->delete();
        $this->log($request, $staff, 'history_removed', 'Career history entry removed', ['title' => $history->title]);

        return $this->back($staff, 'history', 'Entry removed.');
    }

    public function storeDocument(Request $request, StaffRecord $staff): RedirectResponse
    {
        $this->authorize('update', $staff);
        $rules = Attachments::rules('files');
        $rules['files'][0] = 'required';
        $data = $request->validate($rules + [
            'category' => ['required', Rule::in(array_keys(Attachment::STAFF_CATEGORIES))],
        ], Attachments::messages('files'));

        foreach ($request->file('files') as $file) {
            Attachments::store($file, $staff, $request->user())->forceFill(['category' => $data['category']])->save();
        }
        $this->log($request, $staff, 'file_added', 'Added to the personnel file', ['category' => $data['category'], 'count' => count($request->file('files'))]);

        return $this->back($staff, 'file', 'Added to the personnel file.');
    }

    public function showDocument(Request $request, StaffRecord $staff, Attachment $attachment): Response
    {
        $this->authorize('viewSensitive', $staff);
        abort_unless($attachment->attachable_type === $staff->getMorphClass() && (int) $attachment->attachable_id === $staff->id, 404);
        abort_unless(Storage::disk($attachment->disk)->exists($attachment->path), 404);

        $inline = $request->boolean('inline') && ($attachment->isImage() || $attachment->mime === 'application/pdf');
        $this->log($request, $staff, 'file_opened', 'Opened a personnel file document', ['file' => $attachment->original_name]);

        $headers = [
            'Content-Type' => $attachment->mime,
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
        ];

        return $inline
            ? Storage::disk($attachment->disk)->response($attachment->path, $attachment->original_name, $headers)
            : Storage::disk($attachment->disk)->download($attachment->path, $attachment->original_name, $headers);
    }

    public function destroyDocument(Request $request, StaffRecord $staff, Attachment $attachment): RedirectResponse
    {
        $this->authorize('update', $staff);
        abort_unless($attachment->attachable_type === $staff->getMorphClass() && (int) $attachment->attachable_id === $staff->id, 404);
        $attachment->delete(); // soft delete: the file stays on disk for the record
        $this->log($request, $staff, 'file_removed', 'Removed from the personnel file', ['file' => $attachment->original_name]);

        return $this->back($staff, 'file', 'Removed from the personnel file.');
    }

    // ------------------------------------------------------------------------

    private function back(StaffRecord $staff, string $tab, string $message): RedirectResponse
    {
        return redirect()->to(route('hr.staff.show', $staff).'#'.$tab)->with('status', $message);
    }

    private function log(Request $request, StaffRecord $staff, string $event, string $text, array $props = []): void
    {
        activity('hr')->causedBy($request->user())->performedOn($staff)->event($event)->withProperties($props)->log($text);
    }
}
