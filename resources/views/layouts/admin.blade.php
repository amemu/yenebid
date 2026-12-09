<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="manifest" href="{{ asset('site.webmanifest') }}">
    <title>{{ $title ?? 'Administration' }} · {{ $platformName ?? '5Santim' }}</title>
    <link rel="icon" type="image/png" sizes="64x64" href="{{ asset('images/brand/favicon-64x64.png') }}">
    <link rel="shortcut icon" href="{{ asset('images/brand/favicon-64x64.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('images/brand/favicon-64x64.png') }}">
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=plus-jakarta-sans:400,500,600,700,800" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js', 'resources/js/admin.js'])
</head>
<body class="bg-paper" x-data="{ open: false }">
    <div class="min-h-screen lg:grid lg:grid-cols-[280px_1fr]">
        <aside class="bg-brand text-indigo-100" :class="open ? 'block' : 'hidden lg:block'">
            <div class="flex items-center justify-between px-5 py-6">
                <a href="{{ route('admin.dashboard') }}" class="flex items-center gap-3">
                    <img src="{{ asset('images/brand/5santim-logo-reversed-400w.png') }}" alt="{{ $platformName ?? '5Santim' }}" class="h-9 w-auto max-w-[170px] object-contain">
                </a>
                <button class="lg:hidden" type="button" @click="open = false">Close</button>
            </div>
            <nav class="space-y-1 px-3 pb-10 text-sm font-medium">
                @include('admin.partials.permission-menu')
            </nav>
        </aside>
        <div>
            <div class="flex items-center justify-between border-b border-line bg-white/90 px-4 py-3 backdrop-blur">
                <button class="btn btn-ghost lg:hidden" type="button" @click="open = true">Menu</button>
                <div>
                    <p class="text-xs font-bold tracking-[0.16em] text-accent uppercase">Admin desk</p>
                    <p class="text-sm font-semibold text-ink">{{ auth()->user()->name }}</p>
                </div>
                <div class="flex items-center gap-3">
                    <a href="{{ route('dashboard') }}" class="text-sm font-semibold text-brand">Participant view</a>
                    <form method="POST" action="{{ route('logout') }}">@csrf<button class="btn btn-soft" type="submit">Logout</button></form>
                </div>
            </div>
            @include('partials.flash')
            <div class="px-4 py-6 md:px-6">@yield('content')</div>
        </div>
    </div>
    <script type="application/json" id="admin-access-rules">@json(\App\Support\AdminPermissions::uiRules(auth()->user()))</script>
    <style>[x-cloak],[data-admin-denied]{display:none !important}</style>
</body>
</html>
