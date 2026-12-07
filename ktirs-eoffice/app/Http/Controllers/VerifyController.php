<?php

namespace App\Http\Controllers;

use App\Models\Circular;
use App\Models\DocumentPdf;
use App\Models\Setting;
use App\Models\TccApplication;
use App\Services\DocumentPdfService;
use App\Support\TaxAdminAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * /verify/{code}: confirms a signed PDF is genuine. In "public" mode anyone
 * with the code sees only the reference, date, signatories and status; staff
 * who may read the document also get a link to it. In "login" mode the page
 * requires sign-in. A PDF file can be checked byte-for-byte against the record.
 */
class VerifyController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        if ($redirect = $this->requireLogin($request)) {
            return $redirect;
        }
        if ($request->filled('code')) {
            return redirect()->route('verify.show', DocumentPdfService::normaliseCode((string) $request->query('code')));
        }

        return view('verify.index');
    }

    public function show(Request $request, string $code): View|RedirectResponse
    {
        if ($redirect = $this->requireLogin($request)) {
            return $redirect;
        }

        $code = DocumentPdfService::normaliseCode($code);
        $pdf = DocumentPdf::with('document.signatures', 'document.pdfs')->where('verification_code', $code)->first();
        if (! $pdf && ($circular = $this->circular($code))) {
            activity('circulars')->causedBy($request->user())->performedOn($circular)->event('verified')
                ->withProperties(['code' => $code, 'ip' => $request->ip(), 'public' => ! $request->user()])->log('Verification page opened');

            return view('verify.circular', $this->circularDetails($request, $circular));
        }

        if (! $pdf && ($tcc = TccApplication::with('taxpayer')->where('verify_code', $code)->first())) {
            activity('tax_admin')->causedBy($request->user())->performedOn($tcc)->event('verified')
                ->withProperties(['code' => $code, 'ip' => $request->ip(), 'public' => ! $request->user()])->log('Verification page opened');

            return view('verify.tcc', ['app' => $tcc, 'canOpen' => $request->user() && TaxAdminAccess::canSeeOffice($request->user(), $tcc->revenue_centre_id)]);
        }

        if ($pdf) {
            activity('documents')->causedBy($request->user())->performedOn($pdf->document)->event('verified')
                ->withProperties(['code' => $code, 'ip' => $request->ip(), 'public' => ! $request->user()])
                ->log('Verification page opened');
        }

        return view('verify.show', $this->details($request, $code, $pdf));
    }

    public function check(Request $request, string $code): View|RedirectResponse
    {
        if ($redirect = $this->requireLogin($request)) {
            return $redirect;
        }
        $request->validate(['file' => ['required', 'file', 'max:20480', 'mimes:pdf']], ['file.mimes' => 'Choose the PDF file you received.']);

        $code = DocumentPdfService::normaliseCode($code);
        $pdf = DocumentPdf::with('document.signatures', 'document.pdfs')->where('verification_code', $code)->first();
        $hash = hash_file('sha256', $request->file('file')->getRealPath());
        if (! $pdf && ($circular = $this->circular($code))) {
            return view('verify.circular', $this->circularDetails($request, $circular) + [
                'fileChecked' => true,
                'fileMatches' => $circular->pdf_sha256 && hash_equals($circular->pdf_sha256, $hash),
            ]);
        }

        return view('verify.show', $this->details($request, $code, $pdf) + [
            'fileChecked' => true,
            'fileMatches' => $pdf && hash_equals($pdf->sha256, $hash),
        ]);
    }

    private function circular(string $code): ?Circular
    {
        return Circular::with('issuer')->where('verification_code', $code)->where('status', '!=', 'draft')->first();
    }

    private function circularDetails(Request $request, Circular $circular): array
    {
        return ['circular' => $circular, 'canOpen' => $request->user()?->can('view', $circular) ?? false];
    }

    private function details(Request $request, string $code, ?DocumentPdf $pdf): array
    {
        if (! $pdf) {
            return ['code' => $code, 'pdf' => null];
        }

        $document = $pdf->document;
        // The signatures this version carries (those made up to and including its own)
        $signatures = $document->signatures->filter(fn ($s) => $s->id <= ($pdf->signature_id ?? PHP_INT_MAX))->values();
        $canOpen = $request->user()?->can('view', $document) ?? false;
        $latest = $document->pdfs->max('version');

        return [
            'code' => $code,
            'pdf' => $pdf,
            'document' => $document,
            'latestVersion' => $latest,
            'isLatest' => $pdf->version === $latest,
            // Signatories of confidential documents are shown only to people who may read them
            'signatures' => $document->is_confidential && ! $canOpen ? collect() : $signatures,
            'canOpen' => $canOpen,
        ];
    }

    private function requireLogin(Request $request): ?RedirectResponse
    {
        if (Setting::get('verify_mode', 'public') === 'login' && ! $request->user()) {
            return redirect()->guest(route('login'));
        }

        return null;
    }
}
