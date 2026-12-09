@extends('layouts.admin')
@section('content')
@php
    $reportLabels = [
        'overview' => 'Overview',
        'participants' => 'Participants',
        'bids' => 'Bids',
        'auctions' => 'Auctions',
        'wallet' => 'Wallet',
        'winners' => 'Winners',
        'bonuses' => 'Bonuses',
    ];
@endphp
<div class="mx-auto max-w-6xl space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="kicker">Analytics</p>
            <h1 class="section-title">Reports</h1>
            <p class="mt-2 text-sm text-ink/55">Filter by date range, review charts, and export Excel-compatible CSV.</p>
        </div>
        <a
            class="btn btn-primary"
            href="{{ route('admin.reports.export', ['type' => $report, 'from' => $from, 'to' => $to]) }}"
        >Export Excel CSV</a>
    </div>

    <form class="card grid gap-3 p-4 md:grid-cols-[1fr_auto_auto_auto] md:items-end" method="GET" action="{{ route('admin.reports') }}">
        <div>
            <label class="label">Report</label>
            <select class="field" name="report">
                @foreach ($reportLabels as $key => $label)
                    <option value="{{ $key }}" @selected($report === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="label">From</label>
            <input class="field" type="date" name="from" value="{{ $from }}" required>
        </div>
        <div>
            <label class="label">To</label>
            <input class="field" type="date" name="to" value="{{ $to }}" required>
        </div>
        <button class="btn btn-primary" type="submit">Build report</button>
    </form>

    <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <article class="stat-card"><p class="text-xs font-semibold text-ink/50">Participants</p><p class="mt-2 text-2xl font-extrabold text-brand">{{ $summary['participants'] }}</p></article>
        <article class="stat-card"><p class="text-xs font-semibold text-ink/50">Accepted bids</p><p class="mt-2 text-2xl font-extrabold text-brand">{{ $summary['bids'] }}</p></article>
        <article class="stat-card"><p class="text-xs font-semibold text-ink/50">Auctions created</p><p class="mt-2 text-2xl font-extrabold text-brand">{{ $summary['auctions'] }}</p></article>
        <article class="stat-card"><p class="text-xs font-semibold text-ink/50">Published winners</p><p class="mt-2 text-2xl font-extrabold text-brand">{{ $summary['winners'] }}</p></article>
        <article class="stat-card"><p class="text-xs font-semibold text-ink/50">Deposits</p><p class="mt-2 text-2xl font-extrabold text-brand">{{ money($summary['deposits']) }}</p></article>
        @if ($report === 'bonuses')
            <article class="stat-card"><p class="text-xs font-semibold text-ink/50">Bonus credits · selected dates</p><p class="mt-2 text-2xl font-extrabold text-brand">{{ money($summary['bonus_credits']) }}</p></article>
        @endif
        <article class="stat-card"><p class="text-xs font-semibold text-ink/50">Entry fees</p><p class="mt-2 text-2xl font-extrabold text-brand">{{ money($summary['entry_fees']) }}</p></article>
        <article class="stat-card"><p class="text-xs font-semibold text-ink/50">Winning amounts recorded</p><p class="mt-2 text-2xl font-extrabold text-brand">{{ money($summary['winning_payments']) }}</p></article>
        <article class="stat-card stat-card-muted"><p class="text-xs font-semibold text-ink/50">Legacy bid wallet charges</p><p class="mt-2 text-2xl font-extrabold text-ink">{{ money($summary['legacy_bid_payments']) }}</p><p class="mt-1 text-xs text-ink/45">Historical entries from the previous policy.</p></article>
        <article class="stat-card"><p class="text-xs font-semibold text-ink/50">Customer funds held</p><p class="mt-2 text-2xl font-extrabold text-brand">{{ money($customerFunds) }}</p></article>
    </div>

    <div class="grid gap-4 lg:grid-cols-2">
        @foreach ($charts as $index => $chart)
            <section class="card p-5 {{ count($charts) === 1 ? 'lg:col-span-2' : ($index === 0 && count($charts) === 3 ? 'lg:col-span-2' : '') }}">
                <h2 class="mb-4 font-bold">{{ $chart['title'] }}</h2>
                <canvas
                    class="report-chart max-h-80"
                    data-report-chart='@json($chart)'
                ></canvas>
            </section>
        @endforeach
    </div>

    <section class="card overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line px-5 py-4">
            <div>
                <h2 class="font-bold">{{ $reportLabels[$report] ?? 'Report' }} data</h2>
                <p class="text-sm text-ink/50">{{ $from }} → {{ $to }} · {{ count($records) }} row(s)</p>
            </div>
            <a class="btn btn-ghost" href="{{ route('admin.reports.export', ['type' => $report, 'from' => $from, 'to' => $to]) }}">Download Excel CSV</a>
        </div>
        <div class="table-wrap border-0">
            <table class="data-table">
                <thead>
                    <tr>
                        @foreach ($columns as $column)
                            <th>{{ $column }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @forelse ($records as $record)
                        <tr>
                            @foreach ($record as $cell)
                                <td>{{ $cell }}</td>
                            @endforeach
                        </tr>
                    @empty
                        <tr><td colspan="{{ max(count($columns), 1) }}" class="text-ink/50">No rows in this date range.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>
@endsection
