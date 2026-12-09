@extends('layouts.admin')
@section('content')
<div class="mx-auto max-w-7xl space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="kicker">Bonus management</p>
            <h1 class="section-title">Bonus transaction report</h1>
            <p class="mt-2 max-w-3xl text-sm text-ink/55">Filter credited awards, active balances, expiry, use, and reversals. Cancelling an active bonus removes only its remaining amount; financial history is retained.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a class="btn btn-ghost" href="{{ route('admin.bonuses.index') }}">Bonus settings</a>
            <a class="btn btn-primary" href="{{ route('admin.bonuses.report.xlsx', request()->query()) }}">Export filtered Excel</a>
        </div>
    </div>

    <form class="card grid gap-3 p-4 sm:grid-cols-2 lg:grid-cols-4" method="GET" action="{{ route('admin.bonuses.report') }}">
        <div class="lg:col-span-2">
            <label class="label" for="bonus-search">Participant name, phone, program, or source</label>
            <input id="bonus-search" class="field" name="q" value="{{ $filters['q'] }}" placeholder="Search bonus records">
        </div>
        <div>
            <label class="label" for="bonus-type">Bonus type</label>
            <select id="bonus-type" class="field" name="type">
                <option value="">All types</option>
                @foreach (['welcome' => 'Welcome', 'deposit' => 'Deposit', 'loyalty' => 'Loyalty'] as $value => $label)
                    <option value="{{ $value }}" @selected($filters['type'] === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="label" for="bonus-status">Bonus status</label>
            <select id="bonus-status" class="field" name="status">
                <option value="">All statuses</option>
                @foreach (['active' => 'Active balance', 'expired' => 'Expired', 'credited' => 'Credited', 'used' => 'Used', 'reversed' => 'Reversed'] as $value => $label)
                    <option value="{{ $value }}" @selected($filters['status'] === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="label" for="bonus-amount-min">Minimum credited amount</label>
            <input id="bonus-amount-min" class="field" type="number" min="0" step="0.01" name="amount_min" value="{{ $filters['amount_min'] }}">
        </div>
        <div>
            <label class="label" for="bonus-amount-max">Maximum credited amount</label>
            <input id="bonus-amount-max" class="field" type="number" min="0" step="0.01" name="amount_max" value="{{ $filters['amount_max'] }}">
        </div>
        <div>
            <label class="label" for="bonus-from">Credited from</label>
            <input id="bonus-from" class="field" type="date" name="from" value="{{ $filters['from'] }}">
        </div>
        <div>
            <label class="label" for="bonus-to">Credited through</label>
            <input id="bonus-to" class="field" type="date" name="to" value="{{ $filters['to'] }}">
        </div>
        <div class="flex items-end gap-2 lg:col-span-4">
            <button class="btn btn-primary" type="submit">Apply filters</button>
            <a class="btn btn-ghost" href="{{ route('admin.bonuses.report') }}">Clear</a>
            <span class="ml-auto self-center text-sm text-ink/50">{{ $transactions->total() }} record(s)</span>
        </div>
    </form>

    @php
        $selectableIds = $transactions->getCollection()
            ->filter(fn ($bonus) => in_array($bonus->status, ['credited', 'used'], true))
            ->pluck('id')
            ->values();
    @endphp
    <div class="space-y-4" x-data="{ selectedIds: [], selectableIds: @js($selectableIds) }">
        @if ($selectableIds->isNotEmpty())
            <form
                id="bonus-bulk-cancel-form"
                class="card grid gap-3 p-4 sm:grid-cols-[1fr_auto] sm:items-end"
                method="POST"
                action="{{ route('admin.bonuses.cancel-selected') }}"
                onsubmit="return confirm('Cancel the selected bonuses, reverse their remaining value, and keep all financial history? Amounts already used cannot be taken back.');"
            >
                @csrf
                <div>
                    <label class="label" for="bonus-bulk-reason">Reason for selected cancellations</label>
                    <input id="bonus-bulk-reason" class="field" name="reason" minlength="8" maxlength="500" placeholder="Enter a reason for the audit record" required>
                    <p class="mt-1 text-xs text-ink/50">Only selected records on this page are included. Spent bonus is not reversed; ledger history is retained.</p>
                </div>
                <div class="flex items-center gap-3">
                    <span class="text-sm text-ink/55" x-text="selectedIds.length + ' selected'">0 selected</span>
                    <button class="btn btn-danger" type="submit" :disabled="selectedIds.length === 0">Cancel selected</button>
                </div>
            </form>
        @endif

        <section class="card overflow-hidden">
            <div class="table-wrap overflow-x-auto border-0">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th><input type="checkbox" aria-label="Select all cancellable bonuses on this page" :disabled="selectableIds.length === 0" :checked="selectableIds.length > 0 && selectedIds.length === selectableIds.length" @change="selectedIds = $event.target.checked ? [...selectableIds] : []"></th>
                            <th>Credited</th><th>Participant</th><th>Type / program</th><th>Credited</th><th>Remaining</th><th>Used · expired · reversed</th><th>Status</th><th>Expires</th><th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($transactions as $bonus)
                            @php
                                $displayStatus = $bonus->status === 'credited'
                                    && $bonus->expires_at !== null
                                    && $bonus->expires_at->lessThanOrEqualTo(now('UTC'))
                                        ? 'expired'
                                        : $bonus->status;
                            @endphp
                            <tr>
                                <td>
                                    @if (in_array($bonus->status, ['credited', 'used'], true))
                                        <input type="checkbox" form="bonus-bulk-cancel-form" name="bonus_ids[]" value="{{ $bonus->id }}" x-model.number="selectedIds" aria-label="Select bonus record {{ $bonus->id }}">
                                    @endif
                                </td>
                                <td class="whitespace-nowrap">{{ $bonus->credited_at?->timezone(config('app.timezone'))->format('d M Y H:i') }}</td>
                                <td>{{ $bonus->user?->name ?? 'Account removed' }}<span class="block text-xs text-ink/45">{{ $bonus->user?->phone ?? '—' }}</span></td>
                                <td><span class="capitalize">{{ $bonus->type }}</span><span class="block text-xs text-ink/45">{{ $bonus->program?->title_en ?? 'Program removed' }}</span></td>
                                <td class="font-semibold">{{ money($bonus->amount) }}</td>
                                <td class="font-semibold">{{ money($bonus->amount_remaining) }}</td>
                                <td class="text-xs text-ink/60">{{ money($bonus->amount_used) }} · {{ money($bonus->amount_expired) }} · {{ money($bonus->amount_reversed) }}</td>
                                <td class="capitalize">{{ $displayStatus }}</td>
                                <td class="whitespace-nowrap">{{ $bonus->expires_at?->timezone(config('app.timezone'))->format('d M Y H:i') ?? 'Never' }}</td>
                                <td>
                                    @if (in_array($bonus->status, ['credited', 'used'], true))
                                        <details>
                                            <summary class="cursor-pointer whitespace-nowrap text-sm font-semibold text-brand">Manage</summary>
                                            <div class="mt-3 min-w-60 space-y-3">
                                                @if ($bonus->status === 'credited' && (float) $bonus->amount_remaining > 0)
                                                    <form method="POST" action="{{ route('admin.bonuses.extend', $bonus) }}">
                                                        @csrf
                                                        <label class="label">New expiry date</label>
                                                        <input class="field" type="datetime-local" name="expires_at" min="{{ now(config('app.timezone'))->addMinute()->format('Y-m-d\TH:i') }}" required>
                                                        <input class="field mt-2" name="reason" minlength="8" maxlength="500" placeholder="Reason for extension" required>
                                                        <button class="btn btn-soft mt-2 w-full" type="submit">Extend expiry</button>
                                                    </form>
                                                @endif
                                                <form method="POST" action="{{ route('admin.bonuses.cancel', $bonus) }}" onsubmit="return confirm('Remove the remaining bonus funds and keep this financial record? Funds already used cannot be taken back.');">
                                                    @csrf
                                                    <input class="field" name="reason" minlength="8" maxlength="500" placeholder="Reason for cancellation" required>
                                                    <button class="btn btn-danger mt-2 w-full" type="submit">Cancel bonus and reverse remainder</button>
                                                </form>
                                            </div>
                                        </details>
                                    @else
                                        <span class="text-xs text-ink/40">—</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="10" class="text-ink/50">No bonus transactions match these filters.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="p-4">{{ $transactions->links() }}</div>
        </section>
    </div>
</div>
@endsection
