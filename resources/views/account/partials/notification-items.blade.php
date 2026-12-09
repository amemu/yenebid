@foreach ($notifications as $notification)
    <form method="POST" action="{{ route('notifications.read', $notification) }}" data-notification-row class="flex items-start gap-3 rounded-2xl border border-line bg-white px-3.5 py-2.5 {{ $notification->read_at ? 'opacity-70' : 'border-brand/30 bg-brand-soft/30' }}">
        @csrf
        <button class="min-w-0 flex-1 text-left" type="submit">
            <span class="flex items-start justify-between gap-3">
                <span class="text-sm font-semibold leading-snug">{{ $notification->title }}</span>
                <span class="shrink-0 text-[11px] font-semibold text-ink/40">{{ $notification->created_at->timezone(config('app.timezone'))->format('d M · H:i') }}</span>
            </span>
            <span class="mt-0.5 block text-xs leading-snug text-ink/55">{{ \Illuminate\Support\Str::limit($notification->body, 110) }}</span>
        </button>
        @unless ($notification->read_at)
            <span class="mt-1 h-2 w-2 shrink-0 rounded-full bg-brand" data-unread-indicator></span>
        @endunless
    </form>
@endforeach
