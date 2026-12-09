@extends('layouts.admin')
@section('content')
@php
    $isAdmins = ($type ?? 'participant') === 'admin';
    $indexRoute = $isAdmins ? route('admin.admins.index') : route('admin.participants.index');
@endphp
<div class="mx-auto max-w-6xl" x-data="bulkTable">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="kicker">People</p>
            <h1 class="section-title">{{ $isAdmins ? 'System admins' : 'Participants' }}</h1>
            <p class="mt-1 text-sm text-ink/55">
                {{ $isAdmins ? 'Staff accounts with admin desk access.' : 'Bidder accounts only — system admins are listed separately.' }}
            </p>
        </div>
        @if ($isAdmins && auth()->user()->canAdmin('admins.create') && (auth()->user()->hasFullAdminAccess() || auth()->user()->canAdmin('admins.permissions')))
            <a class="btn btn-primary" href="{{ route('admin.admins.create') }}">Create administrator</a>
        @endif
        <a class="btn btn-ghost" href="{{ $isAdmins ? route('admin.participants.index') : route('admin.admins.index') }}">
            {{ $isAdmins ? 'View participants' : 'View system admins' }}
        </a>
    </div>

    @include('admin.partials.list-filters', [
        'action' => $indexRoute,
        'filters' => $filters,
        'placeholder' => 'Name or phone',
        'statuses' => ['active', 'pending', 'suspended'],
        'status' => $filters['status'] ?? '',
        'exportRoute' => $isAdmins ? null : 'admin.exports.participants',
    ])

    <form class="mt-4" method="POST" action="{{ route('admin.users.bulk') }}" onsubmit="const action = this.elements.bulk_action.value; if (action === 'delete') return confirm('Delete selected accounts? Access will be revoked and identifying details anonymized. Financial history will be retained.'); if (action === 'verify_account') return confirm('Verify selected accounts? Non-suspended accounts become active, and eligible welcome bonuses may be issued.'); if (action === 'unverify_account') return confirm('Unverify selected accounts? Non-suspended accounts become pending and cannot bid until verified again.'); return true;">
        @csrf
        <input type="hidden" name="scope" value="{{ $isAdmins ? 'admin' : 'participant' }}">
        <div class="mb-3 flex flex-wrap items-center gap-2 rounded-[1.25rem] border border-line bg-white p-3" x-show="selected.length" x-cloak>
            <span class="text-sm font-semibold" x-text="selected.length + ' selected'"></span>
            <select class="field max-w-[220px]" name="bulk_action" required>
                <option value="ban">Ban selected</option>
                <option value="unban">Unban selected</option>
                <option value="verify_identity">Mark identity verified</option>
                <option value="mark_pending">Mark identity pending</option>
                @unless ($isAdmins)
                    <option value="verify_account">Verify account</option>
                    <option value="unverify_account">Unverify account</option>
                @endunless
                <option value="delete">Delete selected accounts</option>
            </select>
            <button class="btn btn-danger" type="submit">Apply</button>
        </div>

        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th class="w-10"><input type="checkbox" aria-label="Select all accounts on this page" @change="toggleAll($event)"></th>
                        <th>User</th>
                        <th>Contact</th>
                        @if (auth()->user()->canAdmin('wallets.read'))<th>Wallet</th>@endif
                        <th>Status</th>
                        <th>Roles</th>
                        @if ($isAdmins)<th>Admin access</th>@endif
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($users as $user)
                        <tr class="hover:bg-brand-soft/40">
                            <td><input type="checkbox" name="ids[]" value="{{ $user->id }}" aria-label="Select {{ $user->name }}" @change="sync()"></td>
                            <td>
                                <div class="flex items-center gap-3">
                                    <span class="avatar h-9 w-9 text-sm">{{ strtoupper(substr($user->name, 0, 1)) }}</span>
                                    <div>
                                        <p class="font-semibold">{{ $user->name }}</p>
                                        <p class="text-xs text-ink/45">#{{ $user->id }}</p>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <p class="font-semibold">{{ $user->phone }}</p>
                                <p class="text-xs {{ $user->phone_verified_at ? 'font-semibold text-emerald-700' : 'text-ink/50' }}">Account: {{ $user->phone_verified_at ? 'Verified' : 'Unverified' }}</p>
                                <p class="text-xs text-ink/50">Phone: {{ $user->phone_verified_at ? 'OTP verified' : 'not OTP verified' }}</p>
                                <p class="text-xs {{ $user->identity_status === 'verified' ? 'font-semibold text-emerald-700' : 'text-ink/50' }}">Identity: {{ ucfirst($user->identity_status) }}</p>
                            </td>
                            @if (auth()->user()->canAdmin('wallets.read'))<td class="font-semibold">{{ money($user->wallet->available_balance ?? 0) }}</td>@endif
                            <td>@include('partials.status', ['status' => $user->status])</td>
                            <td class="text-xs">{{ $user->roles->pluck('name')->join(', ') ?: '—' }}</td>
                            @if ($isAdmins)
                                <td class="text-xs font-semibold">
                                    @if ($user->hasFullAdminAccess())
                                        Full access
                                    @elseif ($user->admin_permissions !== null)
                                        Restricted · {{ count($user->admin_permissions) }} permissions
                                    @else
                                        Role-based access · review
                                    @endif
                                </td>
                            @endif
                            <td>
                                <a class="btn btn-soft" href="{{ route('admin.users.show', $user) }}">Open</a>
                                @if ($isAdmins && $user->id !== auth()->id() && (auth()->user()->hasFullAdminAccess() || auth()->user()->canAdmin('admins.permissions')))
                                    <a class="btn btn-ghost" href="{{ route('admin.admins.permissions.edit', $user) }}">Permissions</a>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-ink/50">No {{ $isAdmins ? 'admins' : 'participants' }} match this search.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </form>
    <div class="mt-4">{{ $users->links() }}</div>
</div>
@endsection
