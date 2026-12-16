<?php

namespace App\Http\Controllers\Intelligence;

use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\IntelTip;
use App\Services\Intel\IntelService;
use App\Support\Attachments;
use App\Support\IntelAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Information given to Intelligence & Investigation. Anyone may give it and follow what became of their own;
 * the head of the unit (or the EC) sees all of it and opens a case from it or files it.
 */
class TipController extends Controller
{
    public function __construct(private IntelService $intel) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $handles = IntelAccess::handlesTips($user);
        $status = $request->validate(['status' => ['nullable', 'in:received,case_opened,filed,all']])['status'] ?? ($handles ? 'received' : 'all');

        $tips = IntelTip::query()->with('reporter', 'handler')
            ->when(! $handles, fn ($q) => $q->where('reporter_id', $user->id))
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->latest('id')->paginate(25)->withQueryString();

        return view('intelligence.tips.index', ['tips' => $tips, 'handles' => $handles, 'status' => $status]);
    }

    public function create(): View
    {
        return view('intelligence.tips.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:200'], 'details' => ['required', 'string', 'max:10000'],
            'about' => ['nullable', 'string', 'max:200'], 'hide_name' => ['nullable', 'boolean'],
        ] + Attachments::rules('papers'), Attachments::messages('papers'));
        $tip = $this->intel->giveTip($request->user(), $data, $request->file('papers', []));

        return redirect()->route('intelligence.tips.show', $tip)->with('status', 'Thank you. Your information was received as '.$tip->number.'.');
    }

    public function show(Request $request, IntelTip $tip): View
    {
        $user = $request->user();
        abort_unless(IntelAccess::seesTip($user, $tip), 403);
        $tip->load('reporter', 'handler', 'attachments', 'intelCase');
        $handles = IntelAccess::handlesTips($user);

        return view('intelligence.tips.show', [
            'tip' => $tip, 'handles' => $handles,
            'caseVisible' => $tip->intelCase && IntelAccess::seesCase($user, $tip->intelCase),
        ]);
    }

    public function file(Request $request, IntelTip $tip): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:500']]);
        $this->intel->fileTip($tip, $data['note'], $request->user());

        return redirect()->route('intelligence.tips.index')->with('status', 'Filed: no case opened.');
    }

    public function paper(Request $request, IntelTip $tip, Attachment $attachment): Response
    {
        abort_unless(IntelAccess::seesTip($request->user(), $tip), 403);
        $belongs = $attachment->attachable_type === IntelTip::class && (int) $attachment->attachable_id === $tip->id;
        abort_unless($belongs && Storage::disk($attachment->disk)->exists($attachment->path), 404);

        return Storage::disk($attachment->disk)->download($attachment->path, $attachment->original_name, [
            'Content-Type' => $attachment->mime, 'Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
