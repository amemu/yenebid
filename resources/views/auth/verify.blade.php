@extends('layouts.app')
@section('content')
<div class="mx-auto max-w-xl px-4 py-16">
    <div class="card p-6">
        <h1 class="font-display text-3xl">Verify your email</h1>
        <p class="mt-3 text-stone-600">Open the signed link we sent you. Participation stays locked until the email is verified.</p>
        @if (!empty($devVerifyUrl))
            <p class="mt-4 rounded-2xl bg-amber-50 p-3 text-sm">Local mail is written to the log. Use this one-time verification link: <a class="font-semibold text-brand" href="{{ $devVerifyUrl }}">Verify now</a></p>
        @endif
        <form class="mt-4" method="POST" action="{{ route('verification.resend') }}">@csrf<button class="btn btn-primary" type="submit">Resend email</button></form>
    </div>
</div>
@endsection
