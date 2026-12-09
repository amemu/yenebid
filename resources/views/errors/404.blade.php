@extends('layouts.app')
@section('content')
<div class="mx-auto max-w-xl px-4 py-20 text-center">
    <h1 class="font-display text-5xl">Page not found</h1>
    <p class="mt-3 text-stone-600">That auction or page is not available.</p>
    <a class="btn btn-primary mt-6" href="{{ route('home') }}">Back home</a>
</div>
@endsection
