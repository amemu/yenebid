@extends('layouts.admin')
@section('content')
<div class="mx-auto max-w-6xl">
    <h1 class="font-display text-4xl">Refunds</h1>
    <div class="card mt-4 divide-y text-sm">
        @foreach ($refunds as $refund)
            <div class="flex justify-between p-4"><span>{{ $refund->reference }} · {{ $refund->user->email }} · {{ str_replace('_', ' ', $refund->reason) }}</span><span>{{ money($refund->amount) }}</span></div>
        @endforeach
    </div>
    <div class="mt-4">{{ $refunds->links() }}</div>
</div>
@endsection
