@php($isMobileNotificationMenu = (bool) ($mobile ?? false))

<div
    class="relative {{ $isMobileNotificationMenu ? 'sm:hidden' : 'hidden sm:block' }}"
    data-notification-menu
    @click.outside="{{ $isMobileNotificationMenu ? 'mobileNotes = false' : 'notes = false' }}"
    @if ($isMobileNotificationMenu)
        x-on:scroll.window.passive="if (mobileNotes) positionMobileNotifications()"
        x-on:resize.window="if (mobileNotes) positionMobileNotifications()"
    @endif
>
    <button
        type="button"
        @if ($isMobileNotificationMenu)
            class="relative inline-flex h-11 w-11 items-center justify-center rounded-full border border-line bg-white text-sm"
            @click="mobileNotes = !mobileNotes; menu = false; closeNav(); if (mobileNotes) $nextTick(() => positionMobileNotifications())"
            aria-expanded="false"
            :aria-expanded="mobileNotes.toString()"
            aria-controls="mobile-notification-menu"
        @else
            class="relative rounded-full border border-line bg-white p-2 text-sm"
            @click="notes = !notes; menu = false; closeNav()"
            aria-expanded="false"
            :aria-expanded="notes.toString()"
            aria-controls="desktop-notification-menu"
        @endif
        title="Notifications"
        aria-label="Notifications"
    >
        <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/></svg>
        <span data-unread-notification-badge class="absolute -top-1 -right-1 rounded-full bg-accent px-1.5 text-[10px] font-bold text-ink" @if (! $unreadNotifications) hidden @endif>{{ $unreadNotifications }}</span>
    </button>
    <div
        @if ($isMobileNotificationMenu)
            id="mobile-notification-menu"
            class="fixed right-4 z-50 mt-2 w-[min(20rem,calc(100vw-2rem))] overflow-hidden rounded-2xl border border-line bg-white shadow-xl"
            style="top: calc(env(safe-area-inset-top, 0px) + 7rem)"
            x-show="mobileNotes"
        @else
            id="desktop-notification-menu"
            class="absolute right-0 z-50 mt-2 w-[min(20rem,calc(100vw-2rem))] overflow-hidden rounded-2xl border border-line bg-white shadow-xl"
            x-show="notes"
        @endif
        x-cloak
    >
        <div class="flex items-center justify-between gap-2 border-b border-line px-3.5 py-2.5">
            <p class="text-xs font-semibold tracking-wide text-ink">Notifications</p>
            <form method="POST" action="{{ route('notifications.read-all') }}" data-mark-notifications-read="menu">
                @csrf
                <button type="submit" class="text-[11px] font-semibold text-brand hover:underline disabled:cursor-not-allowed disabled:text-ink/35 disabled:no-underline" @disabled(! $unreadNotifications)>Mark all read</button>
                <span class="sr-only" data-mark-read-status aria-live="polite"></span>
            </form>
        </div>
        <div class="max-h-80 overflow-y-auto" data-notification-list>
            @forelse ($navNotifications->whereNull('read_at') as $note)
                <form method="POST" action="{{ route('notifications.read', $note) }}" data-notification-row data-notification-id="{{ $note->id }}" class="border-b border-line/70">
                    @csrf
                    <button type="submit" class="w-full px-3.5 py-2.5 text-left hover:bg-brand-soft/50">
                        <p class="text-xs font-semibold leading-snug text-ink">{{ $note->title }}</p>
                        <p class="mt-0.5 text-[11px] leading-snug text-ink/55 line-clamp-2">{{ $note->body }}</p>
                        <p class="mt-1 text-[10px] text-ink/40">{{ $note->created_at->timezone(config('app.timezone'))->format('d M Y · H:i') }}</p>
                    </button>
                </form>
            @empty
                <p class="px-3.5 py-7 text-center text-xs text-ink/50" data-no-notifications>No unread notifications.</p>
            @endforelse
        </div>
        <div class="grid grid-cols-3 border-t border-line">
            <form method="POST" action="{{ route('notifications.read-all') }}" data-mark-notifications-read="footer">
                @csrf
                <button type="submit" class="w-full px-3 py-2.5 text-xs font-medium text-ink/70 hover:bg-brand-soft/40 disabled:cursor-not-allowed disabled:text-ink/35" @disabled(! $unreadNotifications)>Read all</button>
                <span class="sr-only" data-mark-read-status aria-live="polite"></span>
            </form>
            <a href="{{ route('notifications.index') }}" class="flex items-center justify-center gap-1.5 px-3 py-2.5 text-xs font-medium text-brand hover:bg-brand-soft/40">
                View all
            </a>
            <div
                class="border-l border-line"
                data-webpush-controls
                data-vapid-public-key="{{ config('webpush.public_key') }}"
                data-store-url="{{ route('notifications.push.store') }}"
                data-delete-url="{{ route('notifications.push.destroy') }}"
                data-user-id="{{ auth()->id() }}"
            >
                <button
                    type="button"
                    class="flex min-h-10 w-full items-center justify-center gap-1.5 px-2 py-2.5 text-xs font-semibold text-brand hover:bg-brand-soft/40 disabled:cursor-not-allowed disabled:text-ink/40"
                    data-webpush-button
                    aria-label="Enable browser notifications"
                    title="Enable browser notifications"
                    aria-pressed="false"
                    disabled
                >
                    <svg class="h-4 w-4 shrink-0" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"></path>
                        <path d="M10 21h4"></path>
                    </svg>
                    <span data-webpush-label>Enable</span>
                </button>
            </div>
        </div>
    </div>
</div>
