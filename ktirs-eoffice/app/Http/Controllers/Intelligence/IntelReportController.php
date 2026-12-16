<?php

namespace App\Http\Controllers\Intelligence;

use App\Enums\IntelCaseStatus;
use App\Enums\IntelOutcome;
use App\Http\Controllers\Controller;
use App\Models\IntelCase;
use App\Models\IntelEscalation;
use App\Models\IntelTip;
use App\Services\Intel\IntelService;
use App\Support\IntelAccess;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The unit's figures for the EC and the head: cases by status, kind and outcome, ageing, information and escalations. */
class IntelReportController extends Controller
{
    public function __invoke(Request $request): View
    {
        $user = $request->user();
        abort_unless(IntelAccess::isManager($user), 403);
        $year = (int) ($request->validate(['year' => ['nullable', 'integer', 'min:2020', 'max:2100']])['year'] ?? now()->year);
        $base = fn () => IntelAccess::scopeCases(IntelCase::query(), $user);
        $opened = $base()->whereYear('created_at', $year);

        $live = $base()->whereIn('status', ['open', 'investigating', 'review'])->get(['id', 'created_at', 'target_on', 'status']);
        $ageing = ['Under 30 days' => 0, '30 to 90 days' => 0, '90 to 180 days' => 0, 'Over 180 days' => 0];
        foreach ($live as $c) {
            $days = $c->created_at->diffInDays(now());
            $ageing[$days < 30 ? 'Under 30 days' : ($days < 90 ? '30 to 90 days' : ($days < 180 ? '90 to 180 days' : 'Over 180 days'))]++;
        }

        return view('intelligence.report', [
            'year' => $year,
            'byStatus' => collect(IntelCaseStatus::cases())->mapWithKeys(fn ($s) => [$s->label() => (clone $opened)->where('status', $s->value)->count()]),
            'byKind' => collect(IntelService::KINDS)->map(fn ($label, $k) => (clone $opened)->where('kind', $k)->count())->filter()->sortDesc(),
            'byOutcome' => collect(IntelOutcome::cases())->mapWithKeys(fn ($o) => [$o->label() => $base()->where('outcome', $o->value)->whereYear('closed_at', $year)->count()]),
            'total' => (clone $opened)->count(),
            'ageing' => $ageing,
            'overdue' => $live->filter(fn ($c) => $c->target_on && $c->status !== IntelCaseStatus::Review && $c->target_on->lt(today()))->count(),
            'tips' => [
                'Received' => IntelTip::whereYear('created_at', $year)->count(),
                'Waiting' => IntelTip::where('status', 'received')->count(),
                'Became cases' => IntelTip::whereYear('created_at', $year)->where('status', 'case_opened')->count(),
                'Filed' => IntelTip::whereYear('created_at', $year)->where('status', 'filed')->count(),
            ],
            'escalations' => IntelEscalation::with('intelCase', 'toUser')->where('status', '!=', 'actioned')
                ->whereIn('intel_case_id', $base()->select('id'))->oldest()->get(),
        ]);
    }
}
