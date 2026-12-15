<?php

namespace Tests\Feature\Hr;

use App\Enums\IdCardKind;
use App\Enums\IdCardStatus;
use App\Enums\Rank;
use App\Models\Directorate;
use App\Models\IdCard;
use App\Models\Setting;
use App\Models\StaffRecord;
use App\Models\User;
use App\Notifications\OfficeNotice;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Documents\DocumentTestCase;

/**
 * Officers ask for an ID card; HR approves, prints (with the photo on the HR record) and hands it over. The QR code
 * on the card opens a public page saying whether it is valid.
 */
class IdCardTest extends DocumentTestCase
{
    /** @var array<int, StaffRecord> user id => record */
    private array $records = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-07 09:00');
        Storage::fake('local');
        config(['eoffice.hr_department' => 'HCMD']);
        $hcmd = Directorate::factory()->create(['name' => 'Human Capital Management', 'abbreviation' => 'HCMD', 'supervising_ed_id' => $this->ed->id]);
        $hcmd->update(['head_user_id' => $this->userOfRank(Rank::Director, ['name' => 'Director HCM', 'directorate_id' => $hcmd->id])->id]);
        foreach ([$this->staffA, $this->staffA2, $this->staffB] as $u) {
            $this->records[$u->id] = StaffRecord::factory()->create([
                'user_id' => $u->id, 'file_number' => 'KT'.$u->id, 'surname' => explode(' ', $u->name)[1] ?? 'Officer', 'first_name' => explode(' ', $u->name)[0],
                'rank' => $u->rank, 'directorate_id' => $u->directorate_id, 'department_id' => $u->department_id, 'status' => 'active', 'designation' => 'Tax Officer',
            ]);
        }
        Notification::fake();
    }

    private function givePhoto(User $u): void
    {
        $path = 'staff-photos/'.$u->id.'.jpg';
        Storage::disk('local')->put($path, UploadedFile::fake()->image('p.jpg', 60, 80)->getContent());
        $this->records[$u->id]->forceFill(['photo_path' => $path])->save();
    }

    public function test_an_officer_asks_and_hr_approves_prints_and_hands_over(): void
    {
        $this->actingAs($this->staffA)->get(route('hr.id-cards.index'))->assertOk()->assertSee('Ask for a card');
        $this->actingAs($this->staffA)->post(route('hr.id-cards.store'), ['note' => 'First card'])->assertSessionHasNoErrors();
        $card = IdCard::firstOrFail();
        $this->assertSame([IdCardStatus::Requested, IdCardKind::New, null], [$card->status, $card->kind, $card->number]);
        $this->actingAs($this->staffA)->post(route('hr.id-cards.store'), [])->assertSessionHasErrors('reason');
        $this->actingAs($this->staffA)->post(route('hr.id-cards.decide', $card), ['action' => 'approve'])->assertForbidden();
        $this->actingAs($this->staffB)->get(route('hr.id-cards.show', $card))->assertForbidden();

        $this->actingAs($this->hr)->get(route('hr.id-cards.index'))->assertOk()->assertSee('Staff A');
        $this->actingAs($this->hr)->post(route('hr.id-cards.decide', $card), ['action' => 'approve'])->assertSessionHasNoErrors();
        $card->refresh();
        $this->assertSame(IdCardStatus::Approved, $card->status);
        $this->assertSame('KTIRS/ID/00001', $card->number);

        // No photo yet
        $this->actingAs($this->hr)->post(route('hr.id-cards.print'), ['cards' => [$card->id]])->assertSessionHasErrors('cards');
        $this->givePhoto($this->staffA);
        $this->actingAs($this->hr)->post(route('hr.id-cards.print'), ['cards' => [$card->id]])->assertOk()->assertHeader('content-type', 'application/pdf');
        $card->refresh();
        $this->assertSame(IdCardStatus::Printed, $card->status);
        $this->assertSame(['2026-12-07', '2030-12-06'], [$card->issued_on->toDateString(), $card->expires_on->toDateString()]);
        $this->assertSame('Tax Officer', $card->details['designation'] ?? null);
        $this->actingAs($this->staffA)->get(route('hr.id-cards.view', $card))->assertOk()->assertHeader('content-type', 'application/pdf');

        $this->get(route('id-cards.verify', $card->verification_code))->assertOk()->assertSee('Not yet handed over');
        $this->actingAs($this->hr)->post(route('hr.id-cards.hand-over', $card))->assertSessionHasNoErrors();
        $this->assertSame(IdCardStatus::Issued, $card->refresh()->status);
        $this->actingAs($this->staffA)->get(route('hr.id-cards.show', $card))->assertOk()->assertSee('Valid until 6 Dec 2030');

        auth()->logout();
        $this->get(route('id-cards.verify', $card->verification_code))->assertOk()->assertSee('Valid until 6 Dec 2030')->assertSee('Staff A')->assertDontSee('/photo', false);
        $this->get(route('id-cards.verify.photo', $card->verification_code))->assertRedirect(route('login'));
        $this->actingAs($this->staffB)->get(route('id-cards.verify.photo', $card->verification_code))->assertOk();
        $this->get(route('id-cards.verify', 'NOSUCHCODE'))->assertOk()->assertSee('not');
        Setting::put('verify_mode', 'login');
        auth()->logout();
        $this->get(route('id-cards.verify', $card->verification_code))->assertRedirect(route('login'));
    }

    public function test_a_lost_card_stops_being_valid_and_a_new_one_replaces_it(): void
    {
        $this->givePhoto($this->staffA);
        $this->actingAs($this->hr)->post(route('hr.id-cards.store'), ['staff_record_id' => $this->records[$this->staffA->id]->id])->assertSessionHasNoErrors();
        $old = IdCard::firstOrFail();
        $this->assertSame(IdCardStatus::Approved, $old->status); // asked for by HR: approved at once
        $this->actingAs($this->hr)->post(route('hr.id-cards.print'), ['cards' => [$old->id]])->assertOk();
        $this->actingAs($this->hr)->post(route('hr.id-cards.hand-over', $old))->assertSessionHasNoErrors();

        // A valid card is not renewed early
        $this->actingAs($this->staffA)->post(route('hr.id-cards.store'), [])->assertSessionHasErrors('reason');
        $this->actingAs($this->staffA)->post(route('hr.id-cards.store'), ['reason' => 'lost'])->assertSessionHasErrors('note');
        $this->actingAs($this->staffA)->post(route('hr.id-cards.store'), ['reason' => 'lost', 'note' => 'Lost at the market on Saturday'])->assertSessionHasNoErrors();
        $this->assertSame(IdCardStatus::Lost, $old->refresh()->status);
        $this->get(route('id-cards.verify', $old->verification_code))->assertSee('reported lost');
        $new = IdCard::latest('id')->firstOrFail();
        $this->assertSame([IdCardKind::Replacement, $old->id], [$new->kind, $new->replaces_id]);

        $this->actingAs($this->hr)->post(route('hr.id-cards.decide', $new), ['action' => 'decline'])->assertSessionHasErrors('note');
        $this->actingAs($this->hr)->post(route('hr.id-cards.decide', $new), ['action' => 'approve'])->assertSessionHasNoErrors();
        $this->actingAs($this->hr)->post(route('hr.id-cards.print'), ['cards' => [$new->id]])->assertOk();
        $this->actingAs($this->hr)->post(route('hr.id-cards.hand-over', $new))->assertSessionHasNoErrors();
        $this->assertSame('KTIRS/ID/00002', $new->refresh()->number);

        $this->actingAs($this->hr)->post(route('hr.id-cards.end', $new), ['status' => 'withdrawn'])->assertSessionHasErrors('note');
        $this->actingAs($this->hr)->post(route('hr.id-cards.end', $new), ['status' => 'withdrawn', 'note' => 'Left the service'])->assertSessionHasNoErrors();
        $this->assertSame(IdCardStatus::Withdrawn, $new->refresh()->status);
    }

    public function test_hr_approves_cards_for_everyone_and_renewals_fall_due(): void
    {
        $this->givePhoto($this->staffA);
        $this->givePhoto($this->staffA2);
        $this->actingAs($this->staffA)->post(route('hr.id-cards.approve-all'))->assertForbidden();
        $this->actingAs($this->hr)->post(route('hr.id-cards.approve-all'))->assertSessionHasNoErrors();
        $this->assertSame(3, IdCard::where('status', IdCardStatus::Approved->value)->count());
        $this->actingAs($this->hr)->post(route('hr.id-cards.approve-all'))->assertSessionHasNoErrors();
        $this->assertSame(3, IdCard::count());

        // Several cards print on A4 together
        $ids = IdCard::whereIn('user_id', [$this->staffA->id, $this->staffA2->id])->pluck('id')->all();
        $this->actingAs($this->hr)->post(route('hr.id-cards.print'), ['cards' => $ids])->assertOk()->assertHeader('content-type', 'application/pdf');
        foreach (IdCard::whereIn('id', $ids)->get() as $card) {
            $this->actingAs($this->hr)->post(route('hr.id-cards.hand-over', $card))->assertSessionHasNoErrors();
        }
        $card = IdCard::where('user_id', $this->staffA->id)->firstOrFail();

        // Four years on, the card is about to expire: the officer is told on a Monday and asks for a renewal
        $this->travelTo('2030-11-18 09:00');
        $this->assertTrue($card->refresh()->isExpiring());
        $this->artisan('hr:career-reminders')->assertSuccessful();
        Notification::assertSentTo($this->staffA, OfficeNotice::class);
        $this->actingAs($this->hr)->get(route('hr.id-cards.index', ['view' => 'expiring']))->assertOk()->assertSee('Staff A');
        $this->actingAs($this->staffA)->post(route('hr.id-cards.store'), [])->assertSessionHasNoErrors();
        $this->assertSame(IdCardKind::Renewal, IdCard::latest('id')->first()->kind);
        $this->actingAs($this->hr)->get(route('hr.career-reports', ['report' => 'id-cards']))->assertOk();
        $this->actingAs($this->hr)->get(route('dashboard'))->assertOk()->assertSee('ID cards asked for');
    }

    public function test_the_card_is_the_portrait_design_with_blood_group_and_emergency_contact(): void
    {
        $record = $this->records[$this->staffA->id];
        $record->forceFill(['blood_group' => 'O+', 'date_of_first_appointment' => '2012-06-01'])->save();
        $record->nextOfKin()->create(['name' => 'Amina Bello', 'relationship' => 'Wife', 'phone' => '08030000001']);
        $this->givePhoto($this->staffA);
        $this->actingAs($this->staffA)->post(route('hr.id-cards.store'), [])->assertSessionHasNoErrors();
        $card = IdCard::firstOrFail();
        $this->actingAs($this->hr)->post(route('hr.id-cards.decide', $card), ['action' => 'approve']);

        // Before printing, the card's page draws it from the HR record
        $this->actingAs($this->staffA)->get(route('hr.id-cards.show', $card))->assertOk()
            ->assertSee('Preview from the HR record now')->assertSee('STAFF ID NUMBER')->assertSee('KT'.$this->staffA->id)
            ->assertSee('O+')->assertSee('01/06/2012')->assertSee('Amina Bello (Wife)')->assertSee('NOT YET ISSUED')
            ->assertSee('Signature not configured')->assertSee('The EC');

        $this->actingAs($this->hr)->post(route('hr.id-cards.print'), ['cards' => [$card->id]])->assertOk()->assertHeader('content-type', 'application/pdf');
        $card->refresh();
        $this->assertSame(['O+', '01/06/2012', 'Amina Bello (Wife)', '08030000001'],
            [$card->details['blood_group'], $card->details['employed_on'], $card->details['emergency_name'], $card->details['emergency_phone']]);

        // What was printed stays on the card when the record changes
        $record->forceFill(['blood_group' => 'A-'])->save();
        $this->actingAs($this->staffA)->get(route('hr.id-cards.show', $card))->assertOk()->assertSee('As printed.')->assertSee('O+')->assertDontSee('>A-<', false)
            ->assertSee('SCAN TO VERIFY')->assertSee($card->verification_code);

        // A card printed before these lines existed takes them from the record
        $card->forceFill(['details' => ['name' => 'Staff A', 'staff_number' => 'KT'.$this->staffA->id]])->save();
        $this->actingAs($this->staffA)->get(route('hr.id-cards.show', $card))->assertOk()->assertSee('A-')->assertSee('Amina Bello (Wife)');
    }

    public function test_the_card_design_follows_the_settings(): void
    {
        Setting::put('id_card_primary', '#0A7A3B');
        Setting::put('id_card_terms', 'Return this card to HR when you leave the Service.');
        Setting::put('id_card_signatory_name', 'Alhaji Sample Signatory');
        Setting::put('id_card_signatory_title', 'Executive Chairman');
        Storage::disk('local')->put('branding/sig.png', UploadedFile::fake()->image('s.png', 120, 40)->getContent());
        Setting::put('id_card_signature_path', 'branding/sig.png');
        $this->actingAs($this->staffA)->post(route('hr.id-cards.store'), [])->assertSessionHasNoErrors();
        $card = IdCard::firstOrFail();

        $this->actingAs($this->staffA)->get(route('hr.id-cards.show', $card))->assertOk()
            ->assertSee('#0A7A3B', false)->assertSee('Return this card to HR when you leave the Service.')
            ->assertSee('Alhaji Sample Signatory')->assertDontSee('Signature not configured');

        // A colour that is not a colour code never reaches the page
        Setting::put('id_card_primary', 'red;}body{display:none');
        $this->actingAs($this->staffA)->get(route('hr.id-cards.show', $card))->assertOk()->assertDontSee('display:none', false)->assertSee('#1266B1', false);
    }
}
