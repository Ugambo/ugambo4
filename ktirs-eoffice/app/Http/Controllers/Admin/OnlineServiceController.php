<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\OnlineService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Links to the Service's online portals, shown on the landing page and used by its tax assistance. */
class OnlineServiceController extends Controller
{
    public function index(): View
    {
        return view('admin.online-services.index', ['services' => OnlineService::ordered()->get()]);
    }

    public function create(): View
    {
        $next = ((int) OnlineService::max('sort_order')) + 10;

        return view('admin.online-services.form', ['service' => new OnlineService(['icon' => 'globe', 'is_active' => true, 'sort_order' => $next])]);
    }

    public function store(Request $request): RedirectResponse
    {
        OnlineService::create($this->validated($request, new OnlineService));

        return redirect()->route('admin.online-services.index')->with('status', 'Online service added.');
    }

    public function edit(OnlineService $onlineService): View
    {
        return view('admin.online-services.form', ['service' => $onlineService]);
    }

    public function update(Request $request, OnlineService $onlineService): RedirectResponse
    {
        $onlineService->update($this->validated($request, $onlineService));

        return redirect()->route('admin.online-services.index')->with('status', 'Online service saved.');
    }

    public function destroy(OnlineService $onlineService): RedirectResponse
    {
        $onlineService->delete();

        return redirect()->route('admin.online-services.index')->with('status', 'Online service removed.');
    }

    private function validated(Request $request, OnlineService $service): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'url' => ['required', 'string', 'max:255', 'url:https,http'],
            'description' => ['nullable', 'string', 'max:400'],
            'icon' => ['required', Rule::in(array_keys(OnlineService::ICONS))],
            'key' => ['nullable', Rule::in(array_keys(OnlineService::KEYS)), Rule::unique('online_services', 'key')->ignore($service->id)],
            'sort_order' => ['required', 'integer', 'min:0', 'max:9999'],
            'show_in_shortcuts' => ['boolean'],
            'show_in_footer' => ['boolean'],
            'is_active' => ['boolean'],
        ], ['key.unique' => 'Another service already answers for this.']);

        foreach (['show_in_shortcuts', 'show_in_footer', 'is_active'] as $flag) {
            $data[$flag] = $request->boolean($flag);
        }
        $data['key'] = $data['key'] ?? null;

        return $data;
    }
}
