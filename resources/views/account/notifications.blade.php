@extends('layouts.app')
@section('content')
<div class="page-shell">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div>
            <p class="kicker">Inbox</p>
            <h1 class="section-title">Notifications</h1>
        </div>
        <form method="POST" action="{{ route('notifications.read-all') }}" data-mark-notifications-read="page">
            @csrf
            <button class="btn btn-ghost" type="submit">Mark all as read</button>
            <span class="sr-only" data-mark-read-status aria-live="polite"></span>
        </form>
    </div>
    @include('partials.account-pills')

    <div
        class="mt-6"
        x-data="loadMore(@js(request()->fullUrlWithoutQuery(['page', 'ajax'])), {{ $notifications->hasMorePages() ? 'true' : 'false' }})"
    >
        <div class="space-y-2" x-ref="list">
            @include('account.partials.notification-items', ['notifications' => $notifications])
        </div>
        @if ($notifications->isEmpty())
            <div class="card p-6 text-sm text-ink/60">You have no notifications.</div>
        @endif
        <div class="mt-4" x-show="hasMore" x-cloak>
            <button type="button" class="btn btn-ghost w-full sm:w-auto" @click="more()" :disabled="loading">
                <span x-text="loading ? 'Loading…' : 'See more'"></span>
            </button>
        </div>
    </div>
</div>
@endsection
