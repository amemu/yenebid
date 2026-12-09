@extends('layouts.admin')
@section('content')
<div class="mx-auto max-w-6xl" x-data="bulkTable">
    <div>
        <p class="kicker">Finance</p>
        <h1 class="section-title">Deposits</h1>
        <p class="mt-1 text-sm text-ink/55">Review payment references, verify eligible manual deposits, or inspect their wallet history.</p>
    </div>

    <div class="mt-6">
        @include('admin.partials.list-filters', [
            'action' => route('admin.payments.index'),
            'filters' => $filters,
            'placeholder' => 'Name, phone, or deposit reference',
            'statuses' => $statuses,
            'status' => $filters['status'] ?? '',
            'exportRoute' => 'admin.exports.payments',
        ])
    </div>

    <section class="card mt-6 overflow-hidden">
        <div class="flex flex-wrap items-end justify-between gap-3 border-b border-line p-4 sm:p-5">
            <div>
                <h2 class="text-lg font-bold">Manual wallet top-ups</h2>
                <p class="mt-1 text-sm text-ink/55">Admin credits appear here. Reversals remove funds from available cash and preserve ledger history.</p>
            </div>
            <span class="badge badge-brand">{{ $manualTopUps->total() }} total</span>
        </div>
        <div class="table-wrap overflow-x-auto">
            <table class="data-table">
                <thead>
                    <tr><th>Reference</th><th>User</th><th>Reason</th><th>Amount</th><th>Date</th><th>Status</th><th></th></tr>
                </thead>
                <tbody>
                    @forelse ($manualTopUps as $topUp)
                        @php($topUpReversed = in_array($topUp->reference, $reversedTopUpReferences, true))
                        <tr class="hover:bg-brand-soft/40">
                            <td class="font-semibold">{{ $topUp->reference }}</td>
                            <td>
                                @if ($topUp->user)
                                    <a class="text-brand underline" href="{{ route('admin.users.show', $topUp->user) }}">{{ $topUp->user->name }}</a>
                                    <span class="mt-1 block text-xs text-ink/50">{{ $topUp->user->phone ?? '—' }}</span>
                                @else
                                    DELETED
                                @endif
                            </td>
                            <td class="max-w-xs text-sm">{{ \Illuminate\Support\Str::after($topUp->description, 'Admin wallet top-up: ') }}</td>
                            <td>{{ money($topUp->amount) }}</td>
                            <td>{{ $topUp->created_at?->format('d M Y H:i') ?? '—' }}</td>
                            <td>
                                @if ($topUpReversed)
                                    <span class="badge badge-muted">Reversed</span>
                                @else
                                    <span class="badge badge-ok">Credited</span>
                                @endif
                            </td>
                            <td>
                                @unless ($topUpReversed)
                                    <form method="POST" action="{{ route('admin.payments.manual-top-ups.delete', $topUp) }}" onsubmit="return confirm('Reverse this top-up? The full amount must still be available as cash in the wallet. The original ledger entry will be retained.');">
                                        @csrf @method('DELETE')
                                        <button class="btn btn-danger" type="submit">Reverse</button>
                                    </form>
                                @endunless
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-ink/50">No manual wallet top-ups match this search.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-line p-4">{{ $manualTopUps->links() }}</div>
    </section>

    <form id="bulk-payments" class="mt-4" method="POST" action="{{ route('admin.payments.bulk') }}" onsubmit="return this.elements['bulk_action'].value !== 'delete' || confirm('Delete the selected deposits? Any credited amounts will be reversed from available wallet funds. If funds are insufficient, that deposit will be skipped. Financial history is retained.');">
        @csrf
        <div class="mb-3 flex flex-wrap items-center gap-2 rounded-[1.25rem] border border-line bg-white p-3" x-show="selected.length" x-cloak>
            <span class="text-sm font-semibold" x-text="selected.length + ' selected'"></span>
            <select class="field max-w-[220px]" name="bulk_action" required>
                <option value="approve">Verify and Credit</option>
                <option value="reject">Reject</option>
                <option value="delete">Delete and reverse credited deposits</option>
            </select>
            <input class="field max-w-xs" name="reason" placeholder="Reject reason">
            <button class="btn btn-primary" type="submit">Apply</button>
        </div>
    </form>

    <div class="table-wrap overflow-x-auto">
        <table class="data-table">
            <thead>
                <tr>
                    <th class="w-10"><input type="checkbox" form="bulk-payments" @change="toggleAll($event)"></th>
                    <th>Reference</th>
                    <th>User</th>
                    <th>Method</th>
                    <th>Amount</th>
                    <th>Date</th>
                    <th>Status</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($payments as $payment)
                    <tr class="hover:bg-brand-soft/40">
                        <td><input form="bulk-payments" type="checkbox" name="ids[]" value="{{ $payment->id }}" @change="sync()"></td>
                        <td class="font-semibold"><a class="text-brand underline" href="{{ route('admin.payments.show', $payment) }}">{{ $payment->reference }}</a></td>
                        <td>
                            <p>{{ $payment->user?->name ?? 'DELETED' }}</p>
                            <p class="text-xs text-ink/50">{{ $payment->user?->phone ?? '—' }}</p>
                        </td>
                        <td>{{ $payment->method?->name ?? 'DELETED' }}</td>
                        <td>{{ money($payment->amount) }} <span class="text-xs text-ink/45">charged {{ money($payment->charged_amount) }}</span></td>
                        <td>{{ $payment->created_at?->format('d M Y H:i') ?? '—' }}</td>
                        <td>
                            @include('partials.status', ['status' => $payment->status])
                            @if (($payment->payload['purpose'] ?? '') === 'auction_entry_fee')
                                <p class="mt-1 text-xs font-semibold text-brand">Direct entry fee</p>
                                @if (! empty($payment->payload['refund_required']))
                                    <p class="mt-1 text-xs font-bold text-rose-700">Refund review required</p>
                                @endif
                            @endif
                            @if ($payment->retention_archived_at)<span class="mt-1 block text-xs text-ink/45">Archived</span>@endif
                        </td>
                        <td>
                            <div class="flex flex-wrap gap-2">
                                <a class="btn btn-soft" href="{{ route('admin.payments.show', $payment) }}">Details</a>
                                @if ($payment->status === 'pending_review' && $payment->method?->driver === 'manual')
                                    <form method="POST" action="{{ route('admin.payments.approve', $payment) }}">@csrf<button class="btn btn-mint" type="submit">Verify</button></form>
                                    <form method="POST" action="{{ route('admin.payments.reject', $payment) }}" class="flex gap-2">@csrf<input class="field" name="reason" placeholder="Reason" required><button class="btn btn-danger" type="submit">Reject</button></form>
                                @endif
                                @if ($payment->status !== 'deleted')
                                    <form method="POST" action="{{ route('admin.payments.delete', $payment) }}" onsubmit="return confirm('Mark this deposit deleted? If credited, its amount will be reversed from available wallet funds. Financial history is retained.');">
                                        @csrf @method('DELETE')
                                        <button class="btn btn-danger" type="submit">Delete</button>
                                    </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-ink/50">No deposits match this search.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $payments->links() }}</div>
</div>
@endsection
