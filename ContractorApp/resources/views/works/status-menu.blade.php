{{-- "Change status" dropdown for a work item. Expects $work; optional $label. --}}
@php $customStatuses = once(fn () => App\Models\WorkStatusOption::orderBy('name')->get()); @endphp
<div class="dropdown d-inline-block">
    <button type="button" class="btn btn-outline-secondary btn-sm dropdown-toggle" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false">{{ $label ?? 'Change status' }}</button>
    <div class="dropdown-menu wk-status-menu">
        @foreach (App\Enums\WorkStatus::cases() as $status)
            <form method="post" action="{{ route('works.status', $work) }}">
                @csrf
                @method('PATCH')
                <input type="hidden" name="status" value="{{ $status->value }}" />
                <button type="submit" class="dropdown-item {{ ! $work->custom_status && $work->status === $status ? 'active' : '' }}">{{ $status->label() }}</button>
            </form>
        @endforeach

        @if ($customStatuses->isNotEmpty())
            <div class="dropdown-divider"></div>
        @endif
        @foreach ($customStatuses as $option)
            <div class="d-flex align-items-center">
                <form method="post" action="{{ route('works.status', $work) }}" class="flex-grow-1">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="custom_status" value="{{ $option->name }}" />
                    <button type="submit" class="dropdown-item {{ $work->custom_status === $option->name ? 'active' : '' }}">{{ $option->name }}</button>
                </form>
                @can('create', App\Models\Work::class)
                    <form method="post" action="{{ route('work-status-options.destroy', $option) }}"
                          data-confirm="Remove the status &quot;{{ $option->name }}&quot;? Works already using it keep it."
                          data-confirm-title="Remove status?" data-confirm-variant="danger">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-sm text-muted" title="Remove status"><i class="bi bi-x-lg"></i></button>
                    </form>
                @endcan
            </div>
        @endforeach

        <div class="dropdown-divider"></div>
        <form method="post" action="{{ route('works.status', $work) }}" class="d-flex gap-1 px-2">
            @csrf
            @method('PATCH')
            <input type="text" name="new_status" class="form-control form-control-sm" placeholder="New status" maxlength="50" required aria-label="New status name" />
            <button type="submit" class="btn btn-sm btn-primary">Add</button>
        </form>
    </div>
</div>
