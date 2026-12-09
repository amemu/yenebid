@extends('layouts.admin')
@section('content')
<div class="mx-auto max-w-3xl">
    <h1 class="font-display text-4xl">Database backups</h1>
    <p class="mt-2 text-sm text-stone-600">Backups use mysqldump and stay on the server. Download them through a secured administrator session, then copy them off the machine.</p>
    <form class="mt-4" method="POST" action="{{ route('admin.backups.run') }}">@csrf<button class="btn btn-primary" type="submit">Create backup</button></form>
    <div class="card mt-4 divide-y text-sm">
        @forelse ($files as $file)
            <div class="flex justify-between p-4"><span>{{ $file['name'] }}</span><span>{{ number_format($file['size'] / 1024, 1) }} KB</span></div>
        @empty
            <p class="p-4 text-stone-500">No backup file is stored yet.</p>
        @endforelse
    </div>
</div>
@endsection
