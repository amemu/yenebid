@extends('layouts.admin')
@section('content')
<div class="mx-auto max-w-6xl" x-data="bulkTable">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <p class="kicker">Catalog</p>
            <h1 class="section-title">Auctions</h1>
        </div>
        <a class="btn btn-primary" href="{{ route('admin.auctions.create') }}">New auction</a>
    </div>

    <div class="mt-6">
        @include('admin.partials.list-filters', [
            'action' => route('admin.auctions.index'),
            'filters' => $filters,
            'placeholder' => 'Item name, ID, or winner',
            'statuses' => $statuses,
            'status' => $status,
            'exportRoute' => 'admin.exports.auctions',
        ])
    </div>

    <form class="mt-4" method="POST" action="{{ route('admin.auctions.bulk') }}">
        @csrf
        <div class="mb-3 flex flex-wrap items-end gap-2 rounded-[1.25rem] border border-line bg-white p-3" x-show="selected.length" x-cloak x-data="{ action: 'pause' }">
            <span class="self-center text-sm font-semibold" x-text="selected.length + ' selected'"></span>
            <div>
                <label class="label mb-1">Action</label>
                <select class="field max-w-[220px]" name="bulk_action" x-model="action" required>
                    <option value="pause">Pause</option>
                    <option value="live">Set live</option>
                    <option value="cancel">Cancel</option>
                    <option value="archive">Archive</option>
                    <option value="feature">Mark featured</option>
                    <option value="unfeature">Remove featured</option>
                </select>
            </div>
            <div class="min-w-[16rem] flex-1" x-show="action === 'cancel'" x-cloak>
                <label class="label mb-1">Cancel reason</label>
                <input class="field" name="reason" placeholder="Why these auctions are cancelled" :required="action === 'cancel'">
            </div>
            <button class="btn btn-primary" type="submit">Apply</button>
        </div>

        <div class="table-wrap overflow-x-auto">
            <table class="data-table">
                <thead>
                    <tr>
                        <th class="w-10"><input type="checkbox" @change="toggleAll($event)"></th>
                        <th>Item</th>
                        <th>Status</th>
                        <th>Fee</th>
                        <th>Starts</th>
                        <th>Closes</th>
                        <th>Participants</th>
                        <th>Bids</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($auctions as $auction)
                        <tr class="hover:bg-brand-soft/40">
                            <td><input type="checkbox" name="ids[]" value="{{ $auction->id }}" @change="sync()"></td>
                            <td>
                                <p class="font-semibold">{{ $auction->title }}</p>
                                <p class="font-mono text-xs text-ink/45">Item ID {{ $auction->reference }}</p>
                                @if ($auction->result?->winner)
                                    <p class="mt-1 text-xs text-ink/55">Winner: {{ $auction->result->winner->name }}</p>
                                @endif
                                @if (in_array($auction->delivery?->status, ['delivered', 'collected'], true))
                                    <p class="mt-1 text-xs font-semibold text-emerald-700">Item {{ $auction->delivery->status }} to winner</p>
                                @endif
                            </td>
                            <td>@include('partials.status', ['status' => $auction->status])</td>
                            <td>{{ money($auction->participation_fee) }}</td>
                            <td>{{ $auction->opens_at?->timezone(config('app.timezone'))->format('d M Y H:i') ?? '—' }}</td>
                            <td>{{ $auction->closes_at->timezone(config('app.timezone'))->format('d M H:i') }}</td>
                            <td>{{ $auction->participants_count }}</td>
                            <td>{{ $auction->bids_count }}</td>
                            <td>
                                <div class="flex flex-wrap gap-2">
                                    <a class="btn btn-soft" href="{{ route('admin.auctions.show', $auction) }}">Open</a>
                                    <a class="btn btn-primary" href="{{ route('admin.auctions.edit', $auction) }}">Edit</a>
                                    <form method="POST" action="{{ route('admin.auctions.duplicate', $auction) }}">
                                        @csrf
                                        <button class="btn btn-ghost" type="submit">Duplicate</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="text-ink/50">No auctions match this filter.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </form>
    <div class="mt-4">{{ $auctions->links() }}</div>
</div>
@endsection
