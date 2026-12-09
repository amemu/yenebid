@extends('layouts.admin')
@section('content')
<div class="mx-auto max-w-7xl">
    <div>
        <p class="kicker">System monitoring</p>
        <h1 class="section-title">Error Logs</h1>
        <p class="mt-1 text-sm text-ink/55">Application exceptions are searchable here. Error records older than 10 days are removed automatically.</p>
    </div>

    <form class="card mt-5 grid gap-3 p-4 sm:grid-cols-2 lg:grid-cols-6" method="GET" action="{{ route('admin.error-logs.index') }}">
        <input class="field lg:col-span-2" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Message, URL, payment reference">
        <select class="field" name="provider">
            <option value="">All providers</option>
            @foreach ($providers as $provider)<option value="{{ $provider }}" @selected(($filters['provider'] ?? '') === $provider)>{{ $provider }}</option>@endforeach
        </select>
        <select class="field" name="severity">
            <option value="">All severities</option>
            @foreach ($severities as $severity)<option value="{{ $severity }}" @selected(($filters['severity'] ?? '') === $severity)>{{ ucfirst($severity) }}</option>@endforeach
        </select>
        <input class="field" type="date" name="from" value="{{ $filters['from'] ?? '' }}" aria-label="From date">
        <input class="field" type="date" name="to" value="{{ $filters['to'] ?? '' }}" aria-label="To date">
        <div class="flex gap-2 lg:col-span-6"><button class="btn btn-primary" type="submit">Filter</button><a class="btn btn-ghost" href="{{ route('admin.error-logs.index') }}">Clear</a></div>
    </form>

    <div class="table-wrap mt-5 overflow-x-auto">
        <table class="data-table">
            <thead><tr><th>ID</th><th>Time</th><th>Severity / module</th><th>Provider / payment</th><th>Participant</th><th>Error</th><th>URL</th></tr></thead>
            <tbody>
                @forelse ($logs as $log)
                    <tr>
                        <td><a class="font-mono text-brand underline" href="{{ route('admin.error-logs.show', $log) }}">#{{ $log->id }}</a></td>
                        <td class="whitespace-nowrap">{{ $log->occurred_at?->format('d M Y H:i:s') }}</td>
                        <td><span class="badge badge-muted">{{ $log->severity }}</span><p class="mt-1 text-xs text-ink/50">{{ $log->module ?? '—' }}</p></td>
                        <td>{{ $log->provider ?? '—' }}<p class="mt-1 font-mono text-xs text-ink/50">{{ $log->payment_reference ?? '—' }}</p></td>
                        <td>{{ $log->participant_id ?? '—' }}</td>
                        <td class="max-w-sm"><a href="{{ route('admin.error-logs.show', $log) }}" class="line-clamp-3 text-left text-sm hover:text-brand">{{ $log->message }}</a></td>
                        <td class="max-w-xs break-all text-xs text-ink/50">{{ $log->request_url }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-ink/50">No errors match these filters.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $logs->links() }}</div>
</div>
@endsection
