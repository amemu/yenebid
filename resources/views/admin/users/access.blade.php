@extends('layouts.admin')
@section('content')
@php
    $actor = auth()->user();
    $selected = old('permissions', $account
        ? ($account->admin_permissions ?? array_values(array_filter(\App\Support\AdminPermissions::slugs(), fn ($slug) => $account->canAdmin($slug))))
        : []);
    $full = old('full_access', $account?->hasFullAdminAccess() ? '1' : '0');
@endphp
<div class="mx-auto max-w-6xl">
    <a class="text-sm font-bold text-brand" href="{{ route('admin.admins.index') }}">← System administrators</a>
    <h1 class="section-title mt-3">{{ $account ? 'Administrator permissions' : 'Create administrator' }}</h1>
    <p class="mt-2 text-sm text-ink/60">Select exactly what this administrator can access. Unchecked actions are denied, including direct URL and API requests.</p>
    <form class="mt-6 space-y-5" method="POST" action="{{ $account ? route('admin.admins.permissions.update', $account) : route('admin.admins.store') }}">
        @csrf
        @if ($account) @method('PUT') @endif
        <section class="card grid gap-4 p-5 sm:grid-cols-2">
            @if ($account)
                <div class="sm:col-span-2"><p class="font-extrabold">{{ $account->name }}</p><p class="text-sm text-ink/55">{{ $account->phone }}</p></div>
            @else
                <div><label class="label" for="admin-name">Full name</label><input id="admin-name" class="field" name="name" value="{{ old('name') }}" required maxlength="120"></div>
                <div><label class="label" for="admin-phone">Mobile number</label><input id="admin-phone" class="field" type="tel" name="phone" value="{{ old('phone') }}" required placeholder="0912345678"></div>
                <div><label class="label" for="admin-email">Email (optional)</label><input id="admin-email" class="field" type="email" name="email" value="{{ old('email') }}"></div>
                <div><label class="label" for="admin-password">Password</label><input id="admin-password" class="field" type="password" name="password" required minlength="12" autocomplete="new-password"><p class="mt-1 text-xs text-ink/55">At least 12 characters, including letters and numbers.</p></div>
                <div><label class="label" for="admin-password-confirmation">Confirm password</label><input id="admin-password-confirmation" class="field" type="password" name="password_confirmation" required autocomplete="new-password"></div>
            @endif
            @if ($actor->hasFullAdminAccess())
                <div class="rounded-2xl bg-amber-50 p-4 sm:col-span-2">
                    <input type="hidden" name="full_access" value="0">
                    <label class="flex items-center gap-2 font-bold"><input type="checkbox" name="full_access" value="1" @checked($full === '1')> Full administrator access</label>
                    <p class="mt-1 text-xs text-ink/65">Grants all current and future registered admin features, including access management. Leave unchecked for restricted staff.</p>
                </div>
            @endif
        </section>
        <div class="flex flex-wrap items-center gap-3">
            <button class="btn btn-ghost" type="button" data-admin-permissions-select="all">Select all available</button>
            <button class="btn btn-ghost" type="button" data-admin-permissions-select="none">Clear all</button>
            <p class="text-xs text-ink/55">Read controls visibility; other actions are granted separately. No checkbox means no access.</p>
        </div>
        <div class="grid gap-4 lg:grid-cols-2">
            @foreach ($catalog as $module => $group)
                <fieldset class="card p-4">
                    <legend class="px-2 font-extrabold">{{ $group['label'] }}</legend>
                    <div class="flex flex-wrap gap-x-5 gap-y-3">
                        @foreach ($group['actions'] as $action => $routes)
                            @continue($action === 'bulk')
                            @php
                                $slug = $module.'.'.$action;
                                $canGrant = $actor->hasFullAdminAccess() || $actor->canAdmin($slug);
                            @endphp
                            <label class="inline-flex items-center gap-2 text-sm {{ $canGrant ? '' : 'text-ink/35' }}">
                                <input type="checkbox" name="permissions[]" value="{{ $slug }}" @checked(in_array($slug, $selected, true)) @disabled(! $canGrant)>
                                {{ match ($action) {
                                    'read' => 'Read / view', 'update' => 'Edit / update', 'create' => 'Create',
                                    'delete' => 'Delete', 'permissions' => 'Manage permissions',
                                    'password' => 'Reset passwords', 'identity' => 'Download identity documents',
                                    'credentials' => 'Manage API credentials', 'top-up' => 'Add wallet funds',
                                    'reverse-top-up' => 'Reverse wallet top-ups', 'transition' => 'Change auction status',
                                    default => ucfirst(str_replace('-', ' ', $action)),
                                } }}
                            </label>
                        @endforeach
                    </div>
                </fieldset>
            @endforeach
        </div>
        <p class="rounded-2xl bg-amber-50 p-4 text-sm text-amber-900">Access managers cannot grant permissions they do not hold, edit higher-access administrators, or change their own access. At least one active full-access administrator must remain.</p>
        <button class="btn btn-primary" type="submit">{{ $account ? 'Save permissions' : 'Create administrator' }}</button>
    </form>
</div>
@endsection
