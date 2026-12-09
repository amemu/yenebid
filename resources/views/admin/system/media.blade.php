@extends('layouts.admin')
@section('content')
@php
    $types = [
        'all' => 'All files',
        'auction' => 'Auction images',
        'avatar' => 'Avatars',
        'identity' => 'ID documents',
        'support' => 'Support attachments',
        'library' => 'Media uploads',
        'orphan' => 'Unused files',
    ];
@endphp
<div class="mx-auto max-w-6xl space-y-6">
    <div>
        <p class="kicker">Storage</p>
        <h1 class="section-title">Media library</h1>
        <p class="mt-2 text-sm text-ink/55">All pictures and uploaded files in one place. Deleting an auction, participant, or ticket also removes associated files.</p>
    </div>

    <form class="card grid gap-3 p-4 sm:grid-cols-[1fr_auto] sm:items-end" method="POST"
        action="{{ route('admin.media.upload') }}" enctype="multipart/form-data">
        @csrf
        <div>
            <label class="label" for="media-upload">Add images or PDFs</label>
            <input id="media-upload" class="field" type="file" name="files[]" multiple
                accept=".jpg,.jpeg,.png,.webp,.gif,.pdf,image/jpeg,image/png,image/webp,image/gif,application/pdf"
                required>
            <p class="mt-1 text-xs text-ink/55">Choose up to 20 files at once. JPG, PNG, WebP, GIF, or PDF; maximum 15 MB each.</p>
            @error('files')
                <p class="mt-1 text-sm text-rose-600">{{ $message }}</p>
            @enderror
            @foreach ($errors->get('files.*') as $message)
                <p class="mt-1 text-sm text-rose-600">{{ $message }}</p>
            @endforeach
        </div>
        <button class="btn btn-primary" type="submit">Upload selected files</button>
    </form>

    <div class="pill-nav flex flex-wrap gap-2">
        @foreach ($types as $key => $label)
            <a class="pill-link {{ $type === $key ? 'pill-link-active' : '' }}" href="{{ route('admin.media.index', array_filter(['type' => $key, 'q' => $q ?: null])) }}">
                {{ $label }} ({{ $counts[$key] ?? 0 }})
            </a>
        @endforeach
    </div>

    <form class="card flex flex-wrap items-end gap-3 p-4" method="GET" action="{{ route('admin.media.index') }}">
        <input type="hidden" name="type" value="{{ $type }}">
        <div class="min-w-[16rem] flex-1">
            <label class="label">Search files</label>
            <input class="field" type="search" name="q" value="{{ $q }}" placeholder="File name, auction, user, path">
        </div>
        <button class="btn btn-primary" type="submit">Search</button>
        <a class="btn btn-ghost" href="{{ route('admin.media.index', ['type' => $type]) }}">Reset</a>
    </form>

    <form id="media-delete-form" class="card overflow-hidden" method="POST" action="{{ route('admin.media.destroy') }}" data-media-delete-form>
        @csrf
        @method('DELETE')
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line px-4 py-3">
            <div class="flex items-center gap-3">
                <label class="flex items-center gap-2 text-sm font-semibold">
                    <input type="checkbox" data-media-select-all aria-label="Select all media on this page">
                    Select page
                </label>
                <span class="text-xs text-ink/55" data-media-selected-count>0 selected</span>
            </div>
            <button class="btn btn-danger" type="submit" data-media-delete-button disabled>Delete selected</button>
        </div>
        <div class="overflow-x-auto">
            <table class="data-table min-w-[760px]">
                <thead>
                    <tr>
                        <th class="w-12">Select</th>
                        <th>File</th>
                        <th>Details</th>
                        <th>Type</th>
                        <th>Size</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($items as $item)
                        <tr>
                            <td>
                                <input type="checkbox" name="keys[]" value="{{ $item['key'] }}" data-media-key aria-label="Select {{ $item['label'] }}">
                            </td>
                            <td>
                                <div class="flex items-center gap-3">
                                    @if (($item['is_image'] ?? false) && ($item['url'] ?? null))
                                        <img src="{{ $item['url'] }}" alt="" width="48" height="48" loading="lazy" decoding="async" class="h-12 w-12 rounded-lg object-cover">
                                    @elseif ($item['is_image'] ?? false)
                                        <span class="flex h-12 w-12 items-center justify-center rounded-lg bg-brand-soft text-xs text-ink/50">Private</span>
                                    @elseif ($item['is_pdf'] ?? false)
                                        <span class="flex h-12 w-12 items-center justify-center rounded-lg bg-rose-50 text-[10px] font-bold text-rose-700">PDF</span>
                                    @else
                                        <span class="flex h-12 w-12 items-center justify-center rounded-lg bg-brand-soft text-[10px] font-bold text-ink/50">{{ strtoupper(pathinfo($item['path'], PATHINFO_EXTENSION) ?: 'FILE') }}</span>
                                    @endif
                                    <span class="min-w-48 font-semibold">{{ $item['label'] }}</span>
                                </div>
                            </td>
                            <td>
                                <p class="max-w-sm break-all font-mono text-[11px] text-ink/55">{{ $item['path'] }}</p>
                                @if ($item['owner'] ?? null)
                                    <p class="mt-1 text-xs text-ink/55">{{ $item['owner'] }}</p>
                                @endif
                                @if (! ($item['exists'] ?? false))
                                    <span class="badge badge-danger mt-1">Missing on disk</span>
                                @endif
                            </td>
                            <td><span class="badge badge-brand">{{ ucfirst($item['type']) }}</span></td>
                            <td class="whitespace-nowrap text-xs text-ink/55">{{ ($item['size'] ?? null) ? number_format($item['size'] / 1024, 1).' KB' : '—' }}</td>
                            <td>
                                <div class="flex flex-wrap gap-2">
                                    @if ($item['exists'] ?? false)
                                        <a class="btn btn-ghost" href="{{ route('admin.media.download', ['key' => $item['key']]) }}">Download</a>
                                    @endif
                                    @if ($item['manage_url'] ?? null)
                                        <a class="btn btn-ghost" href="{{ $item['manage_url'] }}">Open</a>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="p-8 text-center text-ink/55">No media files found for this filter.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($items->hasPages())
            <div class="border-t border-line p-4">{{ $items->links() }}</div>
        @endif
    </form>
</div>
<script>
    document.addEventListener('DOMContentLoaded', () => {
        const form = document.querySelector('[data-media-delete-form]');
        if (!form) return;
        const boxes = Array.from(form.querySelectorAll('[data-media-key]'));
        const selectAll = form.querySelector('[data-media-select-all]');
        const count = form.querySelector('[data-media-selected-count]');
        const button = form.querySelector('[data-media-delete-button]');
        const sync = () => {
            const selected = boxes.filter((box) => box.checked).length;
            count.textContent = `${selected} selected`;
            button.disabled = selected === 0;
            selectAll.checked = boxes.length > 0 && selected === boxes.length;
            selectAll.indeterminate = selected > 0 && selected < boxes.length;
        };
        boxes.forEach((box) => box.addEventListener('change', sync));
        selectAll.addEventListener('change', () => {
            boxes.forEach((box) => { box.checked = selectAll.checked; });
            sync();
        });
        form.addEventListener('submit', (event) => {
            if (boxes.every((box) => !box.checked) || !window.confirm('Permanently delete the selected media files? This cannot be undone.')) {
                event.preventDefault();
            }
        });
        sync();
    });
</script>
@endsection
