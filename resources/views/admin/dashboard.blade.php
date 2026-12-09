@extends('layouts.admin')
@section('content')
<div class="mx-auto max-w-6xl">
    <div class="mb-6">
        <p class="kicker">Admin desk</p>
        <h1 class="section-title">Hello, {{ explode(' ', auth()->user()->name)[0] }}.</h1>
        <p class="mt-2 max-w-3xl text-sm text-ink/60">Customer wallet balances are liabilities. Participation fees are revenue only when retained. Winning payments are settlement amounts, not deposits.</p>
    </div>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @foreach ([
            'Registered users' => $stats['users'],
            'Verified active users' => $stats['verified'],
            'Live auctions' => $stats['live'],
            'Upcoming auctions' => $stats['upcoming'],
            'Completed auctions' => $stats['completed'],
            'Entry fees collected' => money($stats['fees']),
            'Wallet deposits' => money($stats['deposits']),
            'Wallet debits' => money($stats['debits']),
            'Customer funds held' => money($stats['customer_funds']),
            'Accepted bids' => $stats['bids'],
            'Published winners' => $stats['winners'],
            'No-winner auctions' => $stats['no_winners'],
            'Winning amounts recorded' => money($stats['paid_settlements']),
            'Deposits awaiting review' => $stats['pending_reviews'],
        ] as $label => $value)
            <article class="stat-card"><p class="text-xs font-semibold text-ink/50">{{ $label }}</p><p class="mt-2 text-2xl font-extrabold text-brand">{{ $value }}</p></article>
        @endforeach
    </div>

    <div class="mt-6 grid gap-4 lg:grid-cols-3">
        <section class="card p-5 lg:col-span-2"><canvas id="admin-chart" data-chart='@json(['labels' => $labels, 'deposits' => $deposits, 'fees' => $fees])'></canvas></section>
        <section class="card p-5"><canvas id="status-chart" data-chart='@json(['labels' => $statuses->keys()->values(), 'values' => $statuses->values()])'></canvas></section>
    </div>

    <section class="card mt-6 p-5">
        <h2 class="font-bold">Recent administrative activity</h2>
        @forelse ($activity as $log)
            <p class="mt-2 text-sm"><span class="font-semibold">{{ $log->created_at?->timezone(config('app.timezone'))->format('d M H:i') }}</span> · {{ $log->user->name ?? 'System' }} · {{ str_replace('.', ' ', $log->action) }}</p>
        @empty
            <p class="mt-2 text-sm text-ink/50">No audit events yet.</p>
        @endforelse
    </section>
</div>
@endsection
