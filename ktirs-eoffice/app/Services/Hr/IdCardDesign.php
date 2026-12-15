<?php

namespace App\Services\Hr;

use App\Enums\Rank;
use App\Models\IdCard;
use App\Models\Setting;
use App\Models\StaffRecord;
use App\Models\User;
use App\Services\DocumentPdfService;

/**
 * The staff ID card: a portrait CR80 card (54 × 85.6 mm) in the design of the earlier KTIRS-DAS system,
 * front and back. The same Blade partials draw the PDF and the preview on the card's page.
 * Colours, wording and the signatory are settings (Admin → Settings → ID card design).
 */
class IdCardDesign
{
    public function __construct(private DocumentPdfService $pdfs) {}

    /**
     * What a card shows, read from the HR record now. Fixed on the card when it is printed.
     *
     * @return array<string, string|null>
     */
    public function details(StaffRecord $staff): array
    {
        $staff->loadMissing('directorate.executiveDirectorate', 'department', 'nextOfKin');
        $directorate = $staff->directorate;
        $kin = $staff->nextOfKin->first();

        return [
            'name' => trim(($staff->title ? $staff->title.' ' : '').$staff->first_name.' '.($staff->other_names ? mb_substr($staff->other_names, 0, 1).'. ' : '').$staff->surname),
            'staff_number' => $staff->file_number,
            'designation' => $staff->designation ?: $staff->rank?->label(),
            // KTIRS's own words: the ED-level Directorate, then its department and unit
            'directorate' => $directorate?->executiveDirectorate?->name ?? ($directorate?->reportsToEc() ? 'Office of the Executive Chairman' : null),
            'department' => $directorate?->name,
            'unit' => $staff->department?->name,
            'grade' => $staff->grade_level,
            'gender' => $staff->gender,
            'employed_on' => $staff->date_of_first_appointment?->format('d/m/Y'),
            'blood_group' => $staff->blood_group,
            'emergency_name' => $kin ? $kin->name.($kin->relationship ? ' ('.$kin->relationship.')' : '') : null,
            'emergency_phone' => $kin?->phone,
        ];
    }

    /**
     * One card ready to draw. A printed card shows what was fixed when it was printed; a card printed
     * before Phase 23 lacks the newer lines, which are read from the record.
     *
     * @return array<string, mixed>
     */
    public function item(IdCard $card): array
    {
        $staff = $card->staff;
        $live = $staff ? $this->details($staff) : [];
        $printed = $card->printed_at !== null;

        return [
            'card' => $card,
            'd' => $printed ? array_merge($live, array_filter((array) $card->details, fn ($v) => $v !== null && $v !== '')) : $live,
            'photo' => $this->pdfs->privateImageDataUri($staff?->photo_path),
            'initials' => $staff?->initials() ?? '',
            'qr' => $this->pdfs->qr(route('id-cards.verify', $card->verification_code)),
            'preview' => ! $printed,
        ];
    }

    /**
     * The parts that are the same on every card: the Service's details, colours, bands and signatory.
     *
     * @return array<string, mixed>
     */
    public function context(): array
    {
        $primary = $this->colour('id_card_primary', '#1266B1');
        $dark = $this->colour('id_card_dark', '#103B68');

        return [
            'org' => [
                'name' => Setting::get('org_name'), 'short' => Setting::get('org_short_name'), 'address' => Setting::get('org_address'),
                'phone' => Setting::get('org_phone'), 'website' => Setting::get('org_website'), 'email' => Setting::get('org_email'),
            ],
            'logo' => $this->pdfs->logoDataUri(),
            'design' => [
                'primary' => $primary,
                'dark' => $dark,
                'heading' => (string) Setting::get('id_card_heading'),
                'terms' => (string) Setting::get('id_card_terms'),
                'signatory' => Setting::get('id_card_signatory_name') ?: User::active()->ofRank(Rank::ExecutiveChairman)->value('name'),
                'signatory_title' => (string) Setting::get('id_card_signatory_title', 'Executive Chairman'),
                'signature' => $this->pdfs->privateImageDataUri(Setting::get('id_card_signature_path')),
                'band_top' => $this->band(540, 190, $dark, $primary, [[430, 0], [540, 0], [540, 190], [375, 190]]),
                'band_foot' => $this->band(540, 90, $primary, $dark, [[0, 0], [300, 0], [250, 90], [0, 90]]),
                'band_back' => $this->band(540, 230, $dark, $primary, [[0, 0], [540, 0], [540, 70], [0, 110]]),
                'photo_bg' => $this->band(200, 240, $dark, $primary, [[0, 240], [200, 0], [200, 240]]),
            ],
        ];
    }

    private function colour(string $key, string $default): string
    {
        $value = (string) Setting::get($key, $default);

        return preg_match('/^#[0-9A-Fa-f]{6}$/', $value) ? $value : $default;
    }

    /**
     * A band in two colours split by a slant, as an SVG image: dompdf draws images, not CSS clip paths.
     *
     * @param  list<array{int, int}>  $shape  the part in the second colour
     */
    private function band(int $w, int $h, string $base, string $over, array $shape): string
    {
        $points = fn (array $pts) => implode(' ', array_map(fn ($p) => $p[0].','.$p[1], $pts));
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="'.$w.'" height="'.$h.'" viewBox="0 0 '.$w.' '.$h.'" preserveAspectRatio="none">'
            .'<rect width="'.$w.'" height="'.$h.'" fill="'.$base.'"/>'
            .'<polygon points="'.$points($shape).'" fill="'.$over.'"/>'
            .'</svg>';

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }
}
