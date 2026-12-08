<?php

namespace App\Http\Controllers\Diary;

use App\Http\Controllers\Controller;
use App\Models\AppointmentRequest;
use App\Services\Diary\DiaryService;
use App\Support\DiaryAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Staff ask an office for an appointment; the office books it into the diary or declines. */
class AppointmentRequestController extends Controller
{
    public function __construct(private DiaryService $diary) {}

    public function index(Request $request): View
    {
        $office = DiaryController::office($request);
        $request->validate(['status' => ['nullable', Rule::in(['pending', 'answered'])]]);
        $pendingOnly = $request->input('status', 'pending') === 'pending';
        $requests = AppointmentRequest::where('office_id', $office->id)
            ->when($pendingOnly, fn ($q) => $q->pending(), fn ($q) => $q->where('status', '!=', AppointmentRequest::PENDING))
            ->with('requester.directorate', 'entry', 'responder')
            ->when($pendingOnly, fn ($q) => $q->orderBy('created_at'), fn ($q) => $q->latest('responded_at'))->paginate(30)->withQueryString();

        return view('diary.requests', [
            'office' => $office, 'offices' => DiaryAccess::viewableOffices($request->user()), 'requests' => $requests, 'pendingOnly' => $pendingOnly,
            'manages' => DiaryAccess::runsOffice($request->user(), $office->id),
            'pendingCount' => AppointmentRequest::where('office_id', $office->id)->pending()->count(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'office_id' => ['required', 'integer'],
            'subject' => ['required', 'string', 'max:200'],
            'purpose' => ['required', 'string', 'max:2000'],
            'preferred_on' => ['nullable', 'date', 'after_or_equal:today'],
            'preferred_time' => ['nullable', Rule::in(array_keys(AppointmentRequest::TIMES))],
            'minutes' => ['nullable', 'integer', Rule::in([15, 30, 45, 60, 90, 120])],
        ], ['preferred_on.after_or_equal' => 'The day cannot be in the past.'], ['office_id' => 'office', 'preferred_on' => 'day']);
        $this->diary->requestAppointment($data, $request->user());

        return back()->with('status', 'Your request has gone to the office. You will be told when it is booked.');
    }

    public function book(Request $request, AppointmentRequest $appointmentRequest): RedirectResponse
    {
        abort_unless(DiaryAccess::canAnswer($request->user(), $appointmentRequest), 403);
        $data = $request->validate([
            'date' => ['required', 'date', 'after_or_equal:today'],
            'from' => ['required', 'date_format:H:i'],
            'to' => ['required', 'date_format:H:i'],
            'location' => ['nullable', 'string', 'max:200'],
            'response' => ['nullable', 'string', 'max:500'],
            'anyway' => ['nullable', 'boolean'],
        ], ['date.after_or_equal' => 'The day cannot be in the past.'], ['from' => 'start time', 'to' => 'end time', 'response' => 'message']);
        $date = Carbon::parse($data['date'])->toDateString();
        $entry = $this->diary->book($appointmentRequest, [
            'starts_at' => $date.' '.$data['from'].':00', 'ends_at' => $date.' '.$data['to'].':00', 'location' => $data['location'] ?? null,
            'response' => $data['response'] ?? null, 'anyway' => $request->boolean('anyway'),
        ], $request->user());

        return back()->with('status', 'Booked for '.$entry->when().'. '.$appointmentRequest->requester->name.' has been told.');
    }

    public function decline(Request $request, AppointmentRequest $appointmentRequest): RedirectResponse
    {
        $data = $request->validate(['response' => ['required', 'string', 'max:500']], [], ['response' => 'reason']);
        $this->diary->decline($appointmentRequest, $data['response'], $request->user());

        return back()->with('status', 'Declined. '.$appointmentRequest->requester->name.' has been told.');
    }

    public function withdraw(Request $request, AppointmentRequest $appointmentRequest): RedirectResponse
    {
        $this->diary->withdraw($appointmentRequest, $request->user());

        return back()->with('status', 'Withdrawn.');
    }
}
