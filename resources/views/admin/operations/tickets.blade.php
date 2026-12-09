@extends('layouts.admin')
@section('content')
<div class="mx-auto max-w-6xl">
    <div class="mb-6">
        <p class="kicker">Support</p>
        <h1 class="section-title">Tickets</h1>
    </div>

    <div class="pill-nav mb-6">
        @foreach ([
            'open' => 'Open ('.$counts['open'].')',
            'closed' => 'Closed ('.$counts['closed'].')',
            'answered' => 'Answered ('.$counts['answered'].')',
            'all' => 'All ('.$counts['all'].')',
        ] as $key => $label)
            <a href="{{ route('admin.tickets.index', ['status' => $key]) }}" class="pill-link {{ $tab === $key ? 'pill-link-active' : '' }}">{{ $label }}</a>
        @endforeach
    </div>

    @if ($tab === 'closed')
        <form method="POST" action="{{ route('admin.tickets.bulk-delete') }}" onsubmit="return confirm('Permanently delete the selected closed tickets, messages, and attachments? This cannot be undone.')">
            @csrf
            <div class="mb-3 flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-amber-200 bg-amber-50 p-4">
                <p class="text-sm text-amber-950">Only delete tickets you select. Deletion permanently removes their messages and attachments.</p>
                <button class="btn btn-danger" type="submit" @disabled($tickets->isEmpty())>Delete selected closed tickets</button>
            </div>
    @endif

    <div class="table-wrap overflow-x-auto">
        <table class="data-table">
            <thead>
                <tr>
                    @if ($tab === 'closed')
                        <th><input type="checkbox" aria-label="Select all visible closed tickets" data-closed-ticket-select-all></th>
                    @endif
                    <th>Reference</th>
                    <th>Subject</th>
                    <th>User</th>
                    <th>Status</th>
                    <th>Updated</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($tickets as $ticket)
                    <tr class="hover:bg-brand-soft/40">
                        @if ($tab === 'closed')
                            <td><input type="checkbox" name="ticket_ids[]" value="{{ $ticket->id }}" aria-label="Select ticket {{ $ticket->reference }}" data-closed-ticket></td>
                        @endif
                        <td class="font-semibold">{{ $ticket->reference }}</td>
                        <td>{{ $ticket->subject }}</td>
                        <td>{{ $ticket->user?->phone ?? 'Deleted participant' }}</td>
                        <td>@include('partials.status', ['status' => $ticket->status])</td>
                        <td>{{ $ticket->updated_at->timezone(config('app.timezone'))->format('d M H:i') }}</td>
                        <td><a class="btn btn-soft" href="{{ route('admin.tickets.show', $ticket) }}">Open</a></td>
                    </tr>
                @empty
                    <tr><td colspan="{{ $tab === 'closed' ? 7 : 6 }}" class="text-ink/50">No tickets in this tab.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($tab === 'closed')
        </form>
        <script>
            document.querySelector('[data-closed-ticket-select-all]')?.addEventListener('change', (event) => {
                document.querySelectorAll('[data-closed-ticket]').forEach((box) => {
                    box.checked = event.target.checked;
                });
            });
        </script>
    @endif
    <div class="mt-4">{{ $tickets->links() }}</div>
</div>
@endsection
