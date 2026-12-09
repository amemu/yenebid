@extends('layouts.admin')
@section('content')
<div class="mx-auto max-w-5xl">
    <a class="text-sm font-semibold text-brand" href="{{ route('admin.error-logs.index') }}">← Error Logs</a>
    <h1 class="section-title mt-3">Error #{{ $errorLog->id }}</h1>
    <div class="card mt-5 space-y-5 p-5">
        <dl class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <div><dt class="label">Severity</dt><dd>{{ $errorLog->severity }}</dd></div>
            <div><dt class="label">Exception</dt><dd class="break-all">{{ $errorLog->exception_class }}</dd></div>
            <div><dt class="label">Module / provider</dt><dd>{{ $errorLog->module ?? '—' }} · {{ $errorLog->provider ?? '—' }}</dd></div>
            <div><dt class="label">Payment reference</dt><dd>{{ $errorLog->payment_reference ?? '—' }}</dd></div>
            <div><dt class="label">Participant ID</dt><dd>{{ $errorLog->participant_id ?? '—' }}</dd></div>
            <div><dt class="label">Occurred</dt><dd>{{ $errorLog->occurred_at?->format('d M Y H:i:s T') }}</dd></div>
        </dl>
        <div><h2 class="font-bold">Message</h2><pre class="mt-2 whitespace-pre-wrap break-words rounded-xl bg-paper p-4 text-sm">{{ $errorLog->message }}</pre></div>
        <div><h2 class="font-bold">Request URL</h2><p class="mt-2 break-all rounded-xl bg-paper p-4 text-sm">{{ $errorLog->request_url ?? '—' }}</p></div>
        <details>
            <summary class="cursor-pointer font-bold">Technical details and stack trace</summary>
            <pre class="mt-3 max-h-[36rem] overflow-auto whitespace-pre-wrap break-words rounded-xl bg-paper p-4 text-xs">{{ $errorLog->stack_trace ?? 'No stack trace stored.' }}</pre>
        </details>
    </div>
</div>
@endsection
