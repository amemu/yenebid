@extends('layouts.admin')
@section('content')
<div class="mx-auto max-w-6xl">
    <div class="flex items-center justify-between"><h1 class="font-display text-4xl">@yield('heading')</h1>@yield('action')</div>
    <div class="card mt-6 overflow-x-auto">@yield('table')</div>
    <div class="mt-4">@yield('pager')</div>
</div>
@endsection
