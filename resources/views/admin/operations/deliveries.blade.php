@extends('layouts.admin')
@section('content')
<div class="mx-auto max-w-6xl" x-data="bulkTable">
    <div>
        <p class="kicker">Operations</p>
        <h1 class="section-title">Delivery and collection</h1>
        <p class="mt-1 text-sm text-ink/55">Record the winning amount when an item is handed over. The winner's wallet is not charged. Filter by date or status, update rows inline, or delete selected records.</p>
    </div>

    <div class="mt-6">
        @include('admin.partials.list-filters', [
            'action' => route('admin.deliveries.index'),
            'filters' => $filters,
            'placeholder' => 'Winner name, phone, or item',
            'statuses' => $statuses,
            'status' => $filters['status'] ?? '',
            'exportRoute' => 'admin.exports.deliveries',
        ])
    </div>

    <form id="bulk-deliveries" class="mt-4" method="POST" action="{{ route('admin.deliveries.bulk') }}">
        @csrf
        <div class="mb-3 flex flex-wrap items-center gap-2 rounded-[1.25rem] border border-line bg-white p-3" x-show="selected.length" x-cloak>
            <span class="text-sm font-semibold" x-text="selected.length + ' selected'"></span>
            <input type="hidden" name="bulk_action" value="delete">
            <button
                class="btn btn-danger"
                type="submit"
                onclick="return confirm('Delete the selected delivery records? This cannot be undone.')"
            >Delete selected</button>
        </div>
    </form>

    <div class="table-wrap overflow-x-auto">
        <table class="data-table">
            <thead>
                <tr>
                    <th class="w-10"><input type="checkbox" form="bulk-deliveries" @change="toggleAll($event)"></th>
                    <th>Item</th>
                    <th>Winner</th>
                    <th>Created</th>
                    <th>Status</th>
                    <th>Method</th>
                    <th>Handover payment</th>
                    <th>Notes</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($deliveries as $delivery)
                    <tr class="hover:bg-brand-soft/40 align-top" x-data="{ status: @js($delivery->status), receiptRequired: @js($delivery->settlement?->status === 'pending'), paymentMethod: 'cash' }">
                        <td>
                            <input
                                form="bulk-deliveries"
                                type="checkbox"
                                name="ids[]"
                                value="{{ $delivery->id }}"
                                @change="sync()"
                            >
                        </td>
                        <td>
                            <p class="font-semibold">{{ $delivery->auction?->title ?? 'DELETED' }}</p>
                            <p class="font-mono text-xs text-ink/45">{{ $delivery->auction?->reference ?? 'DELETED' }}</p>
                            @if (in_array($delivery->status, ['delivered', 'collected'], true))
                                <p class="mt-1 text-xs font-semibold text-emerald-700">Winner notified: item {{ $delivery->status }}</p>
                            @endif
                        </td>
                        <td>
                            <p>{{ $delivery->user->name }}</p>
                            <p class="text-xs text-ink/50">{{ $delivery->user->phone }}</p>
                        </td>
                        <td class="whitespace-nowrap text-sm">
                            {{ $delivery->created_at?->timezone(config('app.timezone'))->format('d M Y') }}
                            <p class="text-xs text-ink/45">{{ $delivery->created_at?->timezone(config('app.timezone'))->format('H:i') }}</p>
                        </td>
                        <td>
                            <select class="field min-w-[8.5rem]" form="delivery-update-{{ $delivery->id }}" name="status" x-model="status">
                                @foreach (['pending','preparing','ready','shipped','delivered','collected'] as $status)
                                    <option value="{{ $status }}" @selected($delivery->status === $status)>{{ ucfirst($status) }}</option>
                                @endforeach
                            </select>
                        </td>
                        <td>
                            <select class="field min-w-[8.5rem]" form="delivery-update-{{ $delivery->id }}" name="method">
                                <option value="collection" @selected($delivery->method === 'collection')>Collection</option>
                                <option value="delivery" @selected($delivery->method === 'delivery')>Delivery</option>
                            </select>
                        </td>
                        <td class="min-w-[13rem]">
                            @if ($delivery->settlement?->status === 'paid')
                                <p class="font-semibold text-emerald-700">Payment recorded</p>
                                <p class="text-xs text-ink/55">{{ ucfirst(str_replace('_', ' ', $delivery->settlement->collection_payment_method ?? 'previous payment')) }}</p>
                                @if ($delivery->settlement->collection_payment_reference)
                                    <p class="font-mono text-xs text-ink/45">{{ $delivery->settlement->collection_payment_reference }}</p>
                                @endif
                            @elseif ($delivery->settlement?->status === 'pending')
                                <div class="space-y-2" x-show="receiptRequired && (status === 'delivered' || status === 'collected')" x-cloak>
                                    <label class="label">Payment received at handover</label>
                                    <select class="field" form="delivery-update-{{ $delivery->id }}" name="collection_payment_method" x-model="paymentMethod" :required="receiptRequired && (status === 'delivered' || status === 'collected')">
                                        <option value="cash">Cash</option>
                                        <option value="telebirr">Telebirr</option>
                                        <option value="cbe_birr">CBE Birr</option>
                                        <option value="bank_transfer">Bank transfer</option>
                                        <option value="other">Other</option>
                                    </select>
                                    <input class="field" form="delivery-update-{{ $delivery->id }}" name="collection_payment_reference" maxlength="120" placeholder="Payment reference" x-show="paymentMethod !== 'cash'" :required="paymentMethod !== 'cash'">
                                    <p class="text-xs text-ink/50">This records receipt only; no wallet debit is created.</p>
                                </div>
                                <p class="text-xs text-ink/50" x-show="!receiptRequired || (status !== 'delivered' && status !== 'collected')">Choose Delivered or Collected to record payment at handover.</p>
                            @else
                                <span class="text-xs text-ink/45">No pending settlement</span>
                            @endif
                        </td>
                        <td class="min-w-[12rem]">
                            <input
                                class="field"
                                form="delivery-update-{{ $delivery->id }}"
                                name="admin_notes"
                                value="{{ $delivery->admin_notes }}"
                                placeholder="Notes"
                            >
                        </td>
                        <td>
                            <form
                                id="delivery-update-{{ $delivery->id }}"
                                method="POST"
                                action="{{ route('admin.deliveries.update', $delivery) }}"
                            >
                                @csrf
                                @method('PUT')
                                <button class="btn btn-primary" type="submit">Update</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="text-ink/50">No deliveries match this search.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $deliveries->links() }}</div>
</div>
@endsection
