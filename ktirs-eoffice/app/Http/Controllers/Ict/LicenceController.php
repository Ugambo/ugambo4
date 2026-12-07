<?php

namespace App\Http\Controllers\Ict;

use App\Enums\LicenceKind;
use App\Http\Controllers\Controller;
use App\Models\IctLicence;
use App\Services\Ict\LicenceService;
use App\Support\IctAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Licences, subscriptions, domains and support contracts, with their renewals. */
class LicenceController extends Controller
{
    public function __construct(private LicenceService $service) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless(IctAccess::seesAll($user), 403);
        $show = $request->validate(['show' => ['nullable', 'in:current,lapsed,all']])['show'] ?? 'current';
        $licences = IctLicence::with('responsible')->when($show === 'current', fn ($q) => $q->active())->when($show === 'lapsed', fn ($q) => $q->where('is_active', false))
            ->orderBy('expires_on')->get();

        return view('ict.licences.index', ['licences' => $licences, 'show' => $show, 'officer' => IctAccess::isOfficer($user)]);
    }

    public function create(Request $request): View
    {
        abort_unless(IctAccess::isOfficer($request->user()), 403);

        return view('ict.licences.form', ['licence' => new IctLicence, 'kinds' => LicenceKind::options(), 'team' => IctAccess::team()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $licence = $this->service->create($request->validate($this->rules()), $request->user());

        return redirect()->route('ict.licences.show', $licence)->with('status', 'Licence added.');
    }

    public function show(Request $request, IctLicence $licence): View
    {
        $user = $request->user();
        abort_unless(IctAccess::seesAll($user), 403);
        $licence->load('responsible', 'creator', 'renewals.user');

        return view('ict.licences.show', ['licence' => $licence, 'officer' => IctAccess::isOfficer($user), 'manager' => IctAccess::isManager($user)]);
    }

    public function edit(Request $request, IctLicence $licence): View
    {
        abort_unless(IctAccess::isOfficer($request->user()), 403);

        return view('ict.licences.form', ['licence' => $licence, 'kinds' => LicenceKind::options(), 'team' => IctAccess::team()]);
    }

    public function update(Request $request, IctLicence $licence): RedirectResponse
    {
        $this->service->update($licence, $request->validate($this->rules()), $request->user());

        return redirect()->route('ict.licences.show', $licence)->with('status', 'Saved.');
    }

    public function renew(Request $request, IctLicence $licence): RedirectResponse
    {
        $data = $request->validate([
            'starts_on' => ['required', 'date'], 'expires_on' => ['required', 'date'], 'cost' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'reference' => ['nullable', 'string', 'max:100'], 'note' => ['nullable', 'string', 'max:1000'],
        ]);
        $this->service->renew($licence, $data, $request->user());

        return back()->with('status', 'Renewal recorded.');
    }

    public function lapse(Request $request, IctLicence $licence): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:1000']], ['note.required' => 'Say why it is not renewed.']);
        $this->service->lapse($licence, $data['note'], $request->user());

        return back()->with('status', 'Marked as not renewed.');
    }

    public function destroy(Request $request, IctLicence $licence): RedirectResponse
    {
        $this->service->delete($licence, $request->user());

        return redirect()->route('ict.licences.index')->with('status', 'Licence entry deleted.');
    }

    private function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'], 'kind' => ['required', Rule::enum(LicenceKind::class)], 'vendor' => ['nullable', 'string', 'max:255'],
            'reference' => ['nullable', 'string', 'max:100'], 'seats' => ['nullable', 'integer', 'min:1', 'max:100000'], 'starts_on' => ['nullable', 'date'],
            'expires_on' => ['required', 'date'], 'cost' => ['nullable', 'numeric', 'min:0', 'max:9999999999'], 'responsible_id' => ['nullable', 'integer', 'exists:users,id'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
