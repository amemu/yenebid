@extends('layouts.app')
@section('content')
<div class="page-shell max-w-3xl">
    <a class="text-sm font-semibold text-brand" href="{{ route('support.index') }}">← Support</a>
    <p class="mt-3 text-sm text-ink/50">{{ $ticket->reference }}</p>
    <h1 class="section-title">{{ $ticket->subject }}</h1>
    <div class="mt-2">@include('partials.status', ['status' => $ticket->status])</div>

    <div class="card mt-6 space-y-4 p-5">
        <div class="rounded-2xl bg-paper p-4">
            <p class="text-xs font-semibold text-ink/45">You · {{ $ticket->created_at->timezone(config('app.timezone'))->format('d M Y H:i') }}</p>
            <p class="mt-2 whitespace-pre-line text-sm">{{ $ticket->body }}</p>
            @if ($ticket->hasAttachment() && ($ticket->user_id === auth()->id() || auth()->user()->canAdmin('tickets.download')))
                <a class="btn btn-ghost mt-3" href="{{ route('support.attachment', $ticket) }}">Download evidence: {{ $ticket->attachment_name }}</a>
            @endif
        </div>
        @foreach ($ticket->messages as $message)
            <div class="rounded-2xl border border-line p-4">
                <p class="text-xs font-semibold text-ink/45">{{ $message->user->name }} · {{ $message->created_at->timezone(config('app.timezone'))->format('d M Y H:i') }}</p>
                <p class="mt-2 whitespace-pre-line text-sm">{{ $message->body }}</p>
                @if ($message->hasAttachment() && ($ticket->user_id === auth()->id() || auth()->user()->canAdmin('tickets.download')))
                    <a class="btn btn-ghost mt-3" href="{{ route('support.message.attachment', [$ticket, $message]) }}">Download: {{ $message->attachment_name }}</a>
                @endif
            </div>
        @endforeach
    </div>

    @if ($ticket->status !== 'closed' && ($ticket->user_id === auth()->id() || auth()->user()->canAdmin('tickets.update')))
        <form class="card mt-6 space-y-3 p-5" method="POST" action="{{ route('support.reply', $ticket) }}" enctype="multipart/form-data">
            @csrf
            <h2 class="font-bold">Add a reply</h2>
            <textarea class="field min-h-28" name="body" required></textarea>
            <div>
                <label class="label">Attach evidence</label>
                <input class="field" type="file" name="attachment" accept=".jpg,.jpeg,.png,.webp,.pdf">
            </div>
            <button class="btn btn-primary" type="submit">Send reply</button>
        </form>
    @endif
</div>
@endsection
