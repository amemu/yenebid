@extends('layouts.app')
@section('content')
<div class="mx-auto max-w-xl px-4 py-20 text-center">
    <h1 class="font-display text-5xl">You cannot open that</h1>
    <a class="btn btn-primary mt-6" href="{{ route('home') }}">Back home</a>
</div>
@endsection
