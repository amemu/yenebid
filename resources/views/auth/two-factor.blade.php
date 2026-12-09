@extends('layouts.app')
@section('content')
<div class="mx-auto max-w-md px-4 py-16">
    <form class="card space-y-4 p-6" method="POST" action="{{ route('two-factor.confirm') }}">
        @csrf
        <h1 class="font-display text-3xl">Enter your sign-in code</h1>
        <p class="text-sm text-stone-600">We sent a six-digit code to Telegram if your account is linked; otherwise, check your registered email. The code expires in 10 minutes.</p>
        <input class="field" name="code" inputmode="numeric" maxlength="6" required>
        <button class="btn btn-primary w-full" type="submit">Continue</button>
    </form>
</div>
@endsection
