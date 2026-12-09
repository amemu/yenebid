@foreach ($participations as $participation)
    @if ($participation->auction)
        @php
            $wonThis = $participation->auction->result
                && $participation->auction->result->published_at
                && (int) $participation->auction->result->winner_user_id === (int) auth()->id();
            $completedAuction = in_array($participation->auction->status, ['completed', 'completed_no_winner'], true);
        @endphp
        <a class="card flex h-full min-w-0 flex-col overflow-hidden transition hover:border-brand hover:shadow-lg" href="{{ route('auctions.show', $participation->auction) }}">
            <img src="{{ $participation->auction->imageUrl() }}" alt="{{ $participation->auction->title }}" class="aspect-[4/3] w-full object-cover" loading="lazy" decoding="async">
            <span class="flex min-w-0 flex-1 flex-col gap-3 p-3 sm:p-4">
                <span class="flex flex-wrap items-start justify-between gap-2">
                    <span class="min-w-0 flex-1 font-bold leading-snug">{{ $participation->auction->title }}</span>
                    @if ($wonThis)
                        <span class="rounded-full bg-accent px-2 py-0.5 text-[10px] font-extrabold tracking-wide text-ink uppercase">{{ $completedAuction ? 'Won · Completed' : 'You won' }}</span>
                    @endif
                </span>
                <span class="text-xs text-ink/50">
                    <span class="font-mono">{{ $participation->auction->reference }}</span>
                    @if ($participation->auction->category) · {{ $participation->auction->category->name }} @endif
                    @if ($participation->auction->condition) · {{ ucfirst($participation->auction->condition) }} @endif
                </span>
                <span class="mt-auto space-y-1 text-xs text-ink/60">
                    <span class="block">Joined {{ $participation->joined_at?->timezone(config('app.timezone'))->format('d M Y') ?? '—' }}</span>
                    <span class="block">Entry {{ money($participation->fee_amount) }}</span>
                    <span class="block">Bid range {{ money($participation->auction->min_bid) }}–{{ money($participation->auction->max_bid) }}</span>
                    @if ($participation->auction->estimated_value)
                        <span class="block">Estimated {{ money($participation->auction->estimated_value) }}</span>
                    @endif
                </span>
                <span class="flex items-center gap-2 self-start">
                    @include('partials.status', ['status' => $participation->auction->publicStatus()])
                </span>
            </span>
        </a>
    @else
        <div class="card p-4 text-sm text-ink/55">DELETED — the original auction is no longer available. Your historical participation is retained.</div>
    @endif
@endforeach
