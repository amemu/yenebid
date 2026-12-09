@extends('layouts.admin')
@section('content')
<div class="mx-auto max-w-4xl">
    <a class="text-sm font-semibold text-brand" href="{{ route('admin.tickets.index') }}">← All tickets</a>
    <div class="mt-3 flex flex-wrap items-start justify-between gap-4">
        <div>
            <p class="text-sm text-ink/50">{{ $ticket->reference }}</p>
            <h1 class="section-title">{{ $ticket->subject }}</h1>
            <p class="mt-1 text-sm text-ink/55">{{ $ticket->user->name }} · {{ $ticket->user->phone }}</p>
        </div>
        @include('partials.status', ['status' => $ticket->status])
    </div>

    <form class="card mt-6 flex flex-wrap items-end gap-3 p-5" method="POST" action="{{ route('admin.tickets.update', $ticket) }}">
        @csrf @method('PUT')
        <div>
            <label class="label">Status</label>
            <select class="field" name="status">
                @foreach (['open','answered','closed'] as $status)
                    <option value="{{ $status }}" @selected($ticket->status === $status)>{{ ucfirst($status) }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="label">Priority</label>
            <select class="field" name="priority">
                @foreach (['low','normal','high'] as $priority)
                    <option value="{{ $priority }}" @selected($ticket->priority === $priority)>{{ ucfirst($priority) }}</option>
                @endforeach
            </select>
        </div>
        <button class="btn btn-primary" type="submit">Save</button>
    </form>

    <section class="card mt-6 space-y-4 p-5">
        <div class="rounded-2xl bg-paper p-4">
            <p class="text-xs font-semibold text-ink/45">{{ $ticket->user->name }} · {{ $ticket->created_at->timezone(config('app.timezone'))->format('d M Y H:i') }}</p>
            <p class="mt-2 whitespace-pre-line text-sm">{{ $ticket->body }}</p>
            @if ($ticket->hasAttachment())
                <a class="btn btn-ghost mt-3" href="{{ route('support.attachment', $ticket) }}">Download evidence: {{ $ticket->attachment_name }}</a>
            @endif
        </div>
        @foreach ($ticket->messages as $message)
            <div class="rounded-2xl border border-line p-4">
                <p class="text-xs font-semibold text-ink/45">{{ $message->user->name }} · {{ $message->created_at->timezone(config('app.timezone'))->format('d M Y H:i') }}</p>
                <p class="mt-2 whitespace-pre-line text-sm">{{ $message->body }}</p>
                @if ($message->hasAttachment())
                    <a class="btn btn-ghost mt-3" href="{{ route('support.message.attachment', [$ticket, $message]) }}">Download attachment: {{ $message->attachment_name }}</a>
                @endif
            </div>
        @endforeach
    </section>

    <form class="card mt-6 space-y-3 p-5" method="POST" action="{{ route('support.reply', $ticket) }}" enctype="multipart/form-data">
        @csrf
        <h2 class="font-bold">Reply</h2>
        <textarea class="field min-h-28" name="body" required placeholder="Write a reply"></textarea>
        <div><label class="label">Attachment (optional)</label><input class="field" type="file" name="attachment" accept=".jpg,.jpeg,.png,.webp,.pdf"></div>
        <button class="btn btn-primary" type="submit">Send reply</button>
    </form>
</div>
@endsection
