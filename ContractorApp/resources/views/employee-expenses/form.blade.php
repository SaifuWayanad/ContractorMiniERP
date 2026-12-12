{{-- Shared form partial for employee-expenses create/edit --}}
<div class="card form-card">
    <div class="card-body">
        <x-form.section title="Expense Details" :first="true">
            {{-- Project --}}
            <div class="col-md-6 col-xl-4">
                <label class="form-label">Project <span class="text-muted small">(optional)</span></label>
                <div class="cs-wrapper" id="empExpProjWrapper">
                    <div class="cs-trigger">
                        <span class="cs-value {{ old('project_id', $expense->project_id) ? '' : 'cs-placeholder' }}">
                            {{ old('project_id', $expense->project_id)
                                ? ($projects[old('project_id', $expense->project_id)] ?? '— None —')
                                : '— None —' }}
                        </span>
                        <i class="bi bi-chevron-down cs-arrow"></i>
                    </div>
                    <div class="cs-panel">
                        <div class="cs-search-wrap"><i class="bi bi-search"></i><input type="text" class="cs-search" placeholder="Search…"></div>
                        <div class="cs-list">
                            <div class="cs-item" data-value="">— None —</div>
                            @foreach($projects as $id => $name)
                                <div class="cs-item" data-value="{{ $id }}">{{ $name }}</div>
                            @endforeach
                        </div>
                    </div>
                    <input type="hidden" name="project_id" id="empExpProjInput"
                        value="{{ old('project_id', $expense->project_id ?? '') }}">
                </div>
                @error('project_id')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
            </div>

            {{-- Purpose --}}
            <x-form.input name="heading" label="Purpose" :value="old('heading', $expense->heading)" :required="true" maxlength="200" placeholder="e.g. Office supplies, Travel, etc." />
        </x-form.section>

        <x-form.section title="Amount & Date">
            <x-form.input name="amount" label="Amount (₹)" type="number" step="0.01" min="0.01"
                :value="old('amount', $expense->amount ? number_format((float)$expense->amount, 2, '.', '') : '')"
                :required="true" />

            <x-form.input name="expense_date" label="Date" type="date"
                :value="old('expense_date', $expense->expense_date?->format('Y-m-d') ?? today()->format('Y-m-d'))" />
        </x-form.section>

        <x-form.section title="Payment Method">
            <div class="col-md-6 col-xl-4">
                <label class="form-label">Payment Method <span class="text-muted small">(optional)</span></label>
                <div class="cs-wrapper" id="empExpPmWrapper">
                    <div class="cs-trigger">
                        <span class="cs-value {{ old('payment_method', $expense->payment_method) ? '' : 'cs-placeholder' }}">
                            {{ old('payment_method', $expense->payment_method) ?? '— Select —' }}
                        </span>
                        <i class="bi bi-chevron-down cs-arrow"></i>
                    </div>
                    <div class="cs-panel">
                        <div class="cs-list">
                            <div class="cs-item" data-value="">— Select —</div>
                            @foreach($paymentMethods as $pm)
                                <div class="cs-item" data-value="{{ $pm }}">{{ $pm }}</div>
                            @endforeach
                        </div>
                    </div>
                    <input type="hidden" name="payment_method" id="empExpPmInput"
                        value="{{ old('payment_method', $expense->payment_method ?? '') }}">
                </div>
            </div>
        </x-form.section>
    </div>
</div>

@push('scripts')
<script>
(function () {
    function initCs(wrapperId, inputId) {
        var cs    = new CustomSelect(wrapperId);
        var input = document.getElementById(inputId);
        var orig  = cs._select.bind(cs);
        cs._select = function (v, l) { orig(v, l); input.value = v; };
        if (input.value) cs._select(input.value, input.value);
    }
    initCs('empExpProjWrapper', 'empExpProjInput');
    initCs('empExpPmWrapper',   'empExpPmInput');
})();
</script>
@endpush
