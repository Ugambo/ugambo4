<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Rank;
use App\Http\Controllers\Controller;
use App\Models\Delegation;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class DelegationController extends Controller
{
    public function index(Request $request): View
    {
        $show = $request->input('show', 'current');

        $delegations = Delegation::with(['principal', 'delegate', 'creator'])
            ->when($show === 'current', fn ($q) => $q->where('is_active', true)
                ->where(fn ($w) => $w->whereNull('ends_on')->orWhereDate('ends_on', '>=', now()->toDateString())))
            ->latest()
            ->paginate(25)->withQueryString();

        return view('admin.delegations.index', compact('delegations', 'show'));
    }

    public function create(): View
    {
        $levels = [Rank::ExecutiveChairman->value, Rank::ExecutiveDirector->value, Rank::Director->value, Rank::HeadOfDepartment->value];

        return view('admin.delegations.form', [
            'principals' => User::active()->whereIn('rank', $levels)->with('directorate')->orderBy('name')->get(),
            'delegates' => User::active()->with('directorate')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'principal_id' => ['required', 'integer', Rule::exists('users', 'id')->where('is_active', true)],
            'delegate_id' => ['required', 'integer', 'different:principal_id', Rule::exists('users', 'id')->where('is_active', true)],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'reason' => ['required', 'string', 'max:255'],
        ], ['delegate_id.different' => 'A person cannot delegate to themselves.']);

        Delegation::create($data + ['is_active' => true, 'created_by' => $request->user()->id]);

        return redirect()->route('admin.delegations.index')->with('status', 'Delegation saved. Actions by the delegate will show "on behalf of" the principal.');
    }

    public function revoke(Delegation $delegation): RedirectResponse
    {
        $delegation->update(['is_active' => false]);

        return back()->with('status', 'Delegation revoked.');
    }
}
