@extends('layouts.admin')
@section('content')
<div class="mx-auto max-w-6xl space-y-6">
    <div>
        <p class="kicker">Security</p>
        <h1 class="section-title">Audit log</h1>
        <p class="mt-2 text-sm text-ink/55">Readable history of system and admin changes. Logs older than 1 year are deleted automatically every night.</p>
    </div>

    <form class="card grid gap-3 p-4 md:grid-cols-6 md:items-end" method="GET" action="{{ route('admin.audit') }}">
        <div class="md:col-span-2">
            <label class="label">Search</label>
            <input class="field" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Action, admin name, phone, details">
        </div>
        <div>
            <label class="label">Change type</label>
            <select class="field" name="category">
                @foreach ($categories as $value => $label)
                    <option value="{{ $value }}" @selected(($filters['category'] ?? 'all') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="label">Admin user</label>
            <select class="field" name="user_id">
                <option value="">All admins</option>
                @foreach ($admins as $admin)
                    <option value="{{ $admin->id }}" @selected((string) ($filters['user_id'] ?? '') === (string) $admin->id)>{{ $admin->name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="label">From date</label>
            <input class="field" type="date" name="from" value="{{ $filters['from'] ?? '' }}">
        </div>
        <div>
            <label class="label">To date</label>
            <input class="field" type="date" name="to" value="{{ $filters['to'] ?? '' }}">
        </div>
        <div class="flex flex-wrap gap-2 md:col-span-6">
            <button class="btn btn-primary" type="submit">Filter</button>
            <a class="btn btn-ghost" href="{{ route('admin.audit') }}">Reset</a>
        </div>
    </form>

    <div class="table-wrap overflow-x-auto">
        <table class="data-table">
            <thead>
                <tr>
                    <th>When</th>
                    <th>Who</th>
                    <th>What changed</th>
                    <th>Details</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($logs as $log)
                    <tr class="hover:bg-brand-soft/40 align-top">
                        <td class="whitespace-nowrap text-sm">
                            {{ $log->created_at?->timezone(config('app.timezone'))->format('d M Y') }}
                            <span class="block text-xs text-ink/45">{{ $log->created_at?->timezone(config('app.timezone'))->format('H:i') }}</span>
                        </td>
                        <td>
                            <p class="font-semibold">{{ $log->user->name ?? 'System' }}</p>
                            <p class="text-xs text-ink/45">{{ $log->user->phone ?? $log->ip_address ?: '—' }}</p>
                        </td>
                        <td>
                            <p class="font-semibold">{{ $log->label() }}</p>
                            <span class="badge badge-brand mt-1">{{ $log->categoryLabel() }}</span>
                            <p class="mt-1 font-mono text-[11px] text-ink/40">{{ $log->action }}</p>
                        </td>
                        <td class="max-w-md text-sm text-ink/70">
                            <p>{{ $log->summary() }}</p>
                            @if (! empty($log->after) || ! empty($log->before))
                                <details class="mt-2">
                                    <summary class="cursor-pointer text-xs font-semibold text-brand">Technical details</summary>
                                    <pre class="mt-2 overflow-x-auto rounded-xl bg-paper p-3 text-[11px] text-ink/60">{{ json_encode(['before' => $log->before, 'after' => $log->after], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
                                </details>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4" class="py-10 text-center text-ink/55">No audit entries match these filters.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div>{{ $logs->links() }}</div>
</div>
@endsection
