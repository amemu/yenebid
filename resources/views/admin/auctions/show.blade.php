@extends('layouts.admin')
@section('content')
@php
    $canCancel = ! in_array($auction->status, ['completed', 'completed_no_winner', 'cancelled', 'archived', 'awaiting_approval'], true);
    $participantRows = $auction->participants->map(fn ($participant) => [
        'name' => $participant->user?->name ?: '—',
        'phone' => $participant->user?->phone ?: '—',
        'status' => $participant->status,
        'fee' => (string) $participant->fee_amount,
        'joined' => optional($participant->joined_at)->timezone(config('app.timezone'))->format('d M Y H:i'),
    ])->values();
    $bidRows = $auction->bids->sortByDesc('submitted_at')->values()->map(fn ($bid) => [
        'reference' => $bid->reference,
        'name' => $bid->user?->name ?: '—',
        'phone' => $bid->user?->phone ?: '—',
        'amount' => (string) $bid->amount,
        'status' => $bid->status,
        'submitted' => optional($bid->submitted_at)->timezone(config('app.timezone'))->format('d M Y H:i'),
    ])->values();
@endphp
<div class="mx-auto max-w-6xl space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <p class="text-sm font-semibold text-brand">Item ID {{ $auction->reference }}</p>
            <h1 class="font-display text-4xl">{{ $auction->title }}</h1>
            <p class="mt-2 text-sm text-ink/55">{{ $auction->category?->name }} · {{ ucfirst($auction->condition) }}</p>
        </div>
        @include('partials.status', ['status' => $auction->status])
    </div>

    <section class="card p-5" x-data="{ cancelOpen: {{ $canCancel && $errors->has('reason') ? 'true' : 'false' }} }">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h2 class="font-bold">Auction actions</h2>
                <p class="mt-1 text-sm text-ink/55">
                    Pause, set live, cancel, archive, and featured controls.
                    @if ($auction->is_featured)
                        <span class="font-semibold text-brand">Currently featured.</span>
                    @endif
                </p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a class="btn btn-ghost" href="{{ route('admin.auctions.edit', $auction) }}">Edit</a>
                <form method="POST" action="{{ route('admin.auctions.duplicate', $auction) }}">@csrf<button class="btn btn-ghost" type="submit">Duplicate</button></form>
                <a class="btn btn-ghost" href="{{ route('auctions.show', $auction) }}">Public page</a>
            </div>
        </div>

        <div class="mt-4 flex flex-wrap gap-2">
            @if (in_array($auction->status, ['draft', 'scheduled'], true))
                <form method="POST" action="{{ route('admin.auctions.publish', $auction) }}">@csrf<button class="btn btn-mint" type="submit">Publish</button></form>
            @endif

            @if ($auction->status === 'live')
                <form method="POST" action="{{ route('admin.auctions.transition', $auction) }}">@csrf<input type="hidden" name="status" value="paused"><button class="btn btn-ghost" type="submit">Pause</button></form>
            @endif

            @if (in_array($auction->status, ['paused', 'scheduled', 'cancelled', 'draft'], true))
                <form method="POST" action="{{ route('admin.auctions.transition', $auction) }}">
                    @csrf
                    <input type="hidden" name="status" value="live">
                    <button class="btn btn-primary" type="submit">Set live</button>
                </form>
            @endif

            @if ($canCancel)
                <button class="btn btn-danger" type="button" @click="cancelOpen = !cancelOpen">Cancel</button>
            @endif

            @if ($auction->status !== 'archived')
                <form method="POST" action="{{ route('admin.auctions.transition', $auction) }}">@csrf<input type="hidden" name="status" value="archived"><button class="btn btn-soft" type="submit">Archive</button></form>
            @endif

            @if (in_array($auction->status, ['draft', 'archived', 'cancelled'], true) && $auction->participants->isEmpty() && $auction->bids->isEmpty() && ! $auction->result)
                <form method="POST" action="{{ route('admin.auctions.destroy', $auction) }}" onsubmit="return confirm('Permanently delete this auction and its images?')">
                    @csrf
                    @method('DELETE')
                    <button class="btn btn-danger" type="submit">Delete permanently</button>
                </form>
            @endif

            @if (! $auction->is_featured)
                <form method="POST" action="{{ route('admin.auctions.feature', $auction) }}">@csrf<input type="hidden" name="featured" value="1"><button class="btn btn-accent" type="submit">Mark featured</button></form>
            @else
                <form method="POST" action="{{ route('admin.auctions.feature', $auction) }}">@csrf<input type="hidden" name="featured" value="0"><button class="btn btn-ghost" type="submit">Remove featured</button></form>
            @endif

            @if (! in_array($auction->status, ['completed', 'completed_no_winner', 'cancelled', 'archived', 'awaiting_approval'], true))
                <form method="POST" action="{{ route('admin.auctions.close', $auction) }}">
                    @csrf
                    <button class="btn btn-primary" type="submit">Close and calculate</button>
                </form>
            @endif

            @if ($auction->result && ! $auction->result->published_at)
                <form method="POST" action="{{ route('admin.results.publish', $auction->result) }}">
                    @csrf
                    <button class="btn btn-mint" type="submit">Approve and publish result</button>
                </form>
            @endif
        </div>

        @unless (filled($auction->pickup_location))
            <p class="mt-3 rounded-2xl bg-amber-50 px-4 py-3 text-sm text-amber-900">Save a winner pickup place below before Close and calculate. Early close before the deadline is allowed once pickup is saved.</p>
        @endunless

        @if ($canCancel)
            <form
                class="mt-4 grid gap-3 rounded-2xl border border-rose-200 bg-rose-50/60 p-4 md:grid-cols-[1fr_auto]"
                method="POST"
                action="{{ route('admin.auctions.cancel', $auction) }}"
                x-show="cancelOpen"
                x-cloak
            >
                @csrf
                <div>
                    <label class="label">Cancel reason</label>
                    <input class="field" name="reason" placeholder="Why this auction is cancelled" required minlength="8">
                </div>
                <div class="flex items-end gap-2">
                    <button class="btn btn-danger" type="submit">Confirm cancel</button>
                    <button class="btn btn-ghost" type="button" @click="cancelOpen = false">Back</button>
                </div>
            </form>
        @endif
    </section>

    <div class="grid gap-4 md:grid-cols-3">
        <article class="stat-card">
            <p class="text-sm text-ink/55">Bid range</p>
            <p class="mt-2 text-xl font-extrabold">{{ money($auction->min_bid) }} – {{ money($auction->max_bid) }}</p>
            <p class="mt-1 text-xs text-ink/45">Entry fee {{ money($auction->participation_fee) }} · winning amount due at handover</p>
        </article>
        <article class="stat-card">
            <p class="text-sm text-ink/55">Schedule</p>
            <p class="mt-2 text-sm font-semibold">Opens {{ $auction->opens_at->timezone(config('app.timezone'))->format('d M Y H:i') }}</p>
            <p class="mt-1 text-sm font-semibold">Closes {{ $auction->closes_at->timezone(config('app.timezone'))->format('d M Y H:i') }}</p>
        </article>
        <article class="stat-card">
            <p class="text-sm text-ink/55">Activity</p>
            <p class="mt-2 text-3xl font-extrabold">{{ $auction->participants->count() }}</p>
            <p class="mt-1 text-xs text-ink/45">{{ $auction->bids->where('status', 'accepted')->count() }} accepted sealed bids</p>
        </article>
    </div>

    @if ($auction->result)
        @php $result = $auction->result; @endphp
        <section class="overflow-hidden rounded-[1.75rem] border {{ $result->published_at ? 'border-emerald-200 bg-gradient-to-br from-emerald-50 to-white' : 'border-amber-200 bg-gradient-to-br from-amber-50 to-white' }}">
            <div class="flex flex-wrap items-start justify-between gap-4 border-b border-black/5 px-5 py-4">
                <div>
                    <p class="text-xs font-bold tracking-[0.14em] uppercase {{ $result->published_at ? 'text-emerald-700' : 'text-amber-700' }}">
                        {{ $result->published_at ? 'Finalized result' : 'Calculated — awaiting publish' }}
                    </p>
                    <h2 class="mt-1 text-2xl font-extrabold text-ink">
                        @if ($result->winner_user_id)
                            {{ $result->winner?->name ?? 'Winner' }}
                        @else
                            No unique bid
                        @endif
                    </h2>
                </div>
                <div class="flex flex-wrap gap-2">
                    @include('partials.status', ['status' => $result->status])
                    <a class="btn btn-ghost" href="{{ route('admin.results.show', $result) }}">Open calculation</a>
                </div>
            </div>
            @if ($result->winner_user_id)
                <div class="grid gap-4 p-5 sm:grid-cols-2 lg:grid-cols-4">
                    <div>
                        <p class="text-xs font-semibold text-ink/45">Winning bid</p>
                        <p class="mt-1 text-2xl font-extrabold text-brand">{{ money($result->winning_amount) }}</p>
                    </div>
                    <div>
                        <p class="text-xs font-semibold text-ink/45">Winner phone</p>
                        <p class="mt-1 font-semibold">{{ $result->winner?->phone ?: '—' }}</p>
                    </div>
                    <div>
                        <p class="text-xs font-semibold text-ink/45">Bid ID</p>
                        <p class="mt-1 font-mono text-sm font-semibold">{{ $result->winningBid?->reference ?: '—' }}</p>
                    </div>
                    <div>
                        <p class="text-xs font-semibold text-ink/45">Pickup place</p>
                        <p class="mt-1 font-semibold">{{ $auction->pickup_location ?: 'Not set' }}</p>
                        @if ($auction->pickup_instructions)
                            <p class="mt-0.5 text-xs text-ink/50">{{ $auction->pickup_instructions }}</p>
                        @endif
                    </div>
                </div>
            @else
                <p class="px-5 py-4 text-sm text-ink/60">No amount was submitted exactly once.</p>
            @endif
            @if ($result->published_at)
                <p class="border-t border-black/5 px-5 py-3 text-xs text-ink/45">Published {{ $result->published_at->timezone(config('app.timezone'))->format('d M Y H:i') }} · participants notified</p>
            @endif
            @if ($auction->delivery && in_array($auction->delivery->status, ['delivered', 'collected'], true))
                <p class="border-t border-emerald-200 bg-emerald-50 px-5 py-3 text-sm font-semibold text-emerald-800">
                    Item {{ $auction->delivery->status }} to winner {{ $auction->delivery->user?->name ?? $result->winner?->name }}.
                </p>
            @elseif ($auction->delivery)
                <p class="border-t border-black/5 px-5 py-3 text-xs text-ink/55">
                    Fulfillment status: {{ $auction->delivery->status }} ({{ $auction->delivery->method }})
                </p>
            @endif
        </section>
    @endif

    <form class="card space-y-3 p-4" method="POST" action="{{ route('admin.auctions.pickup', $auction) }}">
        @csrf @method('PUT')
        <div>
            <h2 class="font-semibold">Winner pickup</h2>
            <p class="mt-1 text-sm text-ink/55">
                @if ($auction->pickup_location)
                    Saved below. Update anytime — a published winner is notified on save.
                @else
                    Save a pickup place before you close and calculate.
                @endif
            </p>
        </div>
        <div class="grid gap-3 md:grid-cols-2">
            <div>
                <label class="label">Pickup place</label>
                <input class="field" name="pickup_location" value="{{ old('pickup_location', $auction->pickup_location) }}" placeholder="e.g. Bole warehouse desk" required>
            </div>
            <div>
                <label class="label">Instructions</label>
                <input class="field" name="pickup_instructions" value="{{ old('pickup_instructions', $auction->pickup_instructions) }}" placeholder="Bring ID and Bid ID">
            </div>
        </div>
        <button class="btn btn-accent" type="submit">Save pickup place</button>
    </form>

    <section class="card p-4" x-data="adminListSearch(@js($participantRows))">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h2 class="font-semibold">Participants</h2>
                <p class="mt-1 text-sm text-ink/55"><span x-text="filtered.length"></span> of {{ $participantRows->count() }} shown</p>
            </div>
            <div class="w-full sm:w-80">
                <label class="label">Search participants</label>
                <input class="field" type="search" x-model="query" placeholder="Name, phone, fee, status…">
            </div>
        </div>
        <div class="mt-4 overflow-x-auto">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Phone</th>
                        <th>Entry fee</th>
                        <th>Status</th>
                        <th>Joined</th>
                    </tr>
                </thead>
                <tbody>
                    <template x-for="row in filtered" :key="row.phone + row.name">
                        <tr>
                            <td class="font-semibold" x-text="row.name"></td>
                            <td class="font-mono text-xs" x-text="row.phone"></td>
                            <td x-text="formatMoney(row.fee)"></td>
                            <td class="capitalize" x-text="row.status"></td>
                            <td x-text="row.joined"></td>
                        </tr>
                    </template>
                </tbody>
            </table>
            <p class="px-1 py-4 text-sm text-ink/50" x-show="!filtered.length">No participants match this search.</p>
        </div>
    </section>

    <section class="table-wrap overflow-x-auto" x-data="adminListSearch(@js($bidRows))">
        <div class="flex flex-wrap items-end justify-between gap-3 border-b border-line px-4 py-3">
            <div>
                <h2 class="font-semibold">Sealed bids</h2>
                <p class="mt-1 text-sm text-ink/55"><span x-text="filtered.length"></span> of {{ $bidRows->count() }} shown</p>
            </div>
            <div class="w-full sm:w-80">
                <label class="label">Search sealed bids</label>
                <input class="field" type="search" x-model="query" placeholder="Bid ID, name, phone, amount, status…">
            </div>
        </div>
        <table class="data-table">
            <thead>
                <tr>
                    <th>Bid ID</th>
                    <th>Participant</th>
                    <th>Amount</th>
                    <th>Status</th>
                    <th>Submitted</th>
                </tr>
            </thead>
            <tbody>
                <template x-for="row in filtered" :key="row.reference">
                    <tr>
                        <td class="font-mono text-xs font-semibold" x-text="row.reference"></td>
                        <td>
                            <span class="font-semibold" x-text="row.name"></span>
                            <span class="mt-0.5 block text-xs text-ink/50" x-text="row.phone"></span>
                        </td>
                        <td x-text="formatMoney(row.amount)"></td>
                        <td class="capitalize" x-text="row.status"></td>
                        <td x-text="row.submitted"></td>
                    </tr>
                </template>
            </tbody>
        </table>
        <p class="px-4 py-4 text-sm text-ink/50" x-show="!filtered.length">No sealed bids match this search.</p>
    </section>
</div>
@endsection
