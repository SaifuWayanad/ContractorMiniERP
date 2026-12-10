{{-- Shared site-worker form. Expects $worker. --}}

<div class="card form-card">
    <div class="card-body">
        <x-form.section title="Worker Details" :first="true">

            <x-form.input name="name" label="Full Name" :value="$worker->name" :required="true" maxlength="120" autofocus col="col-md-6" />

            <x-form.input name="phone" label="Phone" :value="$worker->phone" maxlength="20" col="col-md-4" />
            <x-form.input name="trade" label="Trade / Skill" :value="$worker->trade" maxlength="80" col="col-md-4" placeholder="e.g. Mason, Carpenter, Electrician" />
            <x-form.input name="daily_rate" label="Daily Rate (₹)" type="number" step="0.01" min="0" :value="$worker->daily_rate" :required="true" col="col-md-4" />

            <div class="col-md-4">
                <label class="form-label fw-semibold">Status <span class="text-danger">*</span></label>
                <div class="d-flex gap-3 mt-1">
                    <div class="form-check">
                        <input class="form-check-input" type="radio" name="status" id="statusActive" value="active"
                            {{ old('status', $worker->status ?? 'active') === 'active' ? 'checked' : '' }}>
                        <label class="form-check-label" for="statusActive">Active</label>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="radio" name="status" id="statusInactive" value="inactive"
                            {{ old('status', $worker->status ?? 'active') === 'inactive' ? 'checked' : '' }}>
                        <label class="form-check-label" for="statusInactive">Inactive</label>
                    </div>
                </div>
                @error('status')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
            </div>

            <x-form.textarea name="notes" label="Notes" :value="$worker->notes" rows="2" maxlength="2000" />

        </x-form.section>
    </div>
</div>

