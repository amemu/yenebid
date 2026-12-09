@php
    $map = [
        'live' => ['Live', 'status-live'],
        'scheduled' => ['Upcoming', 'bg-brand-soft text-brand'],
        'closing' => ['Closing', 'bg-amber-50 text-amber-900'],
        'paused' => ['Paused', 'bg-amber-50 text-amber-900'],
        'draft' => ['Draft', 'bg-paper text-ink/70'],
        'awaiting_approval' => ['Awaiting approval', 'bg-amber-50 text-amber-900'],
        'completed' => ['Completed', 'bg-mint text-white'],
        'completed_no_winner' => ['No winner', 'bg-ink text-white'],
        'cancelled' => ['Cancelled', 'bg-rose-100 text-rose-800'],
        'archived' => ['Archived', 'bg-paper text-ink/50'],
        'pending' => ['Pending', 'bg-amber-50 text-amber-900'],
        'pending_review' => ['Needs review', 'bg-amber-50 text-amber-900'],
        'succeeded' => ['Verified', 'bg-[#ecfdf8] text-mint'],
        'failed' => ['Failed', 'bg-rose-100 text-rose-800'],
        'paid' => ['Paid', 'bg-[#ecfdf8] text-mint'],
        'defaulted' => ['Defaulted', 'bg-rose-100 text-rose-800'],
        'active' => ['Active', 'bg-[#ecfdf8] text-mint'],
        'suspended' => ['Suspended', 'bg-rose-100 text-rose-800'],
        'accepted' => ['Accepted', 'bg-[#ecfdf8] text-mint'],
        'invalidated' => ['Invalidated', 'bg-rose-100 text-rose-800'],
        'published' => ['Published', 'bg-[#ecfdf8] text-mint'],
        'no_winner' => ['No winner', 'bg-paper text-ink/70'],
    ];
    $item = $map[$status] ?? [ucfirst(str_replace('_', ' ', (string) $status)), 'bg-paper text-ink/70'];
@endphp
<span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-bold tracking-wide {{ $item[1] }}">
    @if ($status === 'live')
        <span class="relative flex h-2 w-2">
            <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-mint opacity-60"></span>
            <span class="relative inline-flex h-2 w-2 rounded-full bg-mint"></span>
        </span>
    @endif
    {{ $item[0] }}
</span>
