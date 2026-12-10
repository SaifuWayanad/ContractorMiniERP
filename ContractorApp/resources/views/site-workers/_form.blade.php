{{-- Shared site-worker form. Expects $worker, $projects. --}}
@php $projectWrapperId = 'swFormProjectWrapper'; @endphp

<div class="card form-card">
    <div class="card-body">
        <x-form.section title="Worker Details" :first="true">

            <div class="col-md-6">
                <label class="form-label fw-semibold">Project <span class="text-danger">*</span></label>
                <div class="cs-wrapper" id="{{ $projectWrapperId }}">
                    <div class="cs-trigger @error('project_id') is-invalid @enderror">
                        <span class="cs-value {{ $worker->project_id ? '' : 'cs-placeholder' }}">
                            {{ $worker->project_id ? ($projects[$worker->project_id] ?? 'Select project…') : 'Select project…' }}
                        </span>
                        <i class="bi bi-chevron-down cs-arrow"></i>
                    </div>
                    <div class="cs-panel">
                        <div class="cs-search-wrap"><i class="bi bi-search"></i><input type="text" class="cs-search" placeholder="Search…"></div>
                        <div class="cs-list">
                            @foreach($projects as $pid => $pname)
                                <div class="cs-item" data-value="{{ $pid }}">{{ $pname }}</div>
                            @endforeach
                        </div>
                    </div>
                    <input type="hidden" name="project_id" id="swFormProjectInput" value="{{ old('project_id', $worker->project_id) }}">
                </div>
                @error('project_id')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
            </div>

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

@push('scripts')
<script>
(function () {
    var cs = new CustomSelect('{{ $projectWrapperId }}');
    var inp = document.getElementById('swFormProjectInput');
    var orig = cs._select.bind(cs);
    cs._select = function(v, l) { orig(v, l); inp.value = v; };
})();
</script>
@endpush
