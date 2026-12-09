@extends('layouts.admin')
@section('content')
<div class="mx-auto max-w-6xl">
    <h1 class="font-display text-4xl">Winner settlements</h1>

    <div class="mt-6">
        @include('admin.partials.list-filters', [
            'action' => route('admin.settlements.index'),
            'filters' => $filters,
            'placeholder' => 'Name, phone, item, or reference',
            'statuses' => $statuses,
            'status' => $filters['status'] ?? '',
            'exportRoute' => 'admin.exports.settlements',
        ])
    </div>

    <div class="card mt-4 divide-y text-sm">
        @forelse ($settlements as $settlement)
            <div class="flex justify-between gap-4 p-4">
                <span>
                    {{ $settlement->reference }} · {{ $settlement->auction?->title ?? 'DELETED' }} · {{ $settlement->user?->name ?? 'DELETED' }}
                    <span class="mt-0.5 block text-xs text-ink/45">{{ $settlement->user?->phone }}</span>
                    @if ($settlement->status === 'paid')
                        <span class="mt-1 block text-xs text-ink/55">
                            {{ $settlement->collection_payment_method ? 'Handover payment: '.ucfirst(str_replace('_', ' ', $settlement->collection_payment_method)) : 'Previously paid from wallet' }}
                            @if ($settlement->collection_payment_reference)
                                · Ref {{ $settlement->collection_payment_reference }}
                            @endif
                            @if ($settlement->collectionRecorder)
                                · Recorded by {{ $settlement->collectionRecorder->name }}
                            @endif
                        </span>
                    @endif
                </span>
                <span class="shrink-0 text-right">{{ money($settlement->amount) }} @include('partials.status', ['status' => $settlement->status])</span>
            </div>
        @empty
            <p class="p-4 text-ink/50">No settlements match this search.</p>
        @endforelse
    </div>
    <div class="mt-4">{{ $settlements->links() }}</div>
</div>
@endsection
