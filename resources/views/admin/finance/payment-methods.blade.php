@extends('layouts.admin')
@section('content')
<div class="mx-auto max-w-5xl space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="kicker">Wallet</p>
            <h1 class="section-title">Payment methods</h1>
            <p class="mt-2 text-sm text-ink/55">Enable or disable methods and edit each provider's settings.</p>
        </div>
        <a class="btn btn-primary" href="{{ route('admin.payment-methods.create') }}">Create method</a>
    </div>

    <div class="table-wrap overflow-x-auto">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Name</th>
                    <th>Code</th>
                    <th>Driver</th>
                    <th>Fees</th>
                    <th>Status</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($methods as $method)
                    <tr>
                        <td class="font-semibold">{{ $method->name }}</td>
                        <td><code class="text-xs">{{ $method->code }}</code></td>
                        <td>{{ $drivers[$method->driver] ?? $method->driver }}</td>
                        <td>{{ $method->fee_percent }}% + {{ money($method->fee_flat) }}</td>
                        <td>
                            @if ($method->enabled)
                                <span class="badge badge-ok">Active</span>
                            @else
                                <span class="badge badge-muted">Inactive</span>
                            @endif
                        </td>
                        <td class="text-right">
                            <div class="flex flex-wrap items-center justify-end gap-2">
                                <form method="POST" action="{{ route('admin.payment-methods.toggle', $method) }}">
                                    @csrf
                                    <button class="btn {{ $method->enabled ? 'btn-ghost' : 'btn-primary' }}" type="submit">
                                        {{ $method->enabled ? 'Disable' : 'Enable' }}
                                    </button>
                                </form>
                                <a class="btn btn-soft" href="{{ route('admin.payment-methods.edit', $method) }}">Edit</a>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-ink/50">No payment methods yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
