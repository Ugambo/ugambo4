<?php

namespace App\Services\Procurement;

use App\Enums\SupplierStatus;
use App\Models\Supplier;
use App\Models\User;
use App\Support\Attachments;
use App\Support\ProcurementAccess;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** The suppliers register: Procurement officers enter and update suppliers; the head of Procurement suspends, blacklists or reinstates them. */
class SupplierService
{
    use Concerns;

    public function create(array $data, User $by, ?array $files = null): Supplier
    {
        $this->mustBeOfficer($by);
        $this->assertUnique($data);
        $supplier = DB::transaction(function () use ($data, $by, $files) {
            $supplier = Supplier::create($this->fields($data) + ['status' => SupplierStatus::Active, 'created_by' => $by->id]);
            Attachments::storeMany($files, $supplier, $by, 'registration');
            $this->event($supplier, $by, 'Entered in the suppliers register.');

            return $supplier;
        });
        $this->log($supplier, $by, 'supplier_created', 'Registered supplier '.$supplier->name);

        return $supplier;
    }

    public function update(Supplier $supplier, array $data, User $by, ?array $files = null): void
    {
        $this->mustBeOfficer($by);
        $this->assertUnique($data, $supplier);
        DB::transaction(function () use ($supplier, $data, $by, $files) {
            $supplier->fill($this->fields($data));
            $changed = array_keys($supplier->getDirty());
            $supplier->save();
            Attachments::storeMany($files, $supplier, $by, 'registration');
            if ($changed || $files) {
                $this->event($supplier, $by, 'Details updated'.($changed ? ' ('.str_replace('_', ' ', implode(', ', $changed)).')' : '').($files ? ', papers added' : '').'.');
            }
        });
        $this->log($supplier, $by, 'supplier_updated', 'Updated supplier '.$supplier->name);
    }

    public function setStatus(Supplier $supplier, SupplierStatus $status, string $note, User $by): void
    {
        if (! ProcurementAccess::isManager($by)) {
            throw new AuthorizationException('The head of Procurement suspends, blacklists or reinstates suppliers.');
        }
        if ($supplier->status === $status) {
            throw ValidationException::withMessages(['status' => 'The supplier is already '.strtolower($status->label()).'.']);
        }
        $supplier->forceFill(['status' => $status, 'status_note' => $note])->save();
        $this->event($supplier, $by, ($status === SupplierStatus::Active ? 'Reinstated' : $status->label()).': '.$note);
        $this->log($supplier, $by, 'supplier_'.$status->value, $status->label().' supplier '.$supplier->name);
    }

    private function fields(array $data): array
    {
        return [
            'name' => trim($data['name']), 'registration_number' => $data['registration_number'] ?? null, 'tin' => $data['tin'] ?? null,
            'address' => $data['address'] ?? null, 'phone' => $data['phone'] ?? null, 'email' => $data['email'] ?? null,
            'contact_person' => $data['contact_person'] ?? null, 'bank_name' => $data['bank_name'] ?? null, 'bank_account' => $data['bank_account'] ?? null,
            'categories' => array_values($data['categories'] ?? []) ?: null, 'notes' => $data['notes'] ?? null,
        ];
    }

    private function assertUnique(array $data, ?Supplier $except = null): void
    {
        $taken = fn (string $field, ?string $value) => $value && Supplier::where($field, $value)->when($except, fn ($q) => $q->whereKeyNot($except->id))->first();
        if ($s = $taken('registration_number', $data['registration_number'] ?? null)) {
            throw ValidationException::withMessages(['registration_number' => 'That registration number is already entered for '.$s->name.'.']);
        }
        if ($s = $taken('tin', $data['tin'] ?? null)) {
            throw ValidationException::withMessages(['tin' => 'That TIN is already entered for '.$s->name.'.']);
        }
    }

    private function mustBeOfficer(User $by): void
    {
        if (! ProcurementAccess::isOfficer($by)) {
            throw new AuthorizationException('Procurement keeps the suppliers register.');
        }
    }
}
