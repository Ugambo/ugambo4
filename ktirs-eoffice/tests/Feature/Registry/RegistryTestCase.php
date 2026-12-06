<?php

namespace Tests\Feature\Registry;

use App\Enums\DocumentType;
use App\Enums\Rank;
use App\Models\Document;
use App\Models\User;
use App\Support\Roles;
use Illuminate\Http\UploadedFile;
use Tests\Feature\Documents\DocumentTestCase;

abstract class RegistryTestCase extends DocumentTestCase
{
    protected User $registry;

    protected User $registry2;

    protected function setUp(): void
    {
        parent::setUp();
        $this->registry = $this->userOfRank(Rank::Staff, ['name' => 'Registry Officer', 'directorate_id' => $this->b->id])->assignRole(Roles::REGISTRY);
        $this->registry2 = $this->userOfRank(Rank::Staff, ['name' => 'Second Registry Officer'])->assignRole(Roles::REGISTRY);
    }

    protected function letterPayload(array $overrides = []): array
    {
        return array_merge([
            'external_party' => 'Federal Inland Revenue Service',
            'sender_name' => 'Zonal Coordinator',
            'external_reference' => 'FIRS/KT/22/104',
            'external_date' => now()->subDays(3)->toDateString(),
            'received_at' => now()->subHour()->format('Y-m-d H:i'),
            'received_via' => 'hand',
            'subject' => 'Joint tax audit of telecoms operators',
            'summary' => 'Requests a joint audit team.',
            'urgency' => 'normal',
            'to_user_id' => $this->ec->id,
            'combine_photos' => '1',
            'scans' => [UploadedFile::fake()->create('letter.pdf', 120, 'application/pdf')],
        ], $overrides);
    }

    protected function logLetter(array $overrides = []): Document
    {
        $this->actingAs($this->registry)->post(route('incoming.store'), $this->letterPayload($overrides))->assertSessionHasNoErrors();

        return Document::where('type', DocumentType::Incoming->value)->latest('id')->firstOrFail();
    }

    /** An outgoing letter by Staff A, approved and signed by Director A (who still holds it). */
    protected function approvedLetter(array $meta = []): Document
    {
        $doc = $this->sent($this->staffA, $this->dirA, [
            'type' => DocumentType::Outgoing,
            'subject' => 'Demand for outstanding PAYE remittances',
            'external_party' => 'Sunrise Bottling Ltd',
            'meta' => array_merge([
                'recipient_name' => 'The Managing Director',
                'recipient_organisation' => 'Sunrise Bottling Ltd',
                'recipient_address' => "12 Industrial Layout\nKatsina",
                'recipient_email' => 'md@sunrise.example',
            ], $meta),
        ]);
        $this->flow()->approve($doc, $this->dirA, $this->dirA, 'Approved for dispatch.', null, 'password');

        return $doc->fresh();
    }
}
