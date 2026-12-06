<div><label class="form-label">Code</label><input name="code" value="{{ $t->code }}" class="form-input" required maxlength="20"></div>
<div class="col-span-1 sm:col-span-3"><label class="form-label">Name</label><input name="name" value="{{ $t->name }}" class="form-input" required maxlength="80"></div>
<div><label class="form-label">Days (junior)</label><input name="days_junior" type="number" min="0" max="366" value="{{ $t->days_junior ?? 0 }}" class="form-input" required></div>
<div><label class="form-label">Days (senior)</label><input name="days_senior" type="number" min="0" max="366" value="{{ $t->days_senior ?? 0 }}" class="form-input" required></div>
<div>
    <label class="form-label">For</label>
    <select name="gender" class="form-input"><option value="">All staff</option><option value="female" @selected($t->gender === 'female')>Female staff</option><option value="male" @selected($t->gender === 'male')>Male staff</option></select>
</div>
<div><label class="form-label">Order</label><input name="sort" type="number" min="0" max="999" value="{{ $t->sort ?? 0 }}" class="form-input"></div>
<label class="col-span-2 flex items-center gap-2 text-sm"><input type="hidden" name="working_days" value="0"><input type="checkbox" name="working_days" value="1" class="rounded border-gray-300" @checked($t->working_days)> Count working days only (otherwise calendar days)</label>
<label class="flex items-center gap-2 text-sm"><input type="hidden" name="requires_document" value="0"><input type="checkbox" name="requires_document" value="1" class="rounded border-gray-300" @checked($t->requires_document)> Needs a document</label>
<label class="flex items-center gap-2 text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" class="rounded border-gray-300" @checked($t->is_active)> Offered</label>
