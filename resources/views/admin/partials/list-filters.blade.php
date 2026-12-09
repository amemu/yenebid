@php
    $filters = $filters ?? [];
    $placeholder = $placeholder ?? 'Name, phone, or item';
    $status = $status ?? null;
    $statuses = $statuses ?? [];
    $exportRoute = $exportRoute ?? null;
@endphp
<form class="card grid gap-3 p-4 md:grid-cols-6 md:items-end" method="GET" action="{{ $action }}">
    <div class="md:col-span-2">
        <label class="label">Search</label>
        <input class="field" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="{{ $placeholder }}">
    </div>
    @if (! empty($statuses))
        <div>
            <label class="label">Status</label>
            <select class="field" name="status">
                <option value="">All statuses</option>
                @foreach ($statuses as $option)
                    <option value="{{ $option }}" @selected(($filters['status'] ?? $status ?? '') === $option)>{{ ucfirst(str_replace('_', ' ', $option)) }}</option>
                @endforeach
            </select>
        </div>
    @endif
    <div>
        <label class="label">From date</label>
        <input class="field" type="date" name="from" value="{{ $filters['from'] ?? '' }}">
    </div>
    <div>
        <label class="label">To date</label>
        <input class="field" type="date" name="to" value="{{ $filters['to'] ?? '' }}">
    </div>
    <div class="flex flex-wrap gap-2 md:col-span-6">
        <button class="btn btn-primary" type="submit">Search</button>
        <a class="btn btn-ghost" href="{{ $action }}">Reset</a>
        @if ($exportRoute)
            <a class="btn btn-soft" href="{{ route($exportRoute, request()->query()) }}">Download Excel</a>
        @endif
    </div>
</form>
