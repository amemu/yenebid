@extends('layouts.app')
@section('content')
<div class="page-shell">
    <div class="mb-6">
        <p class="kicker">Help</p>
        <h1 class="section-title">Support</h1>
    </div>
    @include('partials.account-pills')

    <div class="mt-8 grid gap-6 lg:grid-cols-[1fr_0.9fr]">
        <form class="card space-y-4 p-5" method="POST" action="{{ route('support.store') }}" enctype="multipart/form-data">
            @csrf
            <h2 class="font-bold">Open a ticket</h2>
            <div><label class="label">Subject</label><input class="field" name="subject" required></div>
            <div><label class="label">Message</label><textarea class="field min-h-28" name="body" required></textarea></div>
            <div>
                <label class="label">Evidence (optional)</label>
                <input class="field" type="file" name="attachment" accept=".jpg,.jpeg,.png,.webp,.pdf">
                <p class="mt-1 text-xs text-ink/50">Attach a screenshot, photo, or PDF (max 5 MB).</p>
            </div>
            <button class="btn btn-primary" type="submit">Send</button>
        </form>
        <div class="space-y-3">
            @forelse ($items as $ticket)
                <a class="card block p-4 hover:border-brand" href="{{ route('support.show', $ticket) }}">
                    <span class="font-bold">{{ $ticket->subject }}</span>
                    <span class="mt-1 flex items-center justify-between text-sm text-ink/50">
                        <span>{{ $ticket->reference }}</span>
                        @include('partials.status', ['status' => $ticket->status])
                    </span>
                </a>
            @empty
                <div class="card p-8 text-ink/60">No tickets yet.</div>
            @endforelse
            <div>{{ $items->links() }}</div>
        </div>
    </div>
</div>
@endsection
