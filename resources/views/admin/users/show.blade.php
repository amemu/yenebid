@extends('layouts.admin')
@section('content')
@php
    $initial = strtoupper(substr($user->name, 0, 1));
    $userModule = $user->isStaff() ? 'admins' : 'participants';
    $canEditUser = auth()->user()->canAdmin($userModule.'.update');
@endphp
<div class="mx-auto max-w-6xl">
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <div>
            <a class="text-sm font-semibold text-brand" href="{{ route('admin.users.index') }}">← All users</a>
            <h1 class="section-title mt-2">{{ $user->name }}</h1>
            <p class="text-sm text-ink/55">{{ $user->phone }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @if ($canEditUser && $user->status === 'suspended')
                <form method="POST" action="{{ route('admin.users.unban', $user) }}">@csrf<button class="btn btn-mint" type="submit">Unban user</button></form>
            @elseif ($canEditUser)
                <button class="btn btn-danger" type="button" onclick="document.getElementById('ban-panel').classList.toggle('hidden')">Ban user</button>
            @endif
            @if (auth()->user()->canAdmin('wallets.read'))
                <a class="btn btn-ghost" href="{{ route('admin.wallets.show', $wallet) }}">Open wallet ledger</a>
            @endif
            @if (auth()->user()->canAdmin($userModule.'.delete'))
            <form method="POST" action="{{ route('admin.users.purge-media', $user) }}" onsubmit="return confirm('Delete this user avatar, identity document, and support attachments?')">
                @csrf
                <button class="btn btn-soft" type="submit">Delete media files</button>
            </form>
            @endif
        </div>
    </div>

    @if ($canEditUser)
    <div id="ban-panel" class="card mb-6 hidden border-rose-200 p-5">
        <h2 class="font-bold text-rose-700">Ban this account</h2>
        <form class="mt-3 flex flex-wrap gap-3" method="POST" action="{{ route('admin.users.ban', $user) }}">
            @csrf
            <button class="btn btn-danger" type="submit">Confirm ban</button>
        </form>
    </div>
    @endif

    <div class="grid gap-6 lg:grid-cols-[300px_1fr]">
        <aside class="card p-6 text-center">
            <div class="avatar-lg mx-auto">{{ $initial }}</div>
            <h2 class="mt-4 text-xl font-bold">{{ $user->name }}</h2>
            <p class="mt-1 text-sm text-ink/55">{{ $user->phone }}</p>
            <div class="mt-3 flex flex-wrap justify-center gap-2">
                @include('partials.status', ['status' => $user->status])
                <span class="badge {{ $user->phone_verified_at ? 'badge-ok' : 'badge-brand' }}">{{ $user->phone_verified_at ? 'Phone verified' : 'Phone unverified' }}</span>
                <span class="badge {{ $user->identity_status === 'verified' ? 'badge-ok' : 'badge-brand' }}">Identity {{ $user->identity_status === 'verified' ? 'verified' : 'review: '.ucfirst($user->identity_status) }}</span>
            </div>
            <dl class="mt-6 space-y-3 text-left text-sm">
                <div class="flex justify-between border-b border-line pb-2"><dt class="text-ink/50">Country</dt><dd class="font-semibold">{{ $user->profile?->country ?: '—' }}</dd></div>
                <div class="flex justify-between border-b border-line pb-2"><dt class="text-ink/50">City</dt><dd class="font-semibold">{{ $user->profile?->city ?: '—' }}</dd></div>
                <div class="flex justify-between border-b border-line pb-2"><dt class="text-ink/50">Address</dt><dd class="max-w-[55%] text-right font-semibold">{{ $user->profile?->address ?: '—' }}</dd></div>
                <div class="flex justify-between border-b border-line pb-2"><dt class="text-ink/50">Phone verified</dt><dd class="font-semibold">{{ $user->phone_verified_at ? 'Yes' : 'No' }}</dd></div>
                <div class="flex justify-between"><dt class="text-ink/50">Last login</dt><dd class="font-semibold">{{ $user->last_login_at?->timezone(config('app.timezone'))->format('d M Y H:i') ?: '—' }}</dd></div>
            </dl>
            @if ($user->profile?->identity_document_path && auth()->user()->canAdmin($userModule.'.identity'))
                <a class="btn btn-ghost mt-5 w-full" href="{{ route('admin.users.identity', $user) }}">Download ID document</a>
            @endif
        </aside>

        <div class="space-y-6">
            @if (auth()->user()->canAdmin('wallets.read'))
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <article class="stat-card"><p class="text-sm text-ink/55">Wallet balance</p><p class="mt-2 text-3xl font-extrabold text-brand">{{ money($wallet->available_balance) }}</p></article>
                <article class="stat-card stat-card-muted"><p class="text-sm text-ink/55">Bonus balance · bidding only</p><p class="mt-2 text-3xl font-extrabold text-brand">{{ money($wallet->bonus_balance) }}</p></article>
                <article class="stat-card stat-card-muted"><p class="text-sm text-ink/55">Total deposits</p><p class="mt-2 text-3xl font-extrabold">{{ money($walletTotals['deposits']) }}</p></article>
                <article class="stat-card"><p class="text-sm text-ink/55">Historical wallet charges for wins/bids</p><p class="mt-2 text-3xl font-extrabold">{{ money($walletTotals['wins']) }}</p><p class="mt-1 text-xs text-ink/45">New sealed bids do not charge the bid amount.</p></article>
            </div>
            @endif

            @if (auth()->user()->canAdmin('bonuses.reset'))
                <section class="card space-y-4 border-amber-200 p-5">
                    <div>
                        <h2 class="text-lg font-bold">Reset bonus eligibility and loyalty progress</h2>
                        <p class="mt-1 text-sm text-ink/60">This keeps the ledger and audit history. Any unused bonus balance is reversed, welcome eligibility restarts, and loyalty progress starts over. The participant can earn eligible bonuses again after the reset.</p>
                    </div>
                    <form class="space-y-3" method="POST" action="{{ route('admin.users.bonus-reset', $user) }}" onsubmit="return confirm('Reset this participant’s bonuses? Unused bonus funds will be reversed, but cash and historical records will remain unchanged.');">
                        @csrf
                        <div>
                            <label class="label" for="bonus-reset-reason">Admin reason</label>
                            <textarea id="bonus-reset-reason" class="field" name="reason" rows="2" minlength="8" maxlength="500" required placeholder="Record why this reset is needed"></textarea>
                        </div>
                        <button class="btn btn-soft" type="submit">Reset bonuses and loyalty</button>
                    </form>
                </section>
            @endif

            @if (auth()->user()->canAdmin('bonuses.read') || auth()->user()->canAdmin('bonus-report.read'))
            <section class="card p-5">
                <h2 class="text-lg font-bold">Recent bonus history</h2>
                <div class="mt-3 divide-y divide-line">
                    @forelse ($bonusTransactions as $bonus)
                        <div class="flex flex-wrap items-center justify-between gap-3 py-3 text-sm">
                            <div>
                                <p class="font-semibold">{{ $bonus->program?->localized('title') ?? ucfirst($bonus->type) }}</p>
                                <p class="text-xs text-ink/50">{{ $bonus->credited_at?->timezone(config('app.timezone'))->format('d M Y H:i') }} · {{ ucfirst($bonus->status) }}</p>
                            </div>
                            <p class="font-bold">{{ money($bonus->amount) }}</p>
                        </div>
                    @empty
                        <p class="pt-3 text-sm text-ink/55">No bonus records.</p>
                    @endforelse
                </div>
            </section>
            @endif

            @if (auth()->user()->canAdmin('wallets.top-up'))
                <form class="card space-y-4 border-brand/15 p-5" method="POST" action="{{ route('admin.users.wallet-top-up', $user) }}" onsubmit="return confirm('Add this amount to the participant wallet? The action will be recorded in the ledger and audit log.');">
                    @csrf
                    <input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                    <div>
                        <h2 class="text-lg font-bold">Manual wallet top-up</h2>
                        <p class="mt-1 text-sm text-ink/55">This posts an audited administrative credit, not a payment-provider deposit. Maximum per top-up: 1,000,000 ETB.</p>
                    </div>
                    <div class="grid gap-3 md:grid-cols-[1fr_2fr_auto] md:items-end">
                        <div>
                            <label class="label" for="top-up-amount">Amount in ETB</label>
                            <input class="field" id="top-up-amount" name="amount" type="number" min="0.01" max="1000000" step="0.01" value="{{ old('amount') }}" required>
                        </div>
                        <div>
                            <label class="label" for="top-up-reason">Reason</label>
                            <input class="field" id="top-up-reason" name="reason" minlength="8" maxlength="500" value="{{ old('reason') }}" placeholder="Required for the audit trail" required>
                        </div>
                        <button class="btn btn-primary" type="submit">Add funds</button>
                    </div>
                    @error('amount')<p class="text-sm text-rose-700">{{ $message }}</p>@enderror
                    @error('reason')<p class="text-sm text-rose-700">{{ $message }}</p>@enderror
                    @error('idempotency_key')<p class="text-sm text-rose-700">{{ $message }}</p>@enderror
                </form>
            @endif

            <div class="grid gap-6 xl:grid-cols-2">
                @if ($canEditUser)
                <form class="card space-y-4 p-5" method="POST" action="{{ route('admin.users.update', $user) }}">
                    @csrf @method('PUT')
                    <h2 class="text-lg font-bold">Profile & access</h2>
                    <div><label class="label">Full name</label><input class="field" name="name" value="{{ old('name', $user->name) }}"></div>
                    <div><label class="label">Phone</label><input class="field" name="phone" value="{{ old('phone', $user->phone) }}"></div>
                    <div><label class="label">Address</label><input class="field" name="address" value="{{ old('address', $user->profile?->address) }}"></div>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div><label class="label">City</label><input class="field" name="city" value="{{ old('city', $user->profile?->city) }}"></div>
                        <div><label class="label">Country</label><input class="field" name="country" value="{{ old('country', $user->profile?->country) }}"></div>
                    </div>
                    <div><label class="label">Account status</label>
                        <select class="field" name="status">
                            @foreach (['active','pending','suspended'] as $status)
                                <option value="{{ $status }}" @selected($user->status === $status)>{{ ucfirst($status) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div><label class="label">Identity status</label>
                        <select class="field" name="identity_status">
                            @foreach (['unverified','pending','verified','rejected'] as $status)
                                <option value="{{ $status }}" @selected($user->identity_status === $status)>{{ ucfirst($status) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div><label class="label">Identity rejection reason</label><input class="field" name="identity_rejection_reason" value="{{ old('identity_rejection_reason', $user->profile?->identity_rejection_reason) }}"></div>
                    @if (auth()->user()->hasFullAdminAccess() && $user->id !== auth()->id())
                    <fieldset class="space-y-2 text-sm">
                        <legend class="label">Roles</legend>
                        @foreach ($roles as $role)
                            <label class="flex gap-2"><input type="checkbox" name="roles[]" value="{{ $role->id }}" @checked($user->roles->contains($role))> {{ $role->name }}</label>
                        @endforeach
                    </fieldset>
                    @endif
                    <button class="btn btn-primary" type="submit">Save profile</button>
                </form>
                @endif

                @if (auth()->user()->canAdmin($userModule.'.password'))
                <form class="card space-y-4 p-5" method="POST" action="{{ route('admin.users.password', $user) }}">
                    @csrf
                    <h2 class="text-lg font-bold">Change password</h2>
                    <p class="text-sm text-ink/55">Set a new password for this participant. They can sign in immediately with the new credentials.</p>
                    <div><label class="label">New password</label><input class="field" type="password" name="password" required></div>
                    <div><label class="label">Confirm password</label><input class="field" type="password" name="password_confirmation" required></div>
                    <button class="btn btn-accent" type="submit">Update password</button>
                </form>
                @endif
            </div>

            @if (auth()->user()->canAdmin('wallets.read'))
            <section class="card p-5">
                <div class="flex items-center justify-between">
                    <h2 class="text-lg font-bold">Wallet transactions</h2>
                    <a class="text-sm font-semibold text-brand" href="{{ route('admin.wallets.show', $wallet) }}">Full ledger</a>
                </div>
                <div class="mt-4 overflow-x-auto">
                    <table class="data-table">
                        <thead><tr><th>When</th><th>Type</th><th>Direction</th><th>Amount</th><th>Balance after</th></tr></thead>
                        <tbody>
                            @forelse ($transactions as $tx)
                                <tr>
                                    <td>{{ $tx->created_at->timezone(config('app.timezone'))->format('d M H:i') }}</td>
                                    <td>{{ str_replace('_', ' ', $tx->type) }}</td>
                                    <td>{{ $tx->direction }}</td>
                                    <td class="font-semibold">{{ money($tx->amount) }}</td>
                                    <td>{{ money($tx->balance_after) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="text-ink/50">No wallet transactions yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
            @endif

            <div class="grid gap-6 lg:grid-cols-2">
                @if (auth()->user()->canAdmin('payments.read'))
                <section class="card p-5">
                    <h2 class="text-lg font-bold">Deposits</h2>
                    @forelse ($deposits as $deposit)
                        <div class="mt-3 flex items-center justify-between rounded-2xl bg-paper px-3 py-2 text-sm">
                            <span>{{ $deposit->reference }} · {{ $deposit->status }}</span>
                            <span class="font-semibold">{{ money($deposit->amount) }}</span>
                        </div>
                    @empty
                        <p class="mt-3 text-sm text-ink/50">No deposits.</p>
                    @endforelse
                </section>
                @endif
                @if (auth()->user()->canAdmin('bids.read'))
                <section class="card p-5">
                    <h2 class="text-lg font-bold">Recent bids</h2>
                    @forelse ($user->bids as $bid)
                        <div class="mt-3 flex items-center justify-between rounded-2xl bg-paper px-3 py-2 text-sm">
                            <span>{{ $bid->auction?->title ?? 'DELETED' }}</span>
                            <span class="font-semibold">{{ money($bid->amount) }}</span>
                        </div>
                    @empty
                        <p class="mt-3 text-sm text-ink/50">No bids.</p>
                    @endforelse
                </section>
                @endif
            </div>

        </div>
    </div>
</div>
@endsection
