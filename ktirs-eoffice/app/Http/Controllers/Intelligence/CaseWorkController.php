<?php

namespace App\Http\Controllers\Intelligence;

use App\Http\Controllers\Controller;
use App\Models\IntelCase;
use App\Models\IntelCustody;
use App\Models\IntelEscalation;
use App\Models\IntelEvidence;
use App\Models\IntelFinding;
use App\Models\IntelReport;
use App\Models\User;
use App\Services\Intel\IntelService;
use App\Support\Attachments;
use App\Support\IntelAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Work on a case: evidence and its chain of custody, field reports, findings and escalations. */
class CaseWorkController extends Controller
{
    public function __construct(private IntelService $intel) {}

    public function storeEvidence(Request $request, IntelCase $case): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys(IntelEvidence::KINDS))], 'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:5000'], 'source' => ['nullable', 'string', 'max:200'], 'location' => ['nullable', 'string', 'max:200'],
            'collected_on' => ['required', 'date'],
        ] + Attachments::rules('papers'), Attachments::messages('papers'), ['collected_on' => 'date collected']);
        $item = $this->intel->addEvidence($case, $data, $request->user(), $request->file('papers', []));

        return redirect()->route('intelligence.evidence.show', [$case, $item])->with('status', 'Evidence '.$item->number.' logged.');
    }

    public function evidence(Request $request, IntelCase $case, IntelEvidence $evidence): View
    {
        $user = $request->user();
        abort_unless($evidence->intel_case_id === $case->id && IntelAccess::seesCase($user, $case), 404);
        $evidence->load('collector', 'holder', 'attachments', 'custody.toUser', 'custody.recorder');
        $contributes = IntelAccess::canContribute($user, $case);

        return view('intelligence.evidence', [
            'case' => $case, 'item' => $evidence, 'contributes' => $contributes, 'actions' => collect(IntelCustody::ACTIONS)->except('received')->all(),
            'people' => $contributes ? User::active()->whereKeyNot($case->subject_user_id ?? 0)->orderBy('name')->get()
                ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'detail' => $u->designation ?: $u->rank->label()])->all() : [],
        ]);
    }

    public function custody(Request $request, IntelCase $case, IntelEvidence $evidence): RedirectResponse
    {
        abort_unless($evidence->intel_case_id === $case->id, 404);
        $data = $request->validate([
            'action' => ['required', Rule::in(array_keys(IntelCustody::ACTIONS))], 'to_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'to_name' => ['nullable', 'string', 'max:150'], 'note' => ['nullable', 'string', 'max:500'], 'happened_at' => ['nullable', 'date'],
        ], [], ['to_user_id' => 'member of staff', 'to_name' => 'name', 'happened_at' => 'time']);
        $line = $this->intel->recordCustody($evidence, $data, $request->user());

        return back()->with('status', $line->label().' recorded.');
    }

    public function storeReport(Request $request, IntelCase $case): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'], 'report_on' => ['required', 'date'], 'location' => ['nullable', 'string', 'max:200'],
            'activity' => ['required', 'string', 'max:10000'], 'observations' => ['required', 'string', 'max:10000'], 'recommendation' => ['nullable', 'string', 'max:5000'],
        ] + Attachments::rules('papers'), Attachments::messages('papers'), ['report_on' => 'date']);
        $report = $this->intel->addReport($case, $data, $request->user(), $request->file('papers', []));

        return redirect()->to(route('intelligence.cases.show', $case).'#reports')->with('status', 'Field report '.$report->number.' added.');
    }

    public function reviewReport(Request $request, IntelCase $case, IntelReport $report): RedirectResponse
    {
        abort_unless($report->intel_case_id === $case->id, 404);
        $data = $request->validate(['decision' => ['required', 'in:accept,return'], 'review_note' => ['nullable', 'string', 'max:500']]);
        $this->intel->reviewReport($report, $data['decision'] === 'accept', $data['review_note'] ?? null, $request->user());

        return redirect()->to(route('intelligence.cases.show', $case).'#reports')->with('status', $data['decision'] === 'accept' ? 'Report accepted.' : 'Report returned.');
    }

    public function storeFinding(Request $request, IntelCase $case): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'], 'description' => ['required', 'string', 'max:10000'],
            'severity' => ['required', Rule::in(array_keys(IntelFinding::SEVERITIES))], 'recommendation' => ['nullable', 'string', 'max:5000'],
            'evidence_ids' => ['nullable', 'array'], 'evidence_ids.*' => ['integer'],
        ]);
        $this->intel->addFinding($case, $data, $request->user());

        return redirect()->to(route('intelligence.cases.show', $case).'#findings')->with('status', 'Finding recorded.');
    }

    public function decideFinding(Request $request, IntelCase $case, IntelFinding $finding): RedirectResponse
    {
        abort_unless($finding->intel_case_id === $case->id, 404);
        $data = $request->validate(['status' => ['required', 'in:substantiated,unsubstantiated']]);
        $this->intel->decideFinding($finding, $data['status'], $request->user());

        return redirect()->to(route('intelligence.cases.show', $case).'#findings')->with('status', 'Finding decided.');
    }

    public function escalate(Request $request, IntelCase $case): RedirectResponse
    {
        $data = $request->validate([
            'to' => ['required', 'in:staff,body'], 'to_user_id' => ['nullable', 'required_if:to,staff', 'integer', 'exists:users,id'],
            'to_body' => ['nullable', 'required_if:to,body', 'string', 'max:150'], 'reason' => ['required', 'string', 'max:5000'],
            'reference' => ['nullable', 'string', 'max:100'],
        ], ['to_user_id.required_if' => 'Choose the member of staff.', 'to_body.required_if' => 'Say which body.']);
        if ($data['to'] === 'staff') {
            $data['to_body'] = null;
        } else {
            $data['to_user_id'] = null;
        }
        $e = $this->intel->escalate($case, $data, $request->user());

        return redirect()->to(route('intelligence.cases.show', $case).'#escalations')->with('status', 'Escalated to '.$e->toName().'.');
    }

    public function answer(Request $request, IntelCase $case, IntelEscalation $escalation): RedirectResponse
    {
        abort_unless($escalation->intel_case_id === $case->id, 404);
        $data = $request->validate(['step' => ['required', 'in:acknowledge,action'], 'response' => ['nullable', 'required_if:step,action', 'string', 'max:5000']],
            ['response.required_if' => 'Say what was done.']);
        $data['step'] === 'acknowledge'
            ? $this->intel->acknowledge($escalation, $request->user())
            : $this->intel->recordAction($escalation, $data['response'], $request->user());

        return redirect()->to(route('intelligence.cases.show', $case).'#escalations')->with('status', $data['step'] === 'acknowledge' ? 'Acknowledged.' : 'Action recorded.');
    }
}
