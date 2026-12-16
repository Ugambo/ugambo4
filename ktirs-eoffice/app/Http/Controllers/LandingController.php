<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\Directorate;
use App\Models\ExecutiveDirectorate;
use App\Models\LeadershipProfile;
use App\Models\OnlineService;
use App\Models\Setting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

/**
 * The public landing page at the e-Office address: the Service, its leadership, its structure,
 * its online services and a Staff login button. Turned off under Admin → Settings → Landing page.
 */
class LandingController extends Controller
{
    public function __invoke(): View|RedirectResponse
    {
        if (! (int) Setting::get('landing_enabled', '1') || ! Schema::hasTable('online_services')) {
            return redirect()->route(auth()->check() ? 'dashboard' : 'login');
        }

        $leaders = LeadershipProfile::where('is_published', true)->with('executiveDirectorate')->get()->keyBy('slot');
        $eds = ExecutiveDirectorate::active()->ordered()->get();

        $structure = collect();
        $areaOffices = collect();
        if ((int) Setting::get('landing_show_structure', '1')) {
            $structure = ExecutiveDirectorate::active()->ordered()
                ->with(['departments' => fn ($q) => $q->where('is_active', true)->with(['topUnits' => fn ($u) => $u->where('is_active', true)->where('type', 'unit')])])
                ->get();
            $ecOffice = Directorate::active()->ordered()->whereNull('executive_directorate_id')
                ->with(['topUnits' => fn ($u) => $u->where('is_active', true)->where('type', 'unit')])->get();
            if ($ecOffice->isNotEmpty()) {
                $structure->prepend((new ExecutiveDirectorate(['name' => 'Office of the Executive Chairman', 'abbreviation' => 'EC']))->setRelation('departments', $ecOffice));
            }
            $areaOffices = Department::active()->where('type', 'area_office')->orderBy('name')->get(['id', 'name', 'location']);
        }

        $services = OnlineService::active()->ordered()->get();

        return view('landing', [
            'orgName' => (string) Setting::get('org_name'),
            'orgShort' => (string) Setting::get('org_short_name'),
            'state' => (string) Setting::get('state_name'),
            'heroTitle' => Setting::get('landing_hero_title') ?: Setting::get('org_name'),
            'heroSubtitle' => (string) Setting::get('landing_hero_subtitle'),
            'heroText' => (string) Setting::get('landing_hero_text'),
            'about' => (string) Setting::get('landing_about'),
            'officeHours' => (string) Setting::get('landing_office_hours'),
            'footerText' => (string) Setting::get('landing_footer_text'),
            'email' => (string) Setting::get('org_email'),
            'phone' => (string) Setting::get('org_phone'),
            'address' => (string) Setting::get('org_address'),
            'website' => (string) Setting::get('org_website'),
            'hasGovLogo' => (bool) Setting::get('government_logo_path'),
            'hasHero' => (bool) Setting::get('landing_hero_path'),
            'governor' => $leaders[LeadershipProfile::GOVERNOR] ?? null,
            'chairman' => $leaders[LeadershipProfile::CHAIRMAN] ?? null,
            'directors' => $eds->map(fn ($ed) => $leaders[LeadershipProfile::edSlot($ed)] ?? null)->filter()->values(),
            'structure' => $structure,
            'areaOffices' => $areaOffices,
            'services' => $services,
            'portals' => $services->whereNotNull('key')->mapWithKeys(fn ($s) => [$s->key => ['name' => $s->name, 'url' => $s->url]]),
            'taxAssistance' => (bool) (int) Setting::get('landing_tax_assistance', '1'),
        ]);
    }
}
