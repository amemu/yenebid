@extends('layouts.admin')
@section('content')
@php
    $groups = [
        'page' => 'Website pages',
        'seo' => 'Route SEO',
        'faq' => 'FAQ',
        'how' => 'How-it-works',
        'bonus_faq' => 'Bonus FAQs',
        'bonus_terms' => 'Bonus terms',
        'all' => 'All',
    ];
@endphp
<div class="mx-auto max-w-6xl space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="kicker">CMS</p>
            <h1 class="section-title">Pages &amp; SEO</h1>
            <p class="mt-2 text-sm text-ink/55">Manage page content, English and Amharic translations, banner images, SEO, bonus FAQs, and safeguards.</p>
        </div>
        <a class="btn btn-primary" href="{{ route('admin.content.create', ['group' => $group === 'all' ? 'page' : $group]) }}">Create page</a>
    </div>

    @if ($errors->any())
        <div class="card border-rose-200 bg-rose-50 p-4 text-sm text-rose-700">
            {{ $errors->first() }}
        </div>
    @endif

    <div class="pill-nav flex flex-wrap gap-2">
        @foreach ($groups as $key => $label)
            @php
                $count = $key === 'all' ? $total : (int) ($counts[$key] ?? 0);
            @endphp
            <a class="pill-link {{ $group === $key ? 'pill-link-active' : '' }}" href="{{ route('admin.content.index', array_filter(['group' => $key, 'q' => $q ?: null])) }}">
                {{ $label }} ({{ $count }})
            </a>
        @endforeach
    </div>

    <form class="card flex flex-wrap items-end gap-3 p-4" method="GET" action="{{ route('admin.content.index') }}">
        <input type="hidden" name="group" value="{{ $group }}">
        <div class="min-w-[16rem] flex-1">
            <label class="label">Search pages</label>
            <input class="field" type="search" name="q" value="{{ $q }}" placeholder="Title, slug, or SEO title">
        </div>
        <button class="btn btn-primary" type="submit">Search</button>
        <a class="btn btn-ghost" href="{{ route('admin.content.index', ['group' => $group]) }}">Reset</a>
    </form>

    <div class="table-wrap overflow-x-auto">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Page</th>
                    <th>Type</th>
                    <th>SEO</th>
                    <th>Status</th>
                    <th>Sort</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($contents as $content)
                    <tr class="hover:bg-brand-soft/40">
                        <td>
                            <p class="font-semibold">{{ $content->title }}</p>
                            @if ($content->title_am)
                                <p class="text-xs text-ink/55" lang="am">{{ $content->title_am }}</p>
                            @endif
                            <p class="font-mono text-xs text-ink/45">/{{ $content->slug }}</p>
                            @if ($content->seo_title)
                                <p class="mt-1 text-xs text-ink/55 line-clamp-1">SEO: {{ $content->seo_title }}</p>
                            @endif
                        </td>
                        <td>
                            <span class="badge badge-brand">{{ $content->groupLabel() }}</span>
                            @if ($content->isReserved())
                                <span class="badge badge-muted mt-1">Core</span>
                            @endif
                        </td>
                        <td>
                            @if ($content->hasSeo())
                                <span class="badge badge-ok">Configured</span>
                            @else
                                <span class="badge badge-warn">Missing</span>
                            @endif
                        </td>
                        <td>
                            @if ($content->is_published)
                                <span class="badge badge-ok">Enabled</span>
                            @else
                                <span class="badge badge-danger">Disabled</span>
                            @endif
                        </td>
                        <td>{{ $content->sort_order }}</td>
                        <td>
                            <div class="flex flex-wrap justify-end gap-2">
                                @if ($content->publicUrl())
                                    <a class="btn btn-ghost" href="{{ $content->publicUrl() }}" target="_blank" rel="noopener">View</a>
                                @endif
                                <a class="btn btn-primary" href="{{ route('admin.content.edit', $content) }}">Edit</a>
                                <form method="POST" action="{{ route('admin.content.publish', $content) }}">
                                    @csrf
                                    @method('PATCH')
                                    <button class="btn btn-ghost" type="submit">{{ $content->is_published ? 'Disable' : 'Enable' }}</button>
                                </form>
                                @unless ($content->isReserved())
                                    <form method="POST" action="{{ route('admin.content.destroy', $content) }}" onsubmit="return confirm('Delete this page permanently?')">
                                        @csrf
                                        @method('DELETE')
                                        <button class="btn btn-danger" type="submit">Delete</button>
                                    </form>
                                @endunless
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="py-10 text-center text-ink/55">
                            No pages found.
                            <a class="font-semibold text-brand" href="{{ route('admin.content.create', ['group' => 'page']) }}">Create one</a>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
