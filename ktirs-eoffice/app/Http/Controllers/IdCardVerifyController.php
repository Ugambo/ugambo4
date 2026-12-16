<?php

namespace App\Http\Controllers;

use App\Models\IdCard;
use App\Models\Setting;
use App\Support\IdCardAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * /id/{code}: the QR code on a staff ID card leads here. It says whether the card is valid and whose it is
 * (name, designation, department, staff number). The photo is shown only to signed-in staff. In "login"
 * verification mode the page requires sign-in.
 */
class IdCardVerifyController extends Controller
{
    public function __invoke(Request $request, string $code): View|RedirectResponse
    {
        if (Setting::get('verify_mode', 'public') === 'login' && ! $request->user()) {
            return redirect()->guest(route('login'));
        }
        $card = IdCard::with('staff')->where('verification_code', strtoupper($code))->first();
        activity('id_cards')->causedBy($request->user())->when($card, fn ($log) => $log->performedOn($card))->event('verified')
            ->withProperties(['code' => $code, 'ip' => $request->ip(), 'public' => ! $request->user(), 'found' => (bool) $card])->log('ID card checked');

        return view('verify.id-card', [
            'card' => $card, 'code' => strtoupper($code),
            'showPhoto' => $card && $request->user() !== null && $card->staff?->photo_path,
            'canOpen' => $card && $request->user() && IdCardAccess::canSee($request->user(), $card),
        ]);
    }

    /**
     * /id_verify.php?token=…: the QR code on a card printed by the old system (KTIRS-DAS) leads here once the e-Office
     * takes its web address. A card brought across by the import keeps its old token, so the check still works.
     */
    public function legacy(Request $request): View|RedirectResponse
    {
        $token = strtolower((string) $request->query('token', ''));
        $card = preg_match('/^[a-f0-9]{32}$/', $token) === 1 ? IdCard::where('details->legacy_token', $token)->first() : null;
        if ($card) {
            return redirect()->route('id-cards.verify', $card->verification_code);
        }
        if (Setting::get('verify_mode', 'public') === 'login' && ! $request->user()) {
            return redirect()->guest(route('login'));
        }

        return view('verify.id-card', ['card' => null, 'code' => '', 'showPhoto' => false, 'canOpen' => false]);
    }

    /** The holder's photo on the HR record, for signed-in staff checking a card. */
    public function photo(Request $request, string $code): Response
    {
        $card = IdCard::with('staff')->where('verification_code', strtoupper($code))->whereNotNull('printed_at')->firstOrFail();
        $path = $card->staff?->photo_path;
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, 'photo.jpg', [
            'Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, max-age=600', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
